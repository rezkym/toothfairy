# Temuan C — 10. Testing

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih pola dan catatan test di dokumen testing lama vs repo, serta pertanyaan penempatan pola test lintas domain, untuk diputuskan user |
| Sumber kebenaran | `tests/`, `resources/js/**/*.test.tsx`, `phpunit.xml`, `.github/workflows/tests.yml` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks temuan C](temuan-c.md) |

## 10. Testing

### T-C060 — Negasi `not->toContain` dengan banyak nilai di test kebocoran belum punya aturan dan semantiknya belum diverifikasi
- Dokumen lama & bagian: `project_doc/08-testing.md` §4 MT-T2.2-03 (baris 2446, 2448).
- Bukti kode: `tests/Feature/Auth/LoginTest.php:159,177`, `tests/Feature/Auth/TemporaryPasswordGateTest.php:235,255`, `tests/Feature/Auth/ManualPasswordResetTest.php:219,338,514` dan `tests/Feature/Otp/PasswordResetOtpTest.php:220,547–549,572,757`; `composer.json:34` (Pest `^5.3`). Di `tests/` ada 177 pemanggilan `not->toContain(`, 35 di antaranya dengan lebih dari satu nilai pada satu baris.
- Jenis: lain (temuan tertunda yang belum dikerjakan; semantik belum diverifikasi).
- Uraian: dokumen mencatat bahwa negasi `toContain` dengan banyak nilai "hanya membuktikan tidak semua nilai ada", sehingga satu nilai yang bocor dapat lolos. Tiket tersebut hanya memperbaiki berkas miliknya dan melaporkan pola ini pada test lama tanpa memperbaikinya. Test kebocoran sandi, kode, token dan nomor HP di atas masih memakai pola itu. Empat pemanggilan di `PasswordResetOtpTest.php` juga menaruh kalimat pesan gagal sebagai nilai kedua, padahal `toContain` menerima daftar nilai. Semantik negasi di Pest 5 tidak diperiksa karena `vendor/` tidak dibaca; klaim dokumen ini belum terbukti ke arah mana pun.
- Opsi: (a) Pecah setiap negasi menjadi satu nilai per asersi di tiket terpisah. (b) Biarkan, tetapi tulis aturan bahwa test baru memeriksa tiap nilai terpisah. (c) Verifikasi semantik Pest dengan percobaan kecil di tiket terpisah, lalu pilih (a) atau (b).
- Rekomendasi: (c) lalu (a), karena jumlah pemakaian besar dan dampaknya pada test keamanan; sebaiknya dipastikan dulu apakah benar lemah.
- Dampak bila dibiarkan: test kebocoran data sensitif dapat lolos walau satu nilai bocor.
- Asal & tujuan: P6c-02 → `06-testing.md` (aturan) dan `tests.md` domain pemakai pola ini (sebagian milik B: `domains/01-auth-account/tests.md`).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (c) lalu (a): buktikan dulu negasi banyak nilai dengan percobaan kecil, bila lemah pecah satu nilai per asersi di pekerjaan terpisah; D-471)

