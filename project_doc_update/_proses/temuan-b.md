# Temuan B — selisih dokumen lama vs kode (domain 01–06, arsitektur, data, keamanan)

| Kunci | Isi |
|---|---|
| Tujuan | Menentukan selisih dan risiko mana yang perlu diputuskan sebelum dokumen baru ditulis. |
| Sumber kebenaran | `app/`, `bootstrap/`, `config/`, `database/`, `docker/`, `lang/id/`, `resources/js/`, `routes/`, `tests/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks dokumen lama](../../project_doc/README.md) |

## Cara membaca

**Jenis** menunjukkan apakah dokumen usang, aturan tertulis dilanggar, sumber bertentangan, uraian belum lengkap, atau ada alasan lain seperti peninjauan ulang risiko. **Status Menunggu user** berarti pilihan dan rekomendasi masih untuk diputuskan. **Status Terjawab** memuat tanggal, ringkasan jawaban user, dan nomor keputusan dari orchestrator A. Bukti berasal dari kode dan teks test pada commit pembanding.

## Ringkasan

| No | Judul | Kelompok | Jenis | Domain tujuan | Rekomendasi singkat |
|---|---|---|---|---|---|
| T-B001 | IP pengguna saat melewati tunnel | 1 | dokumen-tidak-lengkap | 04-security-privacy.md, 02-architecture.md, 01-auth-account | Tetapkan proxy tepercaya sesuai topologi |
| T-B002 | Sandi awal bersama untuk akun buatan petugas dan akun demo | 1 | lain (risiko diterima, minta konfirmasi ulang) | 04-security-privacy.md, 01-auth-account | Amankan pemberian sandi awal |
| T-B003 | Cakupan seeder demo di staging | 1 | dokumen-usang | 04-security-privacy.md | Catat local, testing, staging |
| T-B004 | Atribut Secure pada cookie sesi | 1 | dokumen-tidak-lengkap | 04-security-privacy.md | Cantumkan kunci dan periksa hasil HTTPS |
| T-B005 | Header keamanan sebelum data nyata | 1 | lain (status persiapan sebelum data nyata) | 04-security-privacy.md | Catat dan verifikasi header saat deploy |
| T-B006 | Level log per lingkungan | 1 | dokumen-tidak-lengkap | 02-architecture.md, 04-security-privacy.md | Tetapkan level per lingkungan |
| T-B007 | Retensi audit nonmedis 365 hari | 1 | lain (risiko diterima, minta konfirmasi ulang) | 04-security-privacy.md, 03-data-model.md | Konfirmasi batas retensi dan OQ-10 |
| T-B008 | Pemeriksaan izin saat mengubah profil dan sandi | 2 | kode-melanggar-dokumen | 01-auth-account, 04-security-privacy.md | Selaraskan otorisasi aksi akun sendiri |
| T-B009 | Dua versi teks netral OTP di dokumen desain | 2 | dokumen-bertentangan | 01-auth-account | Pakai kalimat lengkap yang tampil |
| T-B010 | Cakupan uji penyimpanan profil terhadap pendaftaran | 2 | lain (cakupan test belum terbukti) | 01-auth-account | Petakan uji yang ada atau tambahkan uji perilaku |
| T-B011 | Operasi yang dikhususkan untuk Superadmin | 3 | dokumen-bertentangan | 02-access-organization, 04-security-privacy.md | Ikuti batas role di ACCESS-08 |
| T-B012 | Pembuatan akun Superadmin pertama | 3 | dokumen-bertentangan | 02-access-organization | Catat perintah inisialisasi |
| T-B013 | Ringkasan antrean publik dapat menandai Terlambat | 4 | lain (risiko diterima, minta konfirmasi ulang) | 05-queue, 02-architecture.md, 04-security-privacy.md | Ringkasan publik hanya membaca, scheduler menulis |
| T-B014 | Alasan saat petugas mengubah jadwal | 4 | dokumen-bertentangan | 04-booking | Wajibkan alasan di server sesuai OQ-72 |
| T-B015 | Pilihan sesi lain saat pendaftaran daring penuh | 4 | dokumen-bertentangan | 04-booking | Tulis alternatif untuk walk-in |
| T-B016 | Status pendaftaran saat sesi dibatalkan | 4 | dokumen-tidak-lengkap | 03-schedule-sessions, 04-booking, 05-queue | Putuskan pembatalan pendaftaran aktif |
| T-B017 | Riwayat perubahan jenis gigi ikut dibersihkan | 5 | dokumen-bertentangan | 06-clinical-records, 04-security-privacy.md | Simpan audit jenis gigi sebagai jejak medis |
| T-B018 | Riwayat pemberian hak edit medis ikut dibersihkan | 5 | lain (risiko diterima, minta konfirmasi ulang) | 06-clinical-records, 04-security-privacy.md | Putuskan penyimpanan jejak hak edit medis |
| T-B019 | Akses klinis akun dokter sekaligus asisten | 5 | dokumen-tidak-lengkap | 06-clinical-records, 02-access-organization | Tegaskan aturan pada aksi klinis yang diperiksa |
| T-B020 | Aturan hapus pada relasi tabel klinis | 5 | dokumen-tidak-lengkap | 03-data-model.md, 06-clinical-records | Nyatakan aksi hapus per relasi |
| T-B021 | Status HTTP unggah lampiran di luar lingkup | 5 | dokumen-bertentangan | 06-clinical-records, 04-security-privacy.md | Sepakati 403 tanpa izin dan 404 di luar lingkup |
| T-B022 | Zona aplikasi, klinik dan cabang | 6 | dokumen-tidak-lengkap | 02-architecture.md, 03-data-model.md, 03-schedule-sessions | Tulis zona untuk tiap pemakaian |
| T-B023 | APP_TIMEZONE disebut tetapi tidak dipakai | 6 | dokumen-bertentangan | 03-data-model.md | Rujuk config/app.php untuk UTC |
| T-B024 | Peta folder backend belum lengkap | 6 | dokumen-tidak-lengkap | 02-architecture.md | Tambahkan folder dan kelas yang relevan |
| T-B025 | Letak gerbang sandi, persetujuan dan onboarding | 6 | dokumen-usang | 02-architecture.md | Jelaskan pemasangan pada grup web |
| T-B026 | Indeks tabel dan pemilik lintas domain | 6 | dokumen-tidak-lengkap | 03-data-model.md | Buat indeks dan konfirmasi pemilik lintas domain |
| T-B027 | Nama pasien diri sendiri tidak ikut berubah saat nama Profil diganti | 2 | dokumen-tidak-lengkap | 01-auth-account | Disajikan dua opsi ke user |
| T-B028 | Bentrok sesi dokter pada sesi otomatis dan jadwal mingguan | 7 | kode-melanggar-dokumen | 03-schedule-sessions | Penulis mengusulkan cek pada sesi manual. B menyerahkan pilihan ke user |
| T-B029 | Pendaftaran satu pasien di sesi yang jamnya beririsan | 7 | dokumen-tidak-lengkap | 04-booking, 05-queue | Tolak pendaftaran aktif yang beririsan di semua jalur |
| T-B030 | Pembatas laju endpoint verifikasi OTP dan reset sandi | 7 | dokumen-tidak-lengkap | 04-security-privacy.md, 01-auth-account | Pembatas laju untuk endpoint publik (verify-otp, reset-password) |
| T-B031 | Dua pemeriksaan praktik sah yang berbeda untuk dokter nonaktif | 7 | lain (dua jalur kode tidak konsisten) | 02-access-organization | Samakan dengan scope, sehingga dokter nonaktif menutup praktik di semua jalur |

## Kelompok 1 — Keamanan dan deployment

### T-B001 — IP pengguna saat melewati tunnel

- ID sementara: P1-01, P5-03
- Domain/berkas tujuan (usulan): 04-security-privacy.md; 02-architecture.md; domains/01-auth-account/backend.md [juga C: 07-environments.md]
- Dokumen lama & bagian: project_doc/07-security.md §2, §3, §3a, §9 (baris 29, 89, 102, 278–282), project_doc/02-trd.md §4 Staging dengan Docker (baris 211–247).
- Bukti kode: bootstrap/app.php:18–66 dan docker/staging/nginx.conf:1–39 belum mengatur proxy tepercaya atau IP asli. app/Providers/FortifyServiceProvider.php:149–162,170–175 dan app/Providers/AppServiceProvider.php:41–45 memakai IP request untuk pembatasan.
- Jenis: dokumen-tidak-lengkap
- Uraian: Staging dapat diakses lewat tunnel. Proxy adalah perantara yang meneruskan permintaan. Jika aplikasi hanya melihat IP perantara, OTP dan pembaruan ringkasan untuk tamu bisa berbagi satu jatah per IP. Login dan reset manual menggabungkan nomor HP dan IP. IP dan header yang benar-benar sampai ke aplikasi belum diperiksa.
- Opsi: (a) Catat keterbatasan konfigurasi sekarang. (b) Petakan jalur tunnel dan tetapkan proxy tepercaya dalam tiket terpisah, lalu periksa batas per IP. (c) Pilih cara lain untuk membatasi permintaan dan uji dampaknya.
- Rekomendasi: (b), karena pembatasan per IP perlu IP klien yang diperoleh dari perantara yang dipercaya.
- Dampak bila dibiarkan: Pengguna berbeda bisa saling menghabiskan jatah dan pencatatan IP dapat menunjukkan alamat perantara.
- Status: Terjawab (2026-12-06, jawaban user: aturan wajib — setiap server di balik perantara seperti Cloudflare wajib mengambil alamat asli pengunjung dari perantara tepercaya; nginx di repo belum memuatnya; rincian server pengembangan sementara tidak dicatat; kode tidak berubah. D-472)

### T-B002 — Sandi awal bersama untuk akun buatan petugas dan akun demo

- ID sementara: P1-02, P5-02
- Domain/berkas tujuan (usulan): 04-security-privacy.md; domains/01-auth-account/spec.md [juga C: 07-environments.md]
- Dokumen lama & bagian: project_doc/07-security.md §1 dan §2.1 (baris 14–15, 41–50), project_doc/10-decision-log.md §1 D-35, D-36, D-206 dan D-394 (baris 51–52, 237, 406).
- Bukti kode: app/Actions/Patients/CreateTemporaryAccountUser.php:37–43, app/Actions/Admin/CreateDoctor.php:16–22, app/Actions/Admin/CreateAssistant.php:15–21 dan database/seeders/DemoDataSeeder.php:21–38,87–99 memakai TemporaryPassword::VALUE. app/Http/Middleware/EnsurePasswordIsChanged.php:21–30 membatasi akses sampai sandi diganti.
- Jenis: lain (risiko diterima, minta konfirmasi ulang)
- Uraian: R-01 mencatat risiko satu sandi awal untuk pasien, dokter, dan asisten yang dibuat petugas. Seeder memakai konstanta yang sama untuk akun demo termasuk Superadmin. Dengan staging yang dapat diakses dari internet lewat tunnel, pembatas wajib ganti hanya mengatur apa yang bisa diakses sebelum pergantian dan belum memastikan siapa yang berhak melakukan pergantian pertama. T-B003 membahas cakupan seeder secara terpisah karena keputusan lingkungan demo bisa tetap berlaku jika sandi awalnya diubah.
- Opsi: (a) Konfirmasi risiko untuk akun buatan petugas dan akun demo staging. (b) Gunakan sandi awal unik per akun yang diberikan lewat jalur terkendali dan batasi akses staging dalam tiket terpisah. (c) Hentikan pembuatan akun demo berprivilege tinggi di staging dan putuskan risiko akun petugas secara tersendiri.
- Rekomendasi: (b), karena tetap memungkinkan demo yang disetujui sambil mengurangi risiko dari sandi awal bersama.
- Dampak bila dibiarkan: Akun yang belum mengganti sandi awal berisiko diambil alih.
- Status: Terjawab (2026-12-06, jawaban user: (a) risiko diterima untuk akun buatan petugas dan akun demo staging; alasan tidak tertulis. D-413)

### T-B003 — Cakupan seeder demo di staging

- ID sementara: P1-03, P5-01
- Domain/berkas tujuan (usulan): 04-security-privacy.md [juga C: 07-environments.md]
- Dokumen lama & bagian: project_doc/07-security.md §8 (baris 274), project_doc/05-backend-schema.md §6 (baris 721–739), project_doc/10-decision-log.md §1 D-394 (baris 406).
- Bukti kode: database/seeders/DatabaseSeeder.php:22–24 dan database/seeders/DemoDataSeeder.php:35–38 mengizinkan local, testing, dan staging.
- Jenis: dokumen-usang
- Uraian: Dokumen keamanan menyebut dua lingkungan, local dan testing. D-394 dan kode mengizinkan juga staging, sedangkan production dikecualikan. Risiko sandi awal adalah keputusan tersendiri di T-B002.
- Opsi: (a) Tulis cakupan yang berlaku menurut D-394. (b) Batasi seeder ke lingkungan lain melalui keputusan dan tiket terpisah. (c) Tetapkan jenis demo tertentu yang boleh berjalan di staging.
- Rekomendasi: (a), karena cakupan tiga lingkungan telah disetujui dan dijalankan oleh kode.
- Dampak bila dibiarkan: Pembaca dapat salah mengira staging bebas dari akun dan data demo.
- Status: Terjawab (2026-12-06, jawaban user: (a) seeder demo boleh di local, testing, dan staging; tidak di production. D-414)

### T-B004 — Atribut Secure pada cookie sesi

- ID sementara: P1-05, P5-04
- Domain/berkas tujuan (usulan): 04-security-privacy.md [juga C: 07-environments.md]
- Dokumen lama & bagian: project_doc/07-security.md §2 dan §9 (baris 32, 278–282).
- Bukti kode: config/session.php:162–172,185,202. Nama SESSION_SECURE_COOKIE tidak ditemukan di .env.example dan .env.staging.example.
- Jenis: dokumen-tidak-lengkap
- Uraian: Aturan mewajibkan atribut Secure pada cookie sesi saat HTTPS aktif. Konfigurasi membaca SESSION_SECURE_COOKIE tanpa nilai bawaan eksplisit dan kedua berkas contoh melewatkan kunci itu. Atribut tersebut membatasi pengiriman cookie ke HTTPS. Skema yang diterima pengguna dan atribut cookie aktual pada staging melalui tunnel belum diperiksa.
- Opsi: (a) Cantumkan kunci di contoh konfigurasi dan prosedur deploy, lalu periksa respons HTTPS. (b) Atur perilaku bawaan berdasarkan rancangan deploy dalam tiket terpisah. (c) Tetapkan pemeriksaan deploy manual dengan penanggung jawab.
- Rekomendasi: (a), karena konfigurasi yang dibutuhkan terlihat jelas dan hasilnya bisa diperiksa.
- Dampak bila dibiarkan: Pengaturan bisa terlewat ketika HTTPS diaktifkan.
- Status: Terjawab (2026-12-06, jawaban user: (a) SESSION_SECURE_COOKIE dicantumkan di contoh konfigurasi dan prosedur deploy, lalu respons HTTPS diperiksa; perubahan berkas konfigurasi = pekerjaan terpisah. D-415)

### T-B005 — Header keamanan sebelum data nyata

- ID sementara: P5-05
- Domain/berkas tujuan (usulan): 04-security-privacy.md [juga C: 07-environments.md]
- Dokumen lama & bagian: project_doc/07-security.md §9 dan §11 V8/V12 (baris 278–282, 293–297).
- Bukti kode: docker/staging/nginx.conf:1–39 dan bootstrap/app.php:25–38 tidak menetapkan header keamanan global. Header nosniff dipasang per respons di app/Http/Controllers/MedicalFileDownloadController.php:23, app/Http/Controllers/Staff/ReportController.php:51, app/Http/Controllers/Staff/VisitSummaryPdfController.php:25.
- Jenis: lain (status persiapan sebelum data nyata)
- Uraian: Dokumen mensyaratkan HSTS sebelum pemakaian data nyata. HSTS meminta browser tetap memakai HTTPS. Konfigurasi repo juga belum menetapkan header global untuk kebijakan sumber konten, pembingkaian halaman, atau referer. Lapisan tunnel atau hosting bisa menambah header dan belum diperiksa.
- Opsi: (a) Catat status repo dan tambahkan pemeriksaan header akhir ke checklist. (b) Selain (a), terapkan header yang disepakati pada lapisan deploy yang dipilih dalam tiket terpisah. (c) Catat bukti dari layanan hosting jika header sudah ditetapkan di sana.
- Rekomendasi: (b), karena konfigurasi di lapisan yang ditetapkan dan pemeriksaan respons akhir memberi bukti kesiapan sebelum data nyata.
- Dampak bila dibiarkan: Syarat transport bisa dianggap terpenuhi tanpa bukti dan perlindungan browser mungkin terlewat.
- Status: Terjawab (2026-12-06, jawaban user: (b) catat status repo, tambah pemeriksaan header ke checklist sebelum data nyata, terapkan header di lapisan deploy dalam pekerjaan terpisah. D-416)

### T-B006 — Level log per lingkungan

- ID sementara: P5-09
- Domain/berkas tujuan (usulan): 02-architecture.md; 04-security-privacy.md [juga C: 07-environments.md]
- Dokumen lama & bagian: project_doc/07-security.md §11 V7 (baris 292–294), project_doc/02-trd.md §5 Staging Docker (baris 344–362).
- Bukti kode: config/logging.php:64,71,79,89,95,107,118,125. Nama LOG_LEVEL ditemukan di .env.example dan .env.staging.example.
- Jenis: dokumen-tidak-lengkap
- Uraian: Banyak saluran log memakai debug sebagai nilai bawaan saat LOG_LEVEL tidak diberikan. Dokumen membahas larangan data sensitif dan tujuan pengiriman log, tetapi belum menetapkan tingkat rincian per lingkungan. Nilai yang aktif dan isi log deploy belum diperiksa.
- Opsi: (a) Tetapkan level yang sesuai untuk local, staging, dan production serta cara mengeceknya. (b) Catat perilaku bawaan dan serahkan pilihan ke prosedur deploy. (c) Atur nilai bawaan per lingkungan dalam tiket terpisah.
- Rekomendasi: (a), karena kebutuhan diagnosis dan jumlah rincian log bisa berbeda antarlingkungan.
- Dampak bila dibiarkan: Staging atau production bisa mencatat rincian berlebih ketika pengaturan terlewat.
- Status: Terjawab (2026-12-06, jawaban user: (a) level per lingkungan — local debug, staging info, production info — beserta cara mengecek. D-417, D-427)

### T-B007 — Retensi audit nonmedis 365 hari

- ID sementara: P5-10
- Domain/berkas tujuan (usulan): 04-security-privacy.md; 03-data-model.md [juga C: domains/10-reports-audit/spec.md]
- Dokumen lama & bagian: project_doc/01-prd.md §9.3 (baris 882–885), project_doc/05-backend-schema.md §2 (baris 27–42), project_doc/07-security.md §7 dan §12 (baris 203, 300–305), project_doc/10-decision-log.md §1 D-226 dan §4 OQ-10 (baris 258, 531).
- Bukti kode: app/Actions/Admin/CleanAuditLogs.php:16–25, config/activitylog.php:13, routes/console.php:18.
- Jenis: lain (risiko diterima, minta konfirmasi ulang)
- Uraian: Pembersihan permanen berjalan harian untuk audit yang lebih tua dari 365 hari, termasuk kategori kosong, dengan pengecualian kategori medical-records dan medical-files. Kode mengikuti keputusan retensi yang ada. Staging kini dapat diakses dari internet lewat tunnel dan kebijakan penghapusan untuk data nyata masih terbuka di OQ-10. Putuskan retensi umum di sini dan klasifikasi audit jenis gigi serta delegasi secara terpisah di T-B017 dan T-B018.
- Opsi: (a) Konfirmasi 365 hari sebagai aturan audit nonmedis dan tuntaskan OQ-10 sebelum data nyata. (b) Tunda pembersihan dalam tiket terpisah sampai kebijakan ditetapkan. (c) Tetapkan durasi berbeda per kategori setelah menilai kebutuhan audit.
- Rekomendasi: (a), karena keputusan tertulis sudah menetapkan durasi dan OQ-10 tetap perlu jawaban untuk data nyata.
- Dampak bila dibiarkan: Jejak lama untuk kegiatan seperti login dan pengaturan akan hilang, sementara aturan untuk data nyata belum dikunci.
- Status: Terjawab (2026-12-06, jawaban user: (a) 365 hari untuk audit nonmedis dikonfirmasi sebagai nilai bawaan; masa simpan kemudian diatur per kelompok oleh Superadmin (D-451); OQ-10 tetap terbuka sebelum data nyata. D-418)

## Kelompok 2 — Autentikasi dan akun

### T-B008 — Pemeriksaan izin saat mengubah profil dan sandi

- ID sementara: P1-04
- Domain/berkas tujuan (usulan): domains/01-auth-account/backend.md; 04-security-privacy.md [juga C: 05-code-style.md]
- Dokumen lama & bagian: project_doc/06-code-style.md §B5 (baris 232–255), project_doc/07-security.md §4 butir 1 (baris 109–113).
- Bukti kode: routes/settings.php:9–13,22–28, app/Http/Requests/Settings/ProfileUpdateRequest.php:9–22, app/Http/Requests/Settings/PasswordUpdateRequest.php:9–25, app/Http/Controllers/Settings/ProfileController.php:24–30, app/Http/Controllers/Settings/SecurityController.php:28–38.
- Jenis: kode-melanggar-dokumen
- Uraian: B5 memberi contoh authorize pada kelas validasi formulir, sedangkan 07 secara tegas mewajibkan Policy untuk rute yang mensyaratkan login dan aksi tulis. Dua request Settings tersebut tidak punya authorize. Kedua controller mengubah akun yang sedang login dan perubahan sandi juga memvalidasi sandi saat ini, tetapi keduanya tidak memanggil Policy.
- Opsi: (a) Tegakkan aturan Policy untuk kedua perubahan dalam tiket terpisah. (b) Jika pemeriksaan akun sendiri dinilai cukup, putuskan dan tulis pengecualian yang sempit beserta syaratnya. (c) Tentukan pemeriksaan yang berbeda untuk perubahan nama dan perubahan sandi.
- Rekomendasi: (a), karena aturan keamanan yang kini tertulis mewajibkan pemeriksaan izin yang eksplisit.
- Dampak bila dibiarkan: Dokumen dan implementasi memberi panduan berbeda untuk pengaturan akun dan untuk rute baru yang meniru pola tersebut.
- Status: Terjawab (2026-12-06, jawaban user: (b) pengecualian sempit "operasi pada akun sendiri" — ubah profil dan sandi cukup dijaga login dan akun sesi, ditambah sandi lama untuk ganti sandi; digabung dengan T-C024. D-428)

### T-B009 — Dua versi teks netral OTP di dokumen desain

- ID sementara: P1-06
- Domain/berkas tujuan (usulan): domains/01-auth-account/ui.md [juga C: design/05-ux-writing.md]
- Dokumen lama & bagian: project_doc/design/06-screens.md §1 (baris 42), project_doc/03-system-design.md §2.2 dan §5.6 (baris 176, 1729).
- Bukti kode: lang/id/otp.php:4 dan app/Http/Controllers/Auth/OtpPasswordResetController.php:41–45.
- Jenis: dokumen-bertentangan
- Uraian: Satu baris desain mengutip pesan pendek dan pesan lengkap. Kode memakai bentuk lengkap, “Jika nomor terdaftar, kode dikirim lewat WhatsApp.” Bentuk netral dipakai supaya respons tidak memberi tahu apakah nomor itu terdaftar.
- Opsi: (a) Pakai satu kutipan lengkap sesuai kode dan kontrak teknis. (b) Pakai ringkasan pendek dengan label bahwa itu parafrasa. (c) Putuskan teks produk lain dan selaraskan kode serta test dalam tiket terpisah.
- Rekomendasi: (a), karena teks produk yang tampil sudah jelas dan cocok dengan kutipan lengkap.
- Dampak bila dibiarkan: Penulis halaman atau test bisa memakai kutipan yang berbeda.
- Status: Terjawab (2026-12-06, jawaban user: (a) satu kutipan lengkap "Jika nomor terdaftar, kode dikirim lewat WhatsApp."; istilah untuk pasien "Kode OTP" (T-C013, D-431). D-430)

### T-B010 — Cakupan uji penyimpanan profil terhadap pendaftaran

- ID sementara: P1-08
- Domain/berkas tujuan (usulan): domains/01-auth-account/tests.md [juga C: 06-testing.md]
- Dokumen lama & bagian: project_doc/01-prd.md §6.1 AUTH-05 (baris 369–375), project_doc/08-testing.md §4 (baris 574–580, 2485–2538).
- Bukti kode: tests/Feature/Settings/ProfileUpdateTest.php:20–39,64–83 dan tests/Browser/ProfileSettingsTest.php:17–36. tests/Feature/Patients/FamilyMemberTest.php:141–170 menguji perubahan identitas, sebuah aksi lain.
- Jenis: lain (cakupan test belum terbukti)
- Uraian: AUTH-05 menyebut bahwa penyimpanan profil tidak memengaruhi pendaftaran yang sudah ada. Test profil yang diperiksa membandingkan akun, identitas pasien dan persetujuan atau memeriksa alur simpan nama. Pencarian pemanggilan rute profil di test belum menemukan pemeriksaan yang membandingkan pendaftaran sebelum dan setelah penyimpanan.
- Opsi: (a) Cari dan petakan uji langsung bila ada. (b) Bila pencarian itu tetap kosong, tambahkan uji perilaku dalam tiket terpisah. (c) Dokumentasikan cakupan tidak langsung yang sudah diperiksa.
- Rekomendasi: (a) lalu (b) bila perlu, karena kriteria penerimaan secara khusus menyebut pendaftaran yang sudah ada.
- Dampak bila dibiarkan: Perubahan pendaftaran yang tidak disengaja bisa lolos dari uji profil yang sudah teridentifikasi.
- Status: Terjawab (2026-12-06, jawaban user: (a) cari ulang; uji langsung tidak ditemukan, sehingga (b) uji perilaku baru menjadi pekerjaan terpisah; cakupan tidak langsung tests/Feature/Settings/ProfileUpdateTest.php:64–83 dicatat. D-432)

### T-B027 — Nama pasien diri sendiri tidak ikut berubah saat nama Profil diganti

- ID sementara: P6-01 (temuan sampingan pencarian ulang T-B010)
- Domain/berkas tujuan (usulan): domains/01-auth-account/spec.md; domains/01-auth-account/data.md
- Dokumen lama & bagian: project_doc/01-prd.md §6.1 AUTH-05 (baris 369–375, dengan AUTH-05 di baris 373). Tidak ditemukan aturan tentang sinkronisasi nama akun dan nama pasien diri sendiri.
- Bukti kode: app/Actions/Patients/RegisterPatientAccount.php:30,38–42 menyalin nama akun ke pasien diri sendiri saat registrasi. app/Http/Controllers/Settings/ProfileController.php:26 dan app/Concerns/ProfileValidationRules.php:17 menunjukkan bahwa simpan profil hanya mengubah `users.name`. app/Actions/Auth/ChangePhone.php:31–35 memperbarui nomor HP akun dan `patients.phone` pasien diri sendiri.
- Jenis: dokumen-tidak-lengkap
- Uraian: Budi mendaftar dengan nama “Budi”, lalu mengganti nama di Profil menjadi “Budi Santoso”. Akun menampilkan “Budi Santoso”, sedangkan petugas tetap melihat “Budi” di pendaftaran, antrean, dan rekam medis. Saat nomor HP akun diganti, nomor HP pasien diri sendiri ikut berubah. Nama pasien diri sendiri tetap seperti semula.
- Opsi: (a) Ubah nama pasien diri sendiri bersama nama akun seperti pada perubahan nomor HP (perubahan aplikasi dikerjakan terpisah). (b) Biarkan kedua nama terpisah dan tulis pemisahan itu sebagai aturan yang disengaja.
- Rekomendasi: Rekomendasi B belum diberikan; kedua opsi disajikan apa adanya ke user.
- Dampak bila dibiarkan: Petugas dan pasien melihat nama berbeda untuk orang yang sama, dan dokumen tidak menjelaskan nama mana yang benar.
- Status: Terjawab (2026-12-06, jawaban user: (a) nama pasien diri sendiri ikut berubah saat nama di Profil diganti, sama seperti nomor HP; perubahan kode terpisah. D-486)

## Kelompok 3 — Akses, organisasi, dan jadwal

### T-B011 — Operasi yang dikhususkan untuk Superadmin

- ID sementara: P2-01
- Domain/berkas tujuan (usulan): domains/02-access-organization/spec.md; domains/02-access-organization/backend.md; 04-security-privacy.md
- Dokumen lama & bagian: project_doc/01-prd.md §6.2 ACCESS-08 (baris 400), project_doc/10-decision-log.md §1 D-213 dan D-244 (baris 245, 276), project_doc/11-glossary.md §4 (baris 158–159).
- Bukti kode: app/Policies/BranchPolicy.php:11–19, app/Policies/DoctorPolicy.php:13–34, app/Policies/UserPolicy.php:12–21,33–35 dan app/Actions/Admin/UpdateUserAccess.php:26–29.
- Jenis: dokumen-bertentangan
- Uraian: ACCESS-08 dan D-244 butir (2) menempatkan pembuatan cabang, akun, dan dokter pada Superadmin. Policy pembuatan menerima akun dengan izin terkait selama akun tersebut tidak dibatasi sebagai Admin cabang. D-244 butir (6) P4 mengusulkan izin langsung tetap berlaku global untuk akun non-Admin. Perubahan role dan izin sendiri memiliki pemeriksaan role Superadmin.
- Opsi: (a) Tegakkan batas role sesuai ACCESS-08 untuk operasi yang dinyatakan khusus, dalam tiket terpisah. (b) Setujui bahwa izin langsung juga mencakup operasi itu dan selaraskan PRD atas arahan user. (c) Tetapkan operasi tertentu yang tetap dapat didelegasikan.
- Rekomendasi: (a), karena ACCESS-08 menetapkan siapa yang boleh melakukan pembuatan dan keputusan tentang izin langsung perlu dijelaskan per operasi.
- Dampak bila dibiarkan: Batas wewenang pembuatan akun, dokter, dan cabang dalam PRD berbeda dengan aturan yang diterapkan.
- Status: Terjawab (2026-12-06, jawaban user: model hak akses — izin langsung per akun dihapus, hak hanya dari role ditambah cabang Admin, profil dokter, atau assignment asisten; operasi khusus Superadmin mensyaratkan role; arah "Admin cabang boleh apa pun di cabangnya" masih terbuka (D-440). D-439)

### T-B012 — Pembuatan akun Superadmin pertama

- ID sementara: P2-02
- Domain/berkas tujuan (usulan): domains/02-access-organization/spec.md; domains/02-access-organization/backend.md [juga C: 07-environments.md]
- Dokumen lama & bagian: project_doc/01-prd.md §6.2 ACCESS-02 (baris 394), project_doc/11-glossary.md §2 dan §3 (baris 95, 137), project_doc/05-backend-schema.md §6 (baris 721–739).
- Bukti kode: app/Console/Commands/CreateSuperadminCommand.php:18–52, database/seeders/RoleAndPermissionSeeder.php:16–18, database/seeders/DatabaseSeeder.php:14–24, database/seeders/DemoDataSeeder.php:35–38,87–99.
- Jenis: dokumen-bertentangan
- Uraian: PRD dan tabel role glosarium menyebut akun pertama dibuat lewat seeder. Entri Superadmin utama di glosarium menunjuk perintah app:create-superadmin, yang memang tersedia dan memenuhi kriteria bahwa inisialisasi tidak bergantung pada akun Admin. Seeder role membuat peran, dan pembuatan akun demo tunduk pada cakupan T-B003.
- Opsi: (a) Tulis app:create-superadmin sebagai cara inisialisasi akun utama. (b) Putuskan pembuatan akun utama melalui seeder dan rancang mekanismenya dalam tiket terpisah. (c) Dokumenkan keduanya sesuai fungsi masing-masing.
- Rekomendasi: (a), karena sesuai jalur yang ada dan memenuhi kriteria penerimaan.
- Dampak bila dibiarkan: Petugas instalasi bisa menjalankan seeder dan mengira akun utama sudah tersedia.
- Status: Terjawab (2026-12-06, jawaban user: (a) akun Superadmin pertama dibuat dengan app:create-superadmin saat instalasi; seeder hanya peran dan akun demo. D-429)

## Kelompok 4 — Pendaftaran dan antrean

### T-B013 — Ringkasan antrean publik dapat menandai Terlambat

- ID sementara: P3-01, P5-06
- Domain/berkas tujuan (usulan): domains/05-queue/backend.md; 02-architecture.md; 04-security-privacy.md
- Dokumen lama & bagian: project_doc/01-prd.md §7.5 dan §8.3 butir 7 (baris 658–674, 734), project_doc/03-system-design.md §2.2 dan §7 (baris 481–487, 1764–1768), project_doc/07-security.md §11 V13 (baris 298), project_doc/10-decision-log.md §1 D-155 dan §2 DL-43 (baris 185, 480).
- Bukti kode: routes/polling.php:11–18, app/Http/Controllers/Polling/SessionSummaryController.php:14–23, app/Actions/Queue/MarkLateAppointments.php:24–29,41–57,62–68, app/Http/Resources/SessionSummaryResource.php:24–31, routes/console.php:15–16, tests/Feature/Polling/SessionSummaryTest.php:64–100.
- Jenis: lain (risiko diterima, minta konfirmasi ulang)
- Uraian: Dokumen teknis mengizinkan ringkasan publik dengan pembatas permintaan. Respons hanya memuat angka dan waktu sesi tanpa identitas pasien. Saat diminta, server dapat mengubah status Terdaftar menjadi Terlambat dan menaikkan versi antrean. PRD dan checklist keamanan meminta polling terotorisasi. Staging kini dapat diakses dari internet lewat tunnel, sehingga penggunaan untuk publik dan perubahan status saat membaca perlu ditinjau bersama. Lihat T-B001 untuk ketepatan IP yang dipakai pembatas.
- Opsi: (a) Pertahankan kedua perilaku dengan persetujuan eksplisit atas perubahan kontrak PRD. (b) Pertahankan ringkasan publik sebagai bacaan saja dan serahkan perubahan status ke tugas tiap menit dalam tiket terpisah. (c) Wajibkan login dan tinjau manfaat antrean publik.
- Rekomendasi: (b), karena manfaat angka antrean publik tetap tersedia dan perubahan status dapat dijalankan oleh tugas terjadwal. Kontrak otorisasi ringkasan publik dan harapan uji perlu disetujui user.
- Dampak bila dibiarkan: Permintaan publik tetap dapat memicu perubahan status serta penguncian data sesi, sementara PRD dan dokumen teknis memberi aturan berbeda.
- Status: Terjawab (2026-12-06, jawaban user: (b) ringkasan antrean publik hanya membaca; penandaan Terlambat oleh scheduler tiap menit dan halaman berlogin; PRD memuat pengecualian ringkasan publik; perubahan kode terpisah. D-452)

### T-B014 — Alasan saat petugas mengubah jadwal

- ID sementara: P3-02
- Domain/berkas tujuan (usulan): domains/04-booking/spec.md; domains/04-booking/backend.md; domains/04-booking/data.md [juga C: domains/08-assistant-calendar/backend.md]
- Dokumen lama & bagian: project_doc/01-prd.md §5.4 dan §6.4 BOOK-10 (baris 308, 438), project_doc/03-system-design.md §2.2 (baris 533–541), project_doc/05-backend-schema.md §4.4 (baris 276), project_doc/10-decision-log.md §1 D-316(a) dan §4 OQ-72 (baris 348, 589).
- Bukti kode: app/Http/Requests/Staff/RescheduleAppointmentRequest.php:20–24, app/Http/Requests/Staff/CancelAppointmentRequest.php:16–19, app/Actions/Appointments/RescheduleAppointment.php:68–87,109–124, tests/Feature/Appointments/StaffRescheduleReasonTest.php:31–76.
- Jenis: dokumen-bertentangan
- Uraian: PRD mewajibkan alasan ketika petugas mengubah jadwal atau membatalkan pendaftaran. Dialog kalender mewajibkan alasan, tetapi kesepakatan turunan D-316(a) membolehkan alasan kosong di server dan halaman ubah jadwal lama. Kolom cancellation_reason untuk pemindahan menyimpan teks otomatis. Alasan yang diisi disimpan di audit serta digabung dalam riwayat perubahan status. Pembatalan oleh petugas tetap mewajibkan alasan. OQ-72 masih terbuka.
- Opsi: (a) Wajibkan alasan di server dan halaman lama dalam tiket terpisah. (b) Pertahankan alasan opsional di server dan halaman lama dengan perubahan PRD atas arahan user. (c) Putuskan aturan lain untuk kanal pemindahan yang ditentukan.
- Rekomendasi: (a), karena memenuhi BOOK-10 pada kedua tampilan dan keputusan dapat dicatat melalui OQ-72.
- Dampak bila dibiarkan: Petugas dapat memindahkan pendaftaran melalui halaman lama tanpa alasan yang bisa ditelusuri.
- Status: Terjawab (2026-12-06, jawaban user: (a) alasan wajib saat petugas memindahkan jadwal di semua jalur; OQ-72 selesai; perubahan kode terpisah. D-434)

### T-B015 — Pilihan sesi lain saat pendaftaran daring penuh

- ID sementara: P3-03
- Domain/berkas tujuan (usulan): domains/04-booking/ui.md; domains/04-booking/spec.md [juga C: design/04-components/]
- Dokumen lama & bagian: project_doc/design/05-booking-flow.md §1, §4, §8 (baris 16, 148–149, 214), project_doc/03-system-design.md §2.2 dan §5.1 (baris 632, 1626), project_doc/01-prd.md §5.2 Q52 dan §6.4 BOOK-18 (baris 260–273, 446).
- Bukti kode: app/Actions/Appointments/EnsureAppointmentSessionAvailable.php:39–41, app/Actions/Appointments/CreateOnlineAppointment.php:25–32, app/Actions/Appointments/CreateStaffAppointment.php:29–35,54–60, app/Http/Controllers/Staff/WalkInController.php:100–137, lang/id/appointments.php:27.
- Jenis: dokumen-bertentangan
- Uraian: Desain menawarkan alternatif untuk pasien daring, tetapi kode hanya meminta pasien memilih sesi lain. Daftar sesi alternatif tersedia di jalur petugas, termasuk pendaftaran pasien yang datang langsung, sesuai kebutuhan BOOK-18.
- Opsi: (a) Sesuaikan dokumen desain dengan kontrak yang ada. (b) Setujui daftar alternatif untuk pasien daring dan kerjakan di tiket terpisah. (c) Tentukan perubahan arahan teks bagi pasien tanpa daftar otomatis.
- Rekomendasi: (a), karena cakupan alternatif yang ditetapkan PRD adalah jalur walk-in.
- Dampak bila dibiarkan: Dokumen desain menjanjikan data yang tidak dikirim saat pendaftaran daring.
- Status: Terjawab (2026-12-06, jawaban user: (a) daftar sesi alternatif hanya di jalur petugas dan walk-in; pasien daring memilih sesi lain sendiri. D-435)

### T-B016 — Status pendaftaran saat sesi dibatalkan

- ID sementara: P3-04
- Domain/berkas tujuan (usulan): domains/03-schedule-sessions/spec.md; domains/04-booking/spec.md; domains/05-queue/spec.md [juga C: domains/09-notifications/backend.md]
- Dokumen lama & bagian: project_doc/01-prd.md §6.3 SCHED-12, §6.4 BOOK-16 dan §6.5 QUEUE-11 (baris 421, 444, 464), project_doc/03-system-design.md §2.2 dan §5.3 (baris 659, 818, 1599–1676).
- Bukti kode: app/Actions/Schedules/SaveSession.php:38–48,125–151,175–185, app/Actions/Appointments/CancelUndecidedAppointments.php:22–52, app/Actions/Queue/MarkLateAppointments.php:24–29, app/Support/StaffQueueData.php:81–96, app/Http/Controllers/Patient/DashboardController.php:24–31, app/Support/StaffDashboardData.php:39–55.
- Jenis: dokumen-tidak-lengkap
- Uraian: SaveSession mencatat dan memberi tahu pendaftar terdampak tanpa mengubah status. Pendaftaran menunggu tetap menunggu sampai tugas akhir sesi memprosesnya. Pendaftaran Terdaftar bisa tetap muncul sebagai Mendatang dan dihitung di dashboard petugas, serta bisa dievaluasi menjadi Terlambat. Pilihan sesi di layar antrean mengecualikan sesi Dibatalkan. Dokumen belum menetapkan satu hasil untuk pendaftaran aktif ketika sesi dibatalkan.
- Opsi: (a) Batalkan pendaftaran yang masih aktif, kembalikan kuota sesuai transisi, dan beri tahu pasien dalam tiket terpisah. (b) Pertahankan pendaftaran untuk tindak lanjut petugas dengan aturan yang jelas tentang tampilan dan aksi. (c) Pertahankan perilaku sekarang dan tulis konsekuensinya.
- Rekomendasi: (a), karena status pendaftaran dan pemberitahuan perlu memberi kepastian yang sama bahwa sesi dibatalkan.
- Dampak bila dibiarkan: Pasien bisa melihat pendaftaran aktif untuk sesi yang sudah dibatalkan, dan status antrean bisa berubah setelah pembatalan.
- Status: Terjawab (2026-12-06, jawaban user: (a) pendaftaran aktif dibatalkan otomatis, kuota kembali, pasien diberi tahu lewat notifikasi website dan WhatsApp; perubahan kode terpisah. D-436, D-453, D-480)

## Kelompok 5 — Rekam klinis

### T-B017 — Riwayat perubahan jenis gigi ikut dibersihkan

- ID sementara: P4-01
- Domain/berkas tujuan (usulan): domains/06-clinical-records/spec.md; 04-security-privacy.md [juga C: domains/07-odontogram/backend.md, domains/10-reports-audit/spec.md]
- Dokumen lama & bagian: project_doc/03-system-design.md §2.2 (baris 287–298), project_doc/10-decision-log.md §1 D-258 (baris 290), project_doc/07-security.md §7 (baris 197, 203).
- Bukti kode: app/Actions/Periodontal/SetPatientDentition.php:33–35, app/Actions/Admin/CleanAuditLogs.php:16–25, config/activitylog.php:13.
- Jenis: dokumen-bertentangan
- Uraian: D-258 menetapkan jenis gigi sebagai bagian rekam medis, sementara riwayat perubahan dengan nilai lama, nilai baru, dan ID kunjungan tercatat di kategori patients. Kategori itu ikut pembersihan setelah 365 hari menurut T-B007. Staging dapat diakses dari internet lewat tunnel dan aturan retensi perlu dikonfirmasi sebelum dipakai untuk data nyata. T-B018 membahas audit hak edit, yang memerlukan keputusan tersendiri.
- Opsi: (a) Simpan audit jenis gigi di kategori medis dalam tiket terpisah dan tangani jejak lama yang masih tersedia. (b) Kecualikan entri jenis gigi dari pembersihan tanpa memindahkan kategori. (c) Pertahankan 365 hari bila user menetapkan aturan retensi khusus untuk jejak ini.
- Rekomendasi: (a), karena mengelompokkan perubahan jenis gigi bersama jejak medis sesuai D-258 dan aturan retensi yang berlaku.
- Dampak bila dibiarkan: Riwayat perubahan jenis gigi dapat hilang walaupun jenis gigi merupakan bagian rekam medis.
- Status: Terjawab (2026-12-06, jawaban user: (a) audit jenis gigi disimpan di kelompok jejak medis yang tidak dibersihkan, termasuk jejak lama; perubahan kode terpisah. D-441)

### T-B018 — Riwayat pemberian hak edit medis ikut dibersihkan

- ID sementara: P4-02
- Domain/berkas tujuan (usulan): domains/06-clinical-records/spec.md; 04-security-privacy.md [juga C: domains/10-reports-audit/spec.md]
- Dokumen lama & bagian: project_doc/01-prd.md §12.5 (baris 1119–1130), project_doc/07-security.md §7 (baris 195, 203), project_doc/10-decision-log.md §1 D-226 (baris 258).
- Bukti kode: app/Actions/Assistants/GrantMedicalEditDelegation.php:37–45, app/Actions/Assistants/RevokeMedicalEditDelegation.php:23–28, app/Actions/Assistants/RevokeAssignment.php:40–51, app/Actions/Assistants/RequestMedicalEditDelegation.php:43–44, app/Actions/Assistants/ApproveMedicalEditDelegationRequest.php:33–34, app/Actions/Assistants/RejectMedicalEditDelegationRequest.php:26–27, app/Actions/Admin/CleanAuditLogs.php:16–25.
- Jenis: lain (risiko diterima, minta konfirmasi ulang)
- Uraian: Audit pemberian, pencabutan, permintaan, dan keputusan delegasi edit tercatat di kategori access dan ikut pembersihan 365 hari. PRD meminta pencatatan perubahan hak tanpa menetapkan masa simpan jejak ini. Staging dapat diakses dari internet lewat tunnel. Keputusan retensi umum ada di T-B007 dan riwayat perubahan data jenis gigi ada di T-B017.
- Opsi: (a) Konfirmasi bahwa 365 hari cukup untuk jejak hak edit. (b) Simpan permanen jejak delegasi edit medis melalui klasifikasi khusus dalam tiket terpisah. (c) Tetapkan masa simpan lebih panjang untuk jejak tersebut.
- Rekomendasi: (b), karena jejak ini diperlukan untuk menelusuri siapa yang pernah mendapat hak mengubah rekam medis.
- Dampak bila dibiarkan: Audit lama tidak lagi bisa menjelaskan siapa yang memberi, mencabut atau meminta hak edit.
- Status: Terjawab (2026-12-06, jawaban user: (b) dengan perluasan — jejak delegasi edit medis disimpan selamanya di kelompok baru yang terkunci, dan masa simpan kelompok lain diatur Superadmin. D-451)

### T-B019 — Akses klinis akun dokter sekaligus asisten

- ID sementara: P4-03
- Domain/berkas tujuan (usulan): domains/06-clinical-records/backend.md; domains/02-access-organization/spec.md [juga C: domains/08-assistant-calendar/spec.md]
- Dokumen lama & bagian: project_doc/03-system-design.md §2.2 dan §4 (baris 234–243, 299–317, 1584–1596), project_doc/07-security.md §6 (baris 159–180), project_doc/10-decision-log.md §4 OQ-68 (baris 585).
- Bukti kode: app/Policies/VisitPolicy.php:29–43,60–98,105–111, app/Actions/MedicalRecords/SaveMedicalRecord.php:27–48, app/Policies/MedicalFilePolicy.php:22–42.
- Jenis: dokumen-tidak-lengkap
- Uraian: Kode mendahulukan peran dokter saat menyunting dan mengatur visibilitas rekam medis. Akun dokter sekaligus asisten tidak memakai jalur delegasi asisten pada kunjungan milik dokter lain melalui pemeriksaan tersebut. Audit simpan memilih metode langsung untuk akun berperan dokter. Untuk unduhan, aturan memeriksa akses staf lalu pasien sudah tertulis. OQ-68 membahas kalender dan dashboard.
- Opsi: (a) Pertahankan dan dokumentasikan urutan pemeriksaan untuk aksi yang disebut. (b) Izinkan jalur delegasi asisten yang sah dalam tiket terpisah dan catat jalur yang benar di audit. (c) Jadikan satu akun satu peran setelah menilai dampak akun yang ada.
- Rekomendasi: (a), karena mempertahankan batas akses yang sekarang dan memberi aturan yang dapat diperiksa sebelum memperluas wewenang klinis.
- Dampak bila dibiarkan: Petugas dapat mengira delegasi asisten berlaku pada akun dengan dua peran dan mengalami penolakan yang sulit dijelaskan.
- Status: Terjawab (2026-12-06, jawaban user: (b) akun dokter sekaligus asisten boleh menyunting rekam medis pasien dokter lain lewat izin edit yang diberikan dokter itu kepada asistennya; catatan riwayat menulis jalur yang benar; perubahan kode terpisah. D-485)

### T-B020 — Aturan hapus pada relasi tabel klinis

- ID sementara: P4-04
- Domain/berkas tujuan (usulan): 03-data-model.md; domains/06-clinical-records/data.md
- Dokumen lama & bagian: project_doc/05-backend-schema.md §1 butir 8 dan §4.8.1–§4.8.8 (baris 23, 334–543).
- Bukti kode: database/migrations/2026_11_11_090000_create_visits_table.php:13–16, database/migrations/2026_11_12_013010_create_medical_records_table.php:13,23, database/migrations/2026_11_12_013011_create_medical_record_visibilities_table.php:13,16, database/migrations/2026_11_08_063002_create_medical_edit_delegations_table.php:13–15, database/migrations/2026_11_12_130000_create_medical_edit_delegation_requests_table.php:13–15,21–25, database/migrations/2026_11_12_013012_create_medical_change_requests_table.php:13–15, database/migrations/2026_11_12_013015_create_follow_ups_table.php:13–15,19.
- Jenis: dokumen-tidak-lengkap
- Uraian: Aturan umum sudah menetapkan restrictOnDelete, tetapi uraian per tabel yang diperiksa tidak menuliskan aksi hapus untuk relasi tersebut. Migrasi menolak penghapusan baris induk selama masih punya baris terkait. §4.8.7a–b sudah mencantumkan aturan ini.
- Opsi: (a) Nyatakan aksi hapus pada spesifikasi relasi per tabel dan tautkan aturan umum. (b) Rujuk aturan umum dari setiap blok tabel tanpa mengulang aksi untuk relasi yang normal. (c) Pertahankan rujukan implisit.
- Rekomendasi: (a), karena pembaca spesifikasi tabel perlu langsung mengetahui aksi hapus dan kontrak data meminta rincian FK.
- Dampak bila dibiarkan: Pembaca tabel bisa keliru memperlakukan relasi klinis sebagai relasi yang menghapus baris terkait secara otomatis.
- Status: Terjawab (2026-12-06, jawaban user: (a) aksi hapus ditulis di setiap blok tabel klinis; berlaku juga untuk T-C040; perilaku aplikasi tetap. D-443)

### T-B021 — Status HTTP unggah lampiran di luar lingkup

- ID sementara: P4-06
- Domain/berkas tujuan (usulan): domains/06-clinical-records/backend.md; 04-security-privacy.md [juga C: 06-testing.md]
- Dokumen lama & bagian: project_doc/01-prd.md §6.7 FILE-03 (baris 534), project_doc/03-system-design.md §2.2 D-184 (baris 318–328), project_doc/07-security.md §6 (baris 159–180).
- Bukti kode: app/Policies/VisitPolicy.php:139–166, tests/Feature/MedicalFiles/UploadMedicalFileTest.php:281–293.
- Jenis: dokumen-bertentangan
- Uraian: FILE-03 menyebut 403 untuk pengguna tanpa izin maupun di luar lingkup kunjungan. Saat mengunggah lampiran, Policy memberi 403 jika peran atau izin tidak sesuai dan 404 jika kunjungan berada di luar lingkup. Test unggah memeriksa keduanya, termasuk dokter lain dan asisten yang penugasannya sudah dicabut. Respons 404 mengurangi informasi tentang keberadaan kunjungan.
- Opsi: (a) Samakan semua penolakan dengan 403 mengikuti bunyi FILE-03 dalam tiket terpisah. (b) Atas arahan user, selaraskan FILE-03 dengan 403 tanpa izin dan 404 di luar lingkup. (c) Putuskan aturan umum respons akses di luar lingkup lalu terapkan pada lampiran.
- Rekomendasi: (b), karena mempertahankan perlindungan informasi kunjungan dengan aturan eksplisit.
- Dampak bila dibiarkan: Pembaca PRD akan mengharapkan status yang berbeda dari implementasi dan uji unggah.
- Status: Terjawab (2026-12-06, jawaban user: (b) sebagai aturan umum aplikasi — tanpa izin atau peran 403, di luar lingkup 404; PRD diselaraskan; aplikasi tidak berubah. D-444)

## Kelompok 6 — Arsitektur dan model data

### T-B022 — Zona aplikasi, klinik dan cabang

- ID sementara: P5-07
- Domain/berkas tujuan (usulan): 02-architecture.md; 03-data-model.md; domains/03-schedule-sessions/backend.md [juga C: 07-environments.md, domains/08-assistant-calendar/backend.md, domains/10-reports-audit/backend.md]
- Dokumen lama & bagian: project_doc/02-trd.md §6 (baris 364–373), project_doc/03-system-design.md §6 (baris 1749–1760), project_doc/05-backend-schema.md §1 butir 4 (baris 19).
- Bukti kode: routes/console.php:14–18, config/app.php:68, config/clinic.php:12, database/migrations/2026_11_07_151912_create_branches_table.php:16, app/Actions/Schedules/GenerateSessions.php:37–47,57–70, app/Support/AssistantCalendarData.php:49–52, app/Http/Middleware/HandleInertiaRequests.php:54–55.
- Jenis: dokumen-tidak-lengkap
- Uraian: Generator berjalan pukul 01.00 dalam zona aplikasi UTC, sementara hitungan tanggal dan jam sesi mengikuti zona cabang. Pembersihan audit dijadwalkan pukul 03.00 menurut zona klinik. Zona klinik juga dikirim sebagai data bersama Inertia dan dipakai kalender ketika zona cabang tidak tersedia. Istilah waktu server di TRD kurang jelas tentang zona yang menentukan jam generator.
- Opsi: (a) Dokumentasikan ketiga sumber zona dan kegunaan masing-masing. (b) Tetapkan zona eksplisit untuk jadwal generator dalam tiket terpisah. (c) Putuskan jadwal generator baru berdasarkan jam klinik atau cabang.
- Rekomendasi: (a), karena memisahkan waktu tugas terjadwal dari jam sesi yang dilihat pasien.
- Dampak bila dibiarkan: Petugas bisa salah memperkirakan jam penerbitan sesi dan memilih zona sumber yang keliru ketika menambah cabang.
- Status: Terjawab (2026-12-06, jawaban user: (a) tiga sumber zona waktu dan kegunaannya ditulis. D-469)

### T-B023 — APP_TIMEZONE disebut tetapi tidak dipakai

- ID sementara: P5-08
- Domain/berkas tujuan (usulan): 03-data-model.md [juga C: 07-environments.md]
- Dokumen lama & bagian: project_doc/05-backend-schema.md §1 butir 4 (baris 19), project_doc/02-trd.md §5 (baris 333).
- Bukti kode: config/app.php:68 menetapkan UTC langsung. Nama APP_TIMEZONE tidak ditemukan di .env.example dan .env.staging.example.
- Jenis: dokumen-bertentangan
- Uraian: Dokumen skema menyebut APP_TIMEZONE sebagai bagian dari aturan penyimpanan waktu. TRD dan kode menyatakan zona aplikasi diatur langsung ke UTC pada konfigurasi. T-B022 membahas zona yang dipakai untuk tugas terjadwal dan sesi.
- Opsi: (a) Catat bahwa UTC ditetapkan di config/app.php. (b) Jadikan zona aplikasi dapat diatur melalui APP_TIMEZONE dalam tiket terpisah dan rancang ulang aturan penyimpanan waktu. (c) Dokumentasikan sumber konfigurasi lain bila memang diputuskan.
- Rekomendasi: (a), karena sesuai kode dan mempertahankan satu aturan penyimpanan UTC.
- Dampak bila dibiarkan: Petugas deploy dapat menambah variabel yang tidak mengubah zona aplikasi.
- Status: Terjawab (2026-12-06, jawaban user: (a) UTC ditetapkan langsung di config/app.php; APP_TIMEZONE tidak dipakai. D-469)

### T-B024 — Peta folder backend belum lengkap

- ID sementara: P5-12
- Domain/berkas tujuan (usulan): 02-architecture.md [juga C: domains/12-whatsapp-service/backend.md]
- Dokumen lama & bagian: project_doc/03-system-design.md §2.2 (baris 66–171, termasuk baris 151).
- Bukti kode: app/Providers/AppServiceProvider.php dan app/Providers/FortifyServiceProvider.php, app/Concerns/{ManualResetIssueRules,PasswordValidationRules,ProfileValidationRules}.php, app/Http/Requests/Settings/{ProfileUpdateRequest,PasswordUpdateRequest,PhoneUpdateRequest}.php. app/Integrations/WhatsappServiceClient.php:64–91 dan app/Support/WhatsappStatusData.php:47 menunjukkan pemakaian WhatsappAccount dan WhatsappServiceStatus.
- Jenis: dokumen-tidak-lengkap
- Uraian: Peta backend belum mencantumkan Providers, Concerns, request Settings, dan dua kelas hasil integrasi WhatsApp. Folder itu dipakai untuk pendaftaran pengaturan aplikasi, aturan validasi bersama, dan pengaturan akun.
- Opsi: (a) Lengkapi peta dengan folder dan contoh kelas yang relevan. (b) Tambah nama folder saja dan tautkan rincian ke dokumen domain. (c) Pertahankan peta sebagai ringkasan dan tandai bahwa daftarnya selektif.
- Rekomendasi: (a), karena folder dan contoh kelas membantu menemukan kode yang sudah ada sebelum membuat komponen baru.
- Dampak bila dibiarkan: Pengembang dapat melewatkan aturan atau kelas yang sudah tersedia.
- Status: Terjawab (2026-12-06, jawaban user: (a) peta folder dilengkapi dengan contoh kelas. D-469)

### T-B025 — Letak gerbang sandi, persetujuan dan onboarding

- ID sementara: P5-13
- Domain/berkas tujuan (usulan): 02-architecture.md
- Dokumen lama & bagian: project_doc/03-system-design.md §3 butir 1 (baris 1572).
- Bukti kode: bootstrap/app.php:27–37, app/Http/Middleware/EnsurePasswordIsChanged.php:15–22, app/Http/Middleware/EnsureConsentIsCurrent.php:17–23, app/Http/Middleware/EnsureAssignmentOnboardingIsComplete.php:17–25.
- Jenis: dokumen-usang
- Uraian: Dokumen menempatkan gerbang sandi dan persetujuan dalam grup rute terautentikasi dan menyebut gerbang onboarding dipasang global. Ketiga pemeriksaan sebenarnya ditambahkan ke grup web, melewatkan tamu, dan diprioritaskan setelah autentikasi bila rute memakainya.
- Opsi: (a) Tulis letak ketiga pemeriksaan dan urutan prioritasnya. (b) Ubah letaknya ke grup rute terautentikasi dalam tiket terpisah setelah meninjau semua rute web. (c) Pertahankan uraian singkat dengan rujukan yang menunjukkan letak sebenarnya.
- Rekomendasi: (a), karena menjelaskan perilaku pada rute publik dan rute dengan login tanpa memindahkan pemeriksaan.
- Dampak bila dibiarkan: Pengembang bisa salah memperkirakan pemeriksaan mana yang dijalankan ketika menambah rute.
- Status: Terjawab (2026-12-06, jawaban user: (a) letak dan urutan prioritas tiga pemeriksaan ditulis. D-469)

### T-B026 — Indeks tabel dan pemilik lintas domain

- ID sementara: P5-14
- Domain/berkas tujuan (usulan): 03-data-model.md [juga C: domains/07-odontogram/data.md, domains/09-notifications/data.md, domains/10-reports-audit/data.md, domains/11-admin-settings/data.md, domains/12-whatsapp-service/data.md]
- Dokumen lama & bagian: project_doc/05-backend-schema.md §2–§4 (baris 27–689), project_doc/04-erd.md §1–§4 (baris 14–329).
- Bukti kode: database/migrations/ memuat 48 pemanggilan Schema::create, termasuk lima tabel Spatie bernama lewat konfigurasi di database/migrations/2026_11_07_111409_create_permission_tables.php:26,38,54,77,100.
- Jenis: dokumen-tidak-lengkap
- Uraian: Skema mengelompokkan tabel per topik tanpa indeks pemilik. Hitungan 43 hanya mencakup nama literal. Kepemilikan perlu dikonfirmasi untuk users, dua tabel penghubung audit, consent_texts, number_sequences, appointment_sessions, appointments, appointment_events, visits, otp_challenges, dan whatsapp_delivery_attempts yang dipakai lintas domain.
- Opsi: (a) Buat satu indeks di model data setelah pemilik tabel lintas domain dikonfirmasi. (b) Buat indeks tabel dan tandai pemilik yang masih terbuka. (c) Pakai indeks per domain dengan rujukan silang untuk tabel bersama.
- Rekomendasi: (a), karena pembaca mendapat satu tempat untuk menemukan spesifikasi setiap tabel tanpa menggandakan definisi.
- Dampak bila dibiarkan: Uraian tabel lintas domain berisiko ditulis di dua tempat atau terlewat.
- Status: Terjawab (2026-12-06, jawaban user: (a) satu indeks tabel ke domain pemilik setelah pemilik lintas domain dikonfirmasi lewat peta migrasi. D-469)

## Kelompok 7 — Temuan saat penulisan dokumen

### T-B028 — Bentrok sesi dokter pada sesi otomatis dan jadwal mingguan

- ID sementara: G2-03-01 (pertanyaan penulis domain 03)
- Domain/berkas tujuan (usulan): domains/03-schedule-sessions/spec.md; domains/03-schedule-sessions/data.md; domains/03-schedule-sessions/tests.md
- Dokumen lama & bagian: project_doc/01-prd.md §6.3 SCHED-10 (baris 419), project_doc/10-decision-log.md §1 D-98 (baris 126).
- Bukti kode: app/Actions/Schedules/SaveSession.php:194–205,209–214 menolak irisan sesi manual untuk dokter yang sama dengan pesan `sessions.overlap`. app/Actions/Schedules/GenerateSessions.php:57–71 memakai `insertOrIgnore` dengan indeks unik dokter dan jam mulai di database/migrations/2026_11_09_070002_create_appointment_sessions_table.php:25. Penyimpanan jadwal praktik, pengecualian, dan onboarding tidak mengecek irisan, sebagaimana diperiksa di audit jalur jadwal dan sesi. Lihat app/Actions/Schedules/SavePracticeSchedule.php:20–45, app/Actions/Schedules/SaveScheduleException.php:18–42 dan app/Actions/Assistants/CompleteAssignmentOnboarding.php:56–64.
- Jenis: kode-melanggar-dokumen
- Uraian: drg. Sari memiliki jadwal Senin 09.00–12.00 di Padang dan 10.00–13.00 di Bukittinggi. Jika dua rentang itu dibuat sebagai sesi manual, sesi kedua ditolak. Jika generator menerbitkan sesi dengan kedua rentang itu, keduanya dapat terbit karena jam mulainya berbeda.
- Opsi: (a) Periksa bentrok hanya pada sesi manual, dengan generator tetap mengikuti D-98. (b) Berlakukan aturan bentrok pada semua jalur penerbitan.
- Rekomendasi: Penulis mengusulkan (a) karena mengikuti perilaku generator yang ditetapkan D-98. B menyerahkan pilihan ke user.
- Dampak bila dibiarkan: Satu dokter bisa memiliki dua sesi beririsan dan pasien bisa terdaftar di keduanya.
- Status: Terjawab (2026-12-07, jawaban user: (b) diperkuat — sesi dokter yang sama tidak boleh bentrok di semua jalur (sesi manual, jadwal mingguan, pengecualian, generator otomatis, onboarding asisten, ubah jam sesi), lintas cabang, siapa pun pembuatnya; interval setengah terbuka dalam waktu absolut, pemeriksaan dalam transaksi dengan kunci per dokter, generator melewati sesi bentrok dan mencatatnya; perubahan kode terpisah. D-489)

### T-B029 — Pendaftaran satu pasien di sesi yang jamnya beririsan

- ID sementara: G2-AUDIT-01 (temuan sampingan audit jalur D-489)
- Domain/berkas tujuan (usulan): domains/04-booking/spec.md; domains/04-booking/data.md; domains/05-queue/spec.md
- Dokumen lama & bagian: project_doc/01-prd.md §6.4 BOOK-03 (baris 431).
- Bukti kode: app/Enums/AppointmentStatus.php:34–40 mendefinisikan status yang memakai kuota untuk aturan satu pasien per sesi. app/Actions/Appointments/EnsureAppointmentSessionAvailable.php:31–40 memeriksa duplikat pada sesi yang sama. Audit jalur jadwal dan sesi menunjukkan bahwa pendaftaran daring, walk-in, ubah jadwal mandiri atau staf, persetujuan, dan pemulihan antrean tidak membandingkan interval sesi lain milik pasien yang sama. Pemulihan berjalan di app/Actions/Queue/RestoreAppointmentToQueue.php:27–49.
- Jenis: dokumen-tidak-lengkap
- Uraian: Rina bisa terdaftar Senin 09.00–10.00 di sesi drg. Sari di Padang dan Senin 09.30–10.30 di sesi drg. Budi di Bukittinggi. Aturan satu pendaftaran aktif per sesi tidak mencegah kedua pendaftaran itu.
- Opsi: (a) Tolak pendaftaran yang beririsan di semua jalur. (b) Izinkan sebagai aturan yang disengaja. (c) Tampilkan peringatan kepada petugas dan tetap izinkan pendaftaran.
- Rekomendasi: (a), supaya satu pasien tidak memegang dua pendaftaran aktif pada waktu yang sama.
- Dampak bila dibiarkan: Pasien yang sama bisa memegang dua pendaftaran aktif yang jamnya bentrok.
- Status: Terjawab (2026-12-07, jawaban user: (a) diperkuat — satu pasien hanya boleh punya pendaftaran aktif di satu waktu dan satu cabang; pendaftaran yang beririsan dengan pendaftaran aktif pasien yang sama ditolak di semua jalur; berlaku per pasien, anggota keluarga adalah pasien lain; perubahan kode terpisah. D-491)

### T-B030 — Pembatas laju endpoint verifikasi OTP dan reset sandi

- ID sementara: G2-SEC-01 (temuan penulis 04-security)
- Domain/berkas tujuan (usulan): 04-security-privacy.md; domains/01-auth-account/backend.md
- Dokumen lama & bagian: project_doc/07-security.md §2, §3, dan §3a (baris 29, 35, 82, 102) memuat pembatas untuk login, kode undangan asisten, `otp-request`, dan `manual-reset-code`. Tidak ditemukan aturan khusus untuk `verify-otp` dan `reset-password`.
- Bukti kode: routes/web.php:31,33 — POST `verify-otp` dan POST `reset-password` tanpa middleware `throttle`. routes/staff.php:63 dan routes/admin.php:44 — pembuatan kode reset manual oleh staf dan admin, tanpa `throttle`. Yang sudah dibatasi (app/Providers/FortifyServiceProvider.php:115,125,135,157,170): `settings-password`, `temporary-password`, `otp-request`, `manual-reset-code`, `login`. Penahan risiko: app/Actions/Otp/VerifyPasswordResetOtp.php:38,55–57 mengunci tantangan dengan `lockForUpdate` dan mengubah status menjadi Terkunci setelah `otp_max_attempts` (5, config/clinic.php:30) salah; token reset berlaku 15 menit (config/clinic.php:37, VerifyPasswordResetOtp.php:68).
- Jenis: dokumen-tidak-lengkap
- Uraian: Orang iseng tidak bisa menebak Kode OTP tanpa batas karena tantangan terkunci setelah 5 salah, tetapi tidak ada batas berapa kali per menit halaman itu boleh dikirimi.
- Opsi: (a) Tambah pembatas laju untuk semua endpoint itu (pekerjaan kode terpisah). (b) Risiko diterima dengan alasan penahan di atas. (c) Pembatas hanya untuk endpoint publik (verify-otp, reset-password).
- Rekomendasi: (c), karena endpoint publik paling terbuka bagi permintaan berulang, sedangkan dua endpoint staf dan admin sudah di balik login.
- Dampak bila dibiarkan: Endpoint publik bisa dikirimi permintaan berulang tanpa batas laju.
- Status: Terjawab (2026-12-07, jawaban user: (c) pembatas laju per menit untuk endpoint publik POST /verify-otp dan POST /reset-password; endpoint kode reset manual staf/admin tidak dibatasi; angka batas saat tiket; perubahan kode terpisah. D-506)

### T-B031 — Dua pemeriksaan praktik sah yang berbeda untuk dokter nonaktif

- ID sementara: G3-0102-05 (temuan peninjau G3)
- Domain/berkas tujuan (usulan): domains/02-access-organization/spec.md; domains/02-access-organization/backend.md
- Dokumen lama & bagian: project_doc/07-security.md §4 butir 3, 6, dan 10 (baris 113, 116, 122) menyebut `canOperatePractice` dan `DoctorBranch::scopeOperableBy`; project_doc/03-system-design.md §2.2 (baris 261) menulis scope asisten "tanpa syarat `doctor.is_active` tambahan". Tidak ditemukan aturan tertulis yang menyamakan kedua jalur untuk dokter nonaktif.
- Bukti kode: app/Models/User.php:126–152 (`canOperatePractice`: pasangan dokter–cabang aktif dan cabang aktif; tidak memeriksa `doctors.is_active`) dan app/Models/DoctorBranch.php:33–35 (`scopeOperableBy`: pasangan aktif, dokter aktif, dan cabang aktif).
- Jenis: lain (dua jalur kode tidak konsisten)
- Uraian: Superadmin menonaktifkan drg. Sari. Daftar praktik tidak lagi menampilkan praktiknya, tetapi pemeriksaan izin tertentu masih menganggap praktik itu sah.
- Opsi: (a) Samakan dengan scope, sehingga dokter nonaktif menutup praktik di semua jalur (pekerjaan kode terpisah). (b) Tulis kedua jalur sebagai perilaku sengaja. (c) Periksa dulu jalur pemakai `canOperatePractice`, lalu putuskan.
- Rekomendasi: (a), supaya satu aturan menentukan praktik yang sah.
- Dampak bila dibiarkan: Dokter nonaktif masih bisa lolos sebagian pemeriksaan operasional.
- Status: Terjawab (2026-12-07, jawaban user: (a) dokter nonaktif menutup praktik di semua jalur; canOperatePractice disamakan dengan scopeOperableBy; perubahan kode terpisah. D-511)

## Peta ID sementara

| ID sementara | Nomor temuan atau alasan |
|---|---|
| P1-01 | T-B001 |
| P1-02 | T-B002 |
| P1-03 | T-B003 |
| P1-04 | T-B008 |
| P1-05 | T-B004 |
| P1-06 | T-B009 |
| P1-07 | Tidak dimasukkan. Daftar mengecualikan NIK dan detail menampilkannya sesuai batas yang tertulis. |
| P1-08 | T-B010 |
| P2-01 | T-B011 |
| P2-01 lama | Tidak dimasukkan. Anotasi riwayat adalah catatan proses penulisan ulang, sedangkan ID P2-01 pada laporan final membahas izin Superadmin. |
| P2-02 | T-B012 |
| P2-02 lama | Tidak dimasukkan. Teks JSX diperbolehkan oleh aturan sumber teks UI, sedangkan ID P2-02 pada laporan final membahas inisialisasi Superadmin. |
| P3-01 | T-B013 |
| P3-02 | T-B014 |
| P3-03 | T-B015 |
| P3-04 | T-B016 |
| P4-01 | T-B017 |
| P4-02 | T-B018 |
| P4-03 | T-B019 |
| P4-04 | T-B020 |
| P4-05 | Tidak dimasukkan. Penelusur tidak menemukan kembali isi calon beserta buktinya. |
| P4-06 | T-B021 |
| P5-01 | T-B003 |
| P5-02 | T-B002 |
| P5-03 | T-B001 |
| P5-04 | T-B004 |
| P5-05 | T-B005 |
| P5-06 | T-B013 |
| P5-07 | T-B022 |
| P5-08 | T-B023 |
| P5-09 | T-B006 |
| P5-10 | T-B007 |
| P5-11 | Tidak dimasukkan. Penelusur menarik butir ini dari laporan final. |
| P5-12 | T-B024 |
| P5-13 | T-B025 |
| P5-14 | T-B026 |
| P5-15 | Tidak dimasukkan. Skema §3.9–§3.10 dan ERD §4 sudah menjelaskan cascade pada tabel penghubung audit dan sesuai migrasi. |
| P6-01 | T-B027 |
| G2-03-01 | T-B028 |
| G2-AUDIT-01 | T-B029 |
| G2-SEC-01 | T-B030 |
| G3-0102-05 | T-B031 |

## Calon yang tidak dimasukkan

- **P1-07.** Daftar mengecualikan NIK dan detail menampilkannya sesuai batas yang tertulis.
- **P2-01 lama.** Anotasi riwayat adalah catatan proses penulisan ulang, sedangkan ID P2-01 pada laporan final membahas izin Superadmin.
- **P2-02 lama.** Teks JSX diperbolehkan oleh aturan sumber teks UI, sedangkan ID P2-02 pada laporan final membahas inisialisasi Superadmin.
- **P4-05.** Penelusur tidak menemukan kembali isi calon beserta buktinya.
- **P5-11.** Penelusur menarik butir ini dari laporan final.
- **P5-15.** Skema §3.9–§3.10 dan ERD §4 sudah menjelaskan cascade pada tabel penghubung audit dan sesuai migrasi.

## Sudah dicek dan cocok (ringkas)

- Registrasi memakai HP ternormalisasi dan persetujuan berversi — `app/Actions/Fortify/CreateNewUser.php:25–44`, `app/Actions/Patients/RegisterPatientAccount.php:23–50`.
- Permintaan OTP mengecek layanan dan menggantikan challenge lama — `app/Actions/Otp/RequestPasswordResetOtp.php:29–48,63–93`.
- Kode reset manual punya batas percobaan dan waktu berlaku — `app/Actions/Auth/VerifyManualResetCode.php:28–61`.
- Daftar pasien petugas mengecualikan NIK dan detail memiliki NIK — `app/Http/Resources/StaffPatientListResource.php:15–25`, `app/Http/Resources/WalkInPatientResource.php:15–21`, `app/Http/Resources/StaffPatientResource.php:15–23`.
- Lima role inti dan paket izin bawaan didefinisikan oleh seeder — `database/seeders/RoleAndPermissionSeeder.php:16–40`.
- Undangan asisten menyimpan hash dan batas penggunaan — `app/Actions/Assistants/CreateAssistantInvite.php:25–39`.
- Onboarding mengaktifkan penugasan setelah pemeriksaan konfigurasi, dan pencabutan juga mencabut delegasi aktif — `app/Actions/Assistants/CompleteAssignmentOnboarding.php:27–53`, `app/Actions/Assistants/RevokeAssignment.php:19–32,38–51`.
- Penerbitan sesi memakai horizon dan pengecualian tanggal — `app/Actions/Schedules/GenerateSessions.php:37–51`.
- Sembilan nilai dan transisi status pendaftaran — `app/Enums/AppointmentStatus.php:9–17,81–89`.
- Nomor antrean unik per sesi dan nomor referensi unik — `database/migrations/2026_11_09_080000_create_appointments_table.php:13,31`.
- Pembatalan mandiri mengikuti batas waktu dan status yang berlaku — `app/Actions/Appointments/CancelAppointment.php:56–68`.
- Antrean petugas dan polling memakai bentuk data bersama — `app/Support/StaffQueueData.php:32–59`.
- Aksi massal memproses pendaftaran per baris dan melaporkan kegagalan — `app/Actions/Appointments/ApplyToSelectedAppointments.php:26–51`.
- Nomor rekam medis mengikuti tahun zona klinik dan diambil dalam transaksi — `app/Actions/Patients/CreatePatient.php:32–40`, `app/Actions/Numbering/ReserveNextNumber.php:12–27`.
- Catatan medis dikunci, diberi versi, dan diaudit saat berubah — `app/Actions/MedicalRecords/SaveMedicalRecord.php:27–48`.
- Persetujuan perubahan medis memeriksa status dan versi catatan — `app/Actions/MedicalRecords/ApproveMedicalChangeRequest.php:27–50`.
- Catatan internal dikecualikan dari respons kunjungan pasien — `app/Http/Resources/PatientVisitResource.php:23–40`.
- Halaman galat Inertia mengirim status, judul dan pesan untuk pengguna — `bootstrap/app.php:49–65`.
- FK sirkular untuk pendaftaran yang sedang dilayani ditambahkan dalam migrasi terpisah dengan `nullOnDelete` — `database/migrations/2026_11_09_080002_add_current_appointment_foreign_key_to_appointment_sessions_table.php:9–13`.
- Penghapusan log induk menghapus baris penghubungnya secara otomatis, sesuai skema dan ERD — `database/migrations/2026_11_18_100000_create_activity_log_branches_table.php:15–21`, `database/migrations/2026_11_19_100000_create_activity_log_practices_table.php:15–23`.