### T-C061 — `withoutVite()` dan `component(…, false)` masih dipakai pada halaman yang sudah ada, padahal dokumen menyebutnya sementara
- Dokumen lama & bagian: `project_doc/08-testing.md` §4 (baris 176, 178, 434, 2442, 2461).
- Bukti kode: `tests/Feature/Calendar/AssistantCalendarPageTest.php:64,72`, `tests/Feature/Admin/WhatsappConnectionTest.php:55–56`, `tests/Feature/FollowUps/StaffFollowUpsPropsTest.php:58`, `tests/Feature/MedicalFiles/StaffMedicalFilesPropsTest.php:67` dan `config/inertia.php:64–66` (`ensure_pages_exist` bernilai true). Di `tests/` ada 75 pemakaian `withoutVite()` di 50 berkas dan 32 pemakaian `component('…', false)` di 19 berkas untuk 14 nama halaman.
- Jenis: kode-melanggar-dokumen.
- Uraian: dokumen menyebut kedua pemakaian sebagai stub sementara sebelum halaman dibuat dan menyatakan bagian B wajib menghapusnya. Semua halaman yang disebut kini ada di `resources/js/pages/`, tetapi 32 asersi `component(…, false)` masih ada. Dokumen tidak menyebut bahwa `withoutVite()` boleh tetap dipakai test yang hanya menguji props tanpa aset build. Pemeriksaan keberadaan halaman sudah dijaga `ensure_pages_exist`.
- Opsi: (a) Lepas `false` dari test halaman yang sudah ada di tiket terpisah, dan tulis aturan bahwa `withoutVite()` hanya untuk test props tanpa aset. (b) Biarkan dan hapus anggapan "sementara" dari dokumen karena `ensure_pages_exist` aktif. (c) Biarkan dan catat daftar pengecualian.
- Rekomendasi: (a), karena `false` melemahkan asersi tanpa manfaat dan biayanya kecil.
- Dampak bila dibiarkan: aturan sementara terus dibaca sebagai berlaku dan asersi halaman lebih longgar daripada yang diharapkan.
- Asal & tujuan: P6b-01 + P6c-01 → `06-testing.md` (pola). Contoh `WhatsappConnectionTest` → `domains/11-admin-settings/tests.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): lepas component(..., false) dari test halaman di pekerjaan terpisah dan tulis kapan withoutVite() boleh; D-471)

### T-C062 — Timeout Browser pada run paralel dicatat sebagai beban dan dibuktikan hijau lewat run ulang
- Dokumen lama & bagian: `project_doc/08-testing.md` §4 (baris 735, 1421, 1680, 1771).
- Bukti kode: `.github/workflows/tests.yml:236–258` (Browser dibagi tiga shard; tidak ada pengulangan otomatis) dan catatan D-284 di `project_doc/08-testing.md` (baris 735, penyebab nyata: jendela typeahead Radix satu detik).
- Jenis: dokumen-tidak-lengkap.
- Uraian: beberapa catatan tiket menyimpulkan timeout 5000 ms pada run paralel sebagai "beban mesin" setelah file lulus saat dijalankan sendiri, lalu memakai run ulang sebagai bukti hijau. Baris 735 sendiri mencatat satu kasus yang terbukti punya penyebab tersendiri (D-284). Dokumen testing tidak punya aturan untuk timeout seperti ini; aturan akar masalah proyek berlaku untuk test gagal di CI.
- Opsi: (a) Tulis aturan: timeout Browser pada run paralel dicatat dan akarnya dicari (hit-test, animasi, penantian `*_SETTLED`, beban); run ulang tidak dihitung sebagai bukti hijau. (b) Biarkan tanpa aturan.
- Rekomendasi: (a), agar test tidak stabil tidak tersembunyi dan CI tetap jujur tanpa melonggarkan test.
- Dampak bila dibiarkan: test tidak stabil tersembunyi, dan saat CI gagal AI cenderung menjalankan ulang tanpa mencari akar.
- Asal & tujuan: P6b-05 → `06-testing.md` (bagian CI dan strategi).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): timeout Browser dicari akarnya, run ulang bukan bukti hijau; D-471)

### T-C063 — Aturan TDD tidak mengatur test karakterisasi untuk refactor tanpa perubahan perilaku
- Dokumen lama & bagian: `project_doc/08-testing.md` §0 (baris 24–34) dan §4 (baris 871, 872, 890).
- Bukti kode: `resources/js/hooks/use-initials.test.tsx:6`, `resources/js/components/ui/card.test.tsx` dan `tests/Feature/Auth/ManualPasswordResetIssuedTimeTest.php`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: §0 menyatakan test yang lulus sebelum kode fiturnya ditulis tidak menguji apa-apa dan "tidak ada pengecualian TDD" (D-37). Praktik nyata memakai test karakterisasi yang hijau sebelum dan sesudah refactor, dengan keterangan "hijau sebelum dan sesudah, bukan bukti merah→hijau" di catatan tiket. Salah satunya berlabel di test itu sendiri (`use-initials.test.tsx:6`). Aturan §0 tidak menyebut pengecualian ini.
- Opsi: (a) Tambahkan pengecualian resmi: refactor tanpa perubahan perilaku boleh memakai test karakterisasi yang hijau sejak awal, dengan komentar yang menyatakannya. (b) Larang test karakterisasi.
- Rekomendasi: (a), karena praktik sudah dipakai dan membantu menjaga perilaku saat refactor.
- Dampak bila dibiarkan: test karakterisasi dapat dianggap melanggar TDD dan ditulis ulang atau dihapus.
- Asal & tujuan: P6a-04 → `06-testing.md` (bagian alur TDD).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): pengecualian resmi test karakterisasi untuk refactor, dengan komentar di test; D-471)

### T-C064 — Banyak catatan bukti di dokumen testing merujuk berkas log yang tidak ikut git
- Dokumen lama & bagian: `project_doc/08-testing.md` (359 baris di seluruh berkas menyebut `storage/logs`, 350 di antaranya setelah baris 573; contoh baris 878, 3349).
- Bukti kode: `storage/logs/.gitignore:1` (`*` dengan pengecualian `.gitignore` saja); `git ls-files storage/logs` hanya memuat berkas itu.
- Jenis: dokumen-usang.
- Uraian: bukti merah, hijau dan tangkapan layar ditulis sebagai berkas di `storage/logs/…`. Berkas itu lokal dan diabaikan git, sehingga pembaca lain tidak dapat memeriksanya.
- Opsi: (a) Dokumen baru tidak membawa rujukan log; bukti cukup nama test dan perintahnya. (b) Pindahkan bukti penting ke artifact CI. (c) Biarkan.
- Rekomendasi: (a), agar dokumen dapat diperiksa ulang tanpa log lokal.
- Dampak bila dibiarkan: rujukan mati dan pembaca mengira bukti masih ada.
- Asal & tujuan: P6a-05 → `06-testing.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): dokumen baru tanpa rujukan log lokal; D-471)

### T-C065 — Opsi hapus dan terbit ulang sesi kosong ditunda sebagai "temuan terbuka", tetapi tidak ada entri terbukanya
- Dokumen lama & bagian: `project_doc/08-testing.md` §4 (baris 2690, 2696) dan `project_doc/10-decision-log.md` §1 D-98 (baris 126).
- Bukti kode: `app/Actions/Schedules/GenerateSessions.php` (hanya menambah sesi; tidak ada jalur hapus sesi); tabel OQ di decision log memuat 60 entri dan tidak ada yang membahas opsi ini.
- Jenis: dokumen-tidak-lengkap.
- Uraian: D-98 menyatakan generator hanya menambah dan opsi hapus atau terbit ulang sesi kosong ditunda sebagai temuan terbuka untuk user. Tidak ada OQ atau usulan yang memuatnya, sehingga tidak akan muncul di daftar hal terbuka.
- Opsi: (a) Tambahkan sebagai hal terbuka di daftar milik A dengan rujukan D-98. (b) Tutup sebagai "tidak diinginkan" bila user sudah memutuskan. (c) Biarkan.
- Rekomendasi: (a), karena belum ada keputusan user dan opsi harus tampil sebagai hal terbuka.
- Dampak bila dibiarkan: opsi terlupakan, dan fitur hapus sesi dapat ditambahkan tanpa keputusan.
- Asal & tujuan: P6c-04 → `09-open-items.md` (milik A) dan `domains/03-schedule-sessions/spec.md` §8 (milik B).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): opsi hapus atau terbit ulang sesi kosong masuk 09-open-items dengan rujukan D-98; D-471)

### T-C066 — Batas jumlah id aksi massal ditulis 1..20, kode memakai 50
- Dokumen lama & bagian: `project_doc/08-testing.md` §4 MT-T13.8-01..03 (baris 3231); `project_doc/10-decision-log.md` §1 D-286 (baris 318).
- Bukti kode: `app/Http/Requests/Staff/SelectedAppointmentsRequest.php:15`, `app/Support/ListPagination.php:17,23` dan `tests/Feature/Appointments/SelectedAppointmentsAccessTest.php:58,75,78`.
- Jenis: dokumen-usang.
- Uraian: catatan tiket menulis validasi `ids` sebagai 1..20. Kode memakai `max:` sebesar `ListPagination::MAX_PER_PAGE`, yaitu pilihan halaman terbesar (50), dan test menamai kasusnya D-286. Catatan tiket tidak menyebut D-286.
- Opsi: (a) Tulis aturan terkini: satu sampai `MAX_PER_PAGE` (saat ini 50); angka 20 tidak dibawa. (b) Beri tanda "diganti D-286" pada catatan lama. (c) Hapus catatan.
- Rekomendasi: (a), karena aturan yang berlaku harus tertulis sebagai aturan.
- Dampak bila dibiarkan: test baru dapat menolak 21 sampai 50 id, atau batas diturunkan tanpa alasan.
- Asal & tujuan: P6d-01 → milik B: `domains/04-booking/tests.md` ("Setujui yang dipilih") dan `domains/05-queue/tests.md` ("Tandai tidak hadir"). Pola batas validasi umum: `06-testing.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): aturan 1..MAX_PER_PAGE (saat ini 50), angka 20 tidak dibawa; D-471)

### T-C067 — Aturan seeder uji "production dan staging nol query" sudah diganti D-394, tetapi catatan tiket masih memuatnya
- Dokumen lama & bagian: `project_doc/08-testing.md` §2.3a (baris 120–124, keputusan D-394) dan §4 MT-T8.6-09, MT-T8.6-10 (baris 3137, 3159).
- Bukti kode: `database/seeders/NearNowScheduleSeeder.php:41–44` dan `tests/Feature/Database/NearNowScheduleSeederTest.php:436–438`.
- Jenis: dokumen-bertentangan.
- Uraian: §2.3a menyatakan seeder jadwal uji berjalan di local, testing dan staging, dan hanya production yang tanpa data. Catatan MT-T8.6-09 dan MT-T8.6-10 masih menulis "production/staging nol query dan satu peringatan". Kode dan test mengikuti D-394: staging membuat jadwal dan sesi, production menolak dengan satu peringatan. Berkaitan dengan T-B003 (temuan B): T-B003 menyangkut seeder demo di dokumen keamanan; temuan ini menyangkut seeder jadwal uji di dokumen testing.
- Opsi: (a) Tulis aturan terkini: local, testing dan staging menjalankan seeder; production tanpa query dan satu peringatan. (b) Beri tanda "diganti D-394" di catatan lama. (c) Abaikan catatan lama.
- Rekomendasi: (a), karena kode dan test sudah sesuai.
- Dampak bila dibiarkan: test baru dapat menganggap staging harus tanpa efek, lalu gagal atau mengubah penjaga lingkungan.
- Asal & tujuan: P6d-02 → penempatan seeder lihat T-C072; aturan umum seeder uji di `06-testing.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): local, testing, staging menjalankan seeder jadwal uji; production tanpa query dan satu peringatan; D-471)

### T-C068 — Nama dan lokasi test pembatasan menu pasien-akun di catatan tiket tidak cocok dengan kode
- Dokumen lama & bagian: `project_doc/08-testing.md` §4 MT-T4.10-02 (baris 1836–1851, terutama baris 1848).
- Bukti kode: `tests/Feature/Ui/PatientMenuPermissionsTest.php:9,14` dan `tests/Browser/PatientSidebarTest.php:6,13`.
- Jenis: dokumen-usang.
- Uraian: catatan menyebut `tests/Browser/PatientSidebarTest.php` dengan test "DL-57 (a), D-133: asisten dan dokter tidak melihat item pasien-akun (Keluarga, Daftar)". Nama itu kini ada di `tests/Feature/Ui/PatientMenuPermissionsTest.php`, sedangkan berkas Browser berisi test dengan nama berbeda ("menu Keluarga di sidebar membuka halaman anggota keluarga").
- Opsi: (a) Tulis pemetaan ke berkas yang sekarang di dokumen tests domain. (b) Biarkan dan andalkan riwayat git.
- Rekomendasi: (a), agar pemetaan keputusan ke test menunjuk berkas yang ada.
- Dampak bila dibiarkan: pembaca mencari atau mengubah test di berkas yang salah.
- Asal & tujuan: P6b-04 → milik B: `domains/02-access-organization/tests.md` (menu dan izin); domain 01 atau 02 perlu konfirmasi A.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): pemetaan ke berkas test sekarang; D-471)

### T-C069 — Domain pemilik toleransi keterlambatan dokter belum jelas
- Dokumen lama & bagian: `project_doc/08-testing.md` §4 (baris 2417, 2498, TC-14). Pembagian domain mengikuti kontrak struktur §5 (folder kerja A, di luar repo).
- Bukti kode: `app/Actions/Schedules/UpdateDoctorLateTolerance.php`, `app/Http/Controllers/Staff/PracticeScheduleController.php`, `app/Http/Requests/Staff/CompleteAssignmentOnboardingRequest.php`, `tests/Feature/Schedules/DoctorLateToleranceTest.php` dan `tests/Feature/Schedules/ScheduleLateTolerancePropsTest.php`.
- Jenis: lain (penempatan lintas domain).
- Uraian: TC-14 menguji pengaturan toleransi keterlambatan per dokter. Kodenya ada di folder jadwal dan dipakai halaman jadwal serta onboarding asisten. Kontrak domain menyebut "dokter dan cabang praktik" di domain 02 dan "jadwal praktik" di domain 03, tanpa menyebut toleransi keterlambatan di keduanya.
- Opsi: (a) Domain 03 (dekat jadwal dan halaman). (b) Domain 02 (pengaturan per dokter). (c) Tanyakan ke A dan user.
- Rekomendasi: (a), tetapi penempatan lintas domain adalah keputusan A.
- Dampak bila dibiarkan: test dan aturan toleransi tercecer di dua domain.
- Asal & tujuan: P6c-05 → milik B: `domains/03-schedule-sessions/` atau `domains/02-access-organization/` (menunggu A).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): domain 03 jadwal sesi; D-471)

### T-C070 — Penamaan berkas test Browser `*FlowTest` disebut pola, tetapi repo memakai dua pola
- Dokumen lama & bagian: `project_doc/08-testing.md` §3 (baris 201) dan §4 MT-T3.5-03 (baris 3010).
- Bukti kode: `tests/Browser/` memuat 92 berkas `*Test.php`, 39 di antaranya `*FlowTest.php` (contoh lain: `tests/Browser/StaffQueueShowTest.php`).
- Jenis: dokumen-tidak-lengkap.
- Uraian: dokumen menyebut aturan umum `<NamaFitur>Test.php` dan, di satu catatan tiket, "nama ikut pola `*FlowTest`". Repo memakai kedua pola tanpa aturan yang memilih antara keduanya.
- Opsi: (a) Aturan: `*FlowTest` untuk alur ujung ke ujung dan `*Test` untuk tata letak atau keadaan. (b) Biarkan tanpa aturan. (c) Ubah nama berkas; tidak disarankan.
- Rekomendasi: (a) bila user setuju; tidak ada berkas yang diubah.
- Dampak bila dibiarkan: kecil; nama berkas baru ditebak.
- Asal & tujuan: P6d-04 → `06-testing.md` (konvensi penamaan).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): *FlowTest untuk alur ujung ke ujung, *Test untuk tampilan atau keadaan, tanpa ganti nama; D-471)

### T-C071 — Penempatan pola test "notifikasi setelah commit": domain 03, 09, atau pola umum
- Dokumen lama & bagian: `project_doc/08-testing.md` §4 D-103 dan MT-T3.4-01 (baris 2839–2874).
- Bukti kode: `tests/Feature/Schedules/SessionChangedTest.php:35,44,182–190` dan 14 Action yang memakai `DB::afterCommit` pada pengiriman notifikasi: `app/Actions/Schedules/SaveSession.php`, lima di `app/Actions/Appointments/`, tiga di `app/Actions/Assistants/`, empat di `app/Actions/MedicalRecords/` dan `app/Actions/Auth/IssueManualPasswordReset.php`.
- Jenis: lain (penempatan lintas domain).
- Uraian: pola test (transaksi aplikasi di dalam transaksi pembungkus, notifikasi baru ada setelah commit luar) dicatat pada test sesi berubah (domain 03, milik B), tetapi pola yang diuji milik notifikasi (domain 09). Penelusur menilai pemicu dan payload ada di sesi. Pemakaian `afterCommit` ternyata tersebar di lima area (jadwal, pendaftaran, asisten, rekam medis, akun).
- Opsi: (a) `domains/03-schedule-sessions/tests.md` dengan tautan dari domain 09. (b) `domains/09-notifications/tests.md` dengan tautan dari domain 03. (c) `06-testing.md` sebagai pola umum.
- Rekomendasi: (a) menurut penelusur karena pemicu dan payload ada di sesi; catatan penulis: sebaran 14 Action membuat (b) atau (c) layak dipertimbangkan. Keputusan penempatan ada pada A dan user.
- Dampak bila dibiarkan: pola tercatat di dua tempat, atau tidak tercatat di domain yang mengerjakan notifikasi.
- Asal & tujuan: P6d-06 (Q1) → `domains/03-schedule-sessions/tests.md` (milik B) dan `domains/09-notifications/tests.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): domain 03 dengan tautan dari domain 09; D-471)

### T-C072 — Penempatan aturan seeder uji jadwal dan sesi: domain 03, 04, atau 11
- Dokumen lama & bagian: `project_doc/08-testing.md` §2.3a (baris 120–165) dan §4 MT-T8.6-09, MT-T8.6-10 (baris 3134–3161).
- Bukti kode: `database/seeders/NearNowScheduleSeeder.php:24,41`, `database/seeders/DatabaseSeeder.php:12–25` (seeder ini tidak dipanggil dari `DatabaseSeeder`) dan `tests/Feature/Database/NearNowScheduleSeederTest.php`, `tests/Feature/Database/NearNowScheduleSeederAppointmentDataTest.php`.
- Jenis: lain (penempatan lintas domain).
- Uraian: seeder membuat jadwal dan sesi (domain 03), pendaftaran dan kunjungan uji (domain 04 dan 07), dan merupakan alat uji, bukan fitur. Aturan umum seeder uji (aman diulang, tidak dipanggil `DatabaseSeeder`) cocok di `06-testing.md`.
- Opsi: (a) `domains/03-schedule-sessions/tests.md` dengan tautan ke domain 04. (b) `domains/04-booking/tests.md`. (c) `domains/11-admin-settings/tests.md` sebagai alat uji.
- Rekomendasi: (a) menurut penelusur, karena inti seeder adalah jadwal dan sesi; keputusan penempatan ada pada A dan user.
- Dampak bila dibiarkan: aturan seeder tersebar atau ganda, dan aturan staging (T-C067) tidak jelas tempatnya.
- Asal & tujuan: P6d-07 (Q2) → `domains/03-schedule-sessions/tests.md` (milik B); aturan umum di `06-testing.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): domain 03 dengan tautan ke domain 04; D-471)

### T-C073 — Penempatan test job kirim OTP lupa password: domain 01 atau 12
- Dokumen lama & bagian: `project_doc/08-testing.md` §4 D-278 (3) (baris 3248, 3267).
- Bukti kode: `tests/Feature/Otp/SendPasswordResetOtpJobTest.php:82,97–98`.
- Jenis: lain (penempatan lintas domain).
- Uraian: job kirim OTP dipicu alur akun (domain 01) dan dikirim lewat service WhatsApp (domain 12). Kontrak struktur memberi domain 12 "`WhatsappServiceClient` dan job kirim di sisi Laravel". Test memeriksa bahwa nama klinik pada pesan mengikuti `config('app.name')`.
- Opsi: (a) `domains/12-whatsapp-service/tests.md`, sesuai kontrak. (b) `domains/01-auth-account/tests.md`.
- Rekomendasi: (a), sesuai kontrak struktur.
- Dampak bila dibiarkan: kecil; hanya soal letak pencatatan test OTP.
- Asal & tujuan: P6d-08 (Q3) → `domains/12-whatsapp-service/tests.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): domain 12 layanan WhatsApp; D-471)
