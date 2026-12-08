# Temuan C — 3. Engineering

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen untuk gaya kode, konfigurasi, CI, dan test, untuk diputuskan user |
| Sumber kebenaran | `app/`, `config/`, `.github/workflows/`, `.env.example`, `package.json`, `tests/` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks temuan C](temuan-c.md) |

## 3. Engineering

### T-C020 — Inventaris paket langsung belum mencakup komponen kit dan pin platform
- Dokumen lama & bagian: `AGENTS.md` §4 (baris 58) dan `project_doc/02-trd.md` §2.1–§2.4 (baris 24–154).
- Bukti kode: `composer.json:27–36`, `package.json:14–73`, `vite.config.ts:1–21` dan `resources/css/app.css:3`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: TRD mencatat sebagian nama paket dan menyebut Radix UI serta React Compiler secara kelompok. Manifest juga mendeklarasikan paket tanpa entri sendiri, antara lain `laravel/sail`, `laravel/pao`, `mockery/mockery`, `pestphp/pest-plugin-laravel`, `@inertiajs/vite`, beberapa paket Radix UI dan perangkat build. Dua paket biner Rollup dipin ke 4.9.5 di `optionalDependencies` tanpa alasan tertulis di TRD. Deklarasi manifest belum membuktikan bahwa sebuah paket bisa dicopot.
- Opsi: (a) Konfirmasi daftar paket langsung dan alasan tiap pin platform, lalu catat yang diperlukan. Ajukan penghapusan paket yang terbukti tidak dipakai melalui tiket terpisah. (b) Biarkan daftar ringkas dan jadikan manifest sebagai indeks paket kit yang sudah ada. (c) Ajukan pencopotan pin Rollup setelah kebutuhan lintas platform terbukti.
- Rekomendasi: (a), agar dependensi yang boleh dipertahankan dan pin yang perlu dievaluasi dapat dibedakan dengan bukti.
- Dampak bila dibiarkan: tim sulit membedakan dependensi sah dari sisa scaffold dan dapat menghapus pin yang dibutuhkan atau mempertahankan pin tanpa alasan.
- Asal & tujuan: P3-03 + P3-04 → `07-environments.md` dan milik B: `02-architecture.md` (ringkasan stack).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): periksa dan catat setiap paket beserta alasan kunci versi Rollup 4.9.5; usulan pencopotan paket tak terpakai di pekerjaan terpisah; D-470)

### T-C021 — Tabel CI kurang tepat soal waktu, urutan job dan cache
- Dokumen lama & bagian: `project_doc/02-trd.md` §4, CI GitHub Actions (baris 253–264).
- Bukti kode: `.github/workflows/tests.yml:29–32,55–57,115–118,172–173,252–255,315–316,406–411`.
- Jenis: dokumen-usang.
- Uraian: tabel menyebut empat job berjalan bersamaan dengan timeout 45 menit di tiap job dan cache untuk kedua lockfile npm. `cek`, `php` dan `browser` memiliki timeout 45 menit. `ci` menunggu tiga job itu dan punya timeout 5 menit. Hanya `cek` memasukkan lockfile WhatsApp ke kunci cache.
- Opsi: (a) Catat timeout, ketergantungan dan cache per job sesuai workflow. (b) Ajukan perubahan workflow jika ada kebutuhan runtime atau cache tambahan yang diukur.
- Rekomendasi: (a), karena workflow menyediakan konfigurasi yang langsung dapat dirujuk.
- Dampak bila dibiarkan: saat menyelidiki CI yang lambat, tim dapat mencari cache di job yang keliru atau mengira job penutup masih berjalan paralel.
- Asal & tujuan: P3-12 → `07-environments.md` dan `06-testing.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): catat timeout, urutan menunggu, dan cache per job sesuai workflow; D-470)

### T-C022 — Lokasi fixture, harness dan data golden frontend belum diatur
- Dokumen lama & bagian: `project_doc/08-testing.md` §2, §3 dan §3a butir 3 (baris 44–54, 182–202, 236–242) dan `project_doc/06-code-style.md` §C1 (baris 382–389).
- Bukti kode: `resources/js/components/odontogram/odontogram-geometry-golden.test.tsx:154`, `resources/js/components/odontogram/odontogram-fixture.ts`, `resources/js/components/appointments/approval-fixture.ts`, `resources/js/components/assistant-calendar/panels/walk-in-panel.test.tsx:11–19` dan `tsconfig.json:115–118`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: data golden geometri, fixture dan harness khusus test berada di folder sumber `resources/js`. Dokumen menjelaskan test di sebelah komponen dan data golden yang dipakai, tetapi tidak menetapkan lokasi berkas pendukung tersebut. TypeScript mencakup berkas TS/TSX di folder ini. Pencarian impor sampel tidak menemukan pemakai produksi.
- Opsi: (a) Hapus berkas pendukung yang terbukti tidak diperlukan. (b) Pindahkan berkas yang masih dipakai ke folder fixture test yang disepakati dan perbarui rujukan. (c) Biarkan di lokasi saat ini dan catat letaknya.
- Rekomendasi: (b), agar batas berkas pendukung test jelas dan data golden yang masih dipakai tetap dipertahankan.
- Dampak bila dibiarkan: berkas khusus test lebih mudah diimpor tidak sengaja oleh sumber produksi dan lokasi fixture baru menjadi tidak konsisten.
- Asal & tujuan: P3-08 + P4a-06 → `06-testing.md` dan `domains/07-odontogram/tests.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (b): berkas pendukung test yang masih dipakai dipindah ke folder fixture khusus test, tetap di git; pemindahan di pekerjaan terpisah; D-470)

### T-C023 — Pencatat kejadian pendaftaran memiliki dua metode publik
- Dokumen lama & bagian: `project_doc/06-code-style.md` §B4 (baris 220–225).
- Bukti kode: `app/Actions/Appointments/RecordAppointmentEvent.php:11–45`, `app/Actions/Fortify/CreateNewUser.php:12,25`, `app/Actions/Patients/AssignsPatientAccount.php:19` dan `app/Actions/Admin/CleanAuditLogs.php:13`.
- Jenis: kode-melanggar-dokumen.
- Uraian: `RecordAppointmentEvent` di folder Action menyediakan `statusChanged()` dan `reordered()`, tanpa `handle()`. `CreateNewUser` menyediakan `create()` untuk kontrak Fortify. Kelas abstrak dan turunan paket memakai bentuk lain yang jangan disamakan dengan kelas aksi bisnis konkret.
- Opsi: (a) Tempatkan pencatat sebagai pembantu yang berfokus merekam dua bentuk kejadian dan uraikan kontrak adapter framework pada dokumen. (b) Pecah pencatatan menjadi Action per operasi dengan satu `handle()` masing-masing, setelah peran keduanya dikonfirmasi. (c) Biarkan bentuk sekarang.
- Rekomendasi: (a), karena pencatat dipakai ulang oleh beberapa aksi dan aturan satu `handle()` tetap jelas bagi aksi bisnis.
- Dampak bila dibiarkan: pengembang dapat menyalin pencatat sebagai pola Action umum atau mengganti nama metode yang diwajibkan framework.
- Asal & tujuan: P3-18 → `05-code-style.md` dan milik B: `domains/04-booking/backend.md` (pencatat kejadian).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): pencatat riwayat pendaftaran adalah pembantu, bukan pola Action; kontrak adapter framework diuraikan; D-470)

### T-C024 — FormRequest pengaturan akun memakai otorisasi berbasis pemilik sesi
- Dokumen lama & bagian: `project_doc/06-code-style.md` §B5 (baris 232–256).
- Bukti kode: `app/Http/Requests/Settings/ProfileUpdateRequest.php:9–24`, `app/Http/Requests/Settings/PasswordUpdateRequest.php:9–27`, `routes/settings.php:9–13,26–27`, `app/Http/Controllers/Settings/ProfileController.php:24–26` dan `app/Http/Controllers/Settings/SecurityController.php:28–34`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: kedua request tulis memiliki aturan validasi dan tidak mendefinisikan `authorize()`. Rute memakai `auth` dan controller selalu mengubah pengguna sesi, tanpa mengambil ID pengguna target dari request. §B5 menjelaskan Policy untuk `authorize()` tetapi belum menjelaskan pola tulis diri sendiri. Request daftar Admin yang disebut penelusur mewarisi kontrak validasi melalui `PagedSearchListRequest` (`app/Http/Requests/Admin/PagedSearchListRequest.php:12–23`).
- Opsi: (a) Nyatakan tanggung jawab rute dan controller untuk operasi diri sendiri serta kapan Policy diperlukan. (b) Ajukan Policy eksplisit bagi operasi diri sendiri dan tambahkan test yang sesuai.
- Rekomendasi: (a), agar batas otorisasi terlihat dari cara resource target ditentukan.
- Dampak bila dibiarkan: alur akun sendiri dapat ditiru pada request dengan target pengguna lain tanpa pemeriksaan lingkup yang diperlukan.
- Asal & tujuan: P3-19 (sebagian) → `05-code-style.md` dan milik B: `domains/01-auth-account/backend.md`.
- Status: Terjawab (6 Des 2026, jawaban user: digabung ke T-B008; pengecualian sempit "operasi pada akun sendiri" ditulis di 05-code-style (rekomendasi C); D-428)

### T-C025 — Format commit proyek lebih ketat dan belum mengatur perubahan tidak kompatibel
- Dokumen lama & bagian: `project_doc/06-code-style.md` §F4 (baris 551–553) dan `AGENTS.md` §4, D-22 (baris 62).
- Bukti kode: subjek commit acuan `52c8d6b` memakai `chore(git): …`. Aturan tertulis menentukan format di §F4.
- Jenis: lain (selisih konvensi eksternal, Q-C4).
- Uraian: proyek mewajibkan modul, membatasi tipe ke enam pilihan dan meminta ringkasan bahasa Indonesia berbentuk perintah serta satu perubahan logis per commit. Conventional Commits 1.0 membolehkan scope opsional dan tipe tambahan serta menetapkan tanda `!` atau footer `BREAKING CHANGE` untuk perubahan tidak kompatibel. §F4 belum membahas kedua penanda itu. Larangan atribusi D-22 adalah aturan proyek. [Conventional Commits 1.0 — spesifikasi](https://www.conventionalcommits.org/en/v1.0.0/#specification).
- Opsi: (a) Pertahankan aturan proyek dan minta keputusan tersendiri tentang penanda perubahan tidak kompatibel. (b) Longgarkan modul menjadi opsional dan perluas tipe bila dibutuhkan otomasi. (c) Pertahankan format saat ini dan catat batas penerapan standar eksternal.
- Rekomendasi: (a), karena menyelesaikan celah informasi bagi pembaca riwayat tanpa melepas pola commit yang sudah disepakati.
- Dampak bila dibiarkan: perubahan tidak kompatibel dapat sulit dikenali dari riwayat atau oleh alat yang membaca Conventional Commits.
- Asal & tujuan: U-C2 + Q-C4 → `05-code-style.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): format commit proyek dipertahankan; penanda perubahan tidak kompatibel diputuskan tersendiri; D-470)

### T-C026 — Nama branch proyek menambah tipe, ID tiket dan aturan tanda hubung
- Dokumen lama & bagian: `project_doc/06-code-style.md` §F5 (baris 555–562).
- Bukti kode: contoh branch historis `docs/t8.6-seeder-sesi-uji` tercatat di §F5 baris 560. `git check-ref-format --branch` menerima bentuk dengan satu titik maupun bentuk dengan tanda hubung.
- Jenis: lain (selisih konvensi eksternal, Q-C4).
- Uraian: GitHub menyarankan nama branch pendek dan deskriptif. Git menerima titik tunggal di ID, sedangkan proyek menetapkan `<tipe>/<id-tiket>-<ringkasan-kebab-case>`, huruf kecil dan mengganti titik dengan tanda hubung. Nama branch lama yang memakai titik sudah dicatat di §F5. [GitHub flow](https://docs.github.com/en/get-started/using-github/github-flow) · [Git — aturan nama ref](https://git-scm.com/docs/git-check-ref-format).
- Opsi: (a) Pertahankan aturan tambahan proyek untuk branch baru. (b) Izinkan titik dalam ID tiket untuk branch baru. (c) Gunakan nama deskriptif tanpa tipe dan ID wajib.
- Rekomendasi: (a), karena pola yang berlaku memudahkan melacak tiket di riwayat dan tetap sah menurut Git.
- Dampak bila dibiarkan tanpa penjelasan: bentuk yang sah menurut Git dapat disangka otomatis sesuai aturan proyek.
- Asal & tujuan: U-C2 + Q-C4 → `05-code-style.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): aturan nama branch proyek dipertahankan; D-470)

### T-C027 — Dua variabel di contoh env belum tercatat di inventaris
- Dokumen lama & bagian: `project_doc/02-trd.md` §5 (baris 322–360).
- Bukti kode: `.env.example:23,44` dan `.env.staging.example:26,50`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: kedua contoh menyertakan `BCRYPT_ROUNDS` dan `BROADCAST_CONNECTION`. Nama ini belum tercantum di tabel konfigurasi. Repo tidak memiliki `config/hashing.php` atau `config/broadcasting.php` yang diterbitkan. Efek runtime dan status wajibnya belum diverifikasi.
- Opsi: (a) Periksa pemakaian nyata, lalu catat lingkungan dan status wajib tanpa menyalin nilai. (b) Hapus dari contoh melalui tiket terpisah jika sudah terbukti tidak diperlukan. (c) Biarkan contoh sebagai satu-satunya daftar dua variabel itu.
- Rekomendasi: (a), sesuai format inventaris lingkungan yang disetujui pada U-C4.
- Dampak bila dibiarkan: pembaca tidak tahu apakah kedua variabel harus diisi dalam lingkungan baru.
- Asal & tujuan: P3-14 → `07-environments.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): periksa pemakaian BCRYPT_ROUNDS dan BROADCAST_CONNECTION, catat lingkungan dan status wajib tanpa nilai; D-470)

### T-C028 — Chisel masih tercantum setelah skrip pemasangan kit dihapus
- Dokumen lama & bagian: `project_doc/02-trd.md` §2.4 dan §3 (baris 132, 176–183), `project_doc/06-code-style.md` §F3 (baris 535–538).
- Bukti kode: `composer.json:15`. Pohon berkas pada commit acuan tidak memuat `chisel.php` atau `chisel-paths.php`.
- Jenis: lain (dependensi kit tercatat tanpa pemakai).
- Uraian: TRD sudah menandai Chisel sebagai dependensi dari scaffold yang tidak terpakai setelah skrip fitur auth hilang. Manifest masih memasangnya.
- Opsi: (a) Copot dependensi dan selaraskan lockfile dalam tiket terpisah setelah pemeriksaan pemakaian. (b) Pindahkan rujukan Chisel ke panduan scaffold bila materi itu masih diperlukan. (c) Biarkan dependensi tercantum.
- Rekomendasi: (a), karena fungsi pemasangan yang dijelaskan TRD sudah selesai dan skripnya telah dihapus.
- Dampak bila dibiarkan: paket ikut dipasang dan dipelihara meski alur kerja yang didokumentasikan tidak memakainya.
- Asal & tujuan: P3-02 → `07-environments.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): Chisel dicopot dan lockfile diselaraskan di pekerjaan terpisah; D-470)

### T-C029 — Command contoh inspire masih terdaftar
- Dokumen lama & bagian: `project_doc/06-code-style.md` §A2 dan §F3 (baris 26–35, 535–538) dan `project_doc/02-trd.md` §4 (baris 188–208).
- Bukti kode: `routes/console.php:10–12`.
- Jenis: lain (command scaffold tanpa pemakai repo yang ditemukan).
- Uraian: command contoh `inspire` masih didaftarkan. Pencarian pada skrip, test, scheduler dan panduan proyek tidak menemukan pemakai. Pemanggilan manual di luar repo belum diketahui.
- Opsi: (a) Hapus jika pemilik mengonfirmasi tidak digunakan. (b) Pindahkan ke contoh pengembangan bila ada kebutuhan tutorial. (c) Biarkan tersedia.
- Rekomendasi: (a), untuk merapikan daftar command yang dibutuhkan proyek.
- Dampak bila dibiarkan: command contoh dapat disangka bagian dari operasi aplikasi.
- Asal & tujuan: P3-15 → `07-environments.md` dan `05-code-style.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): command inspire dihapus di pekerjaan terpisah, user mengonfirmasi tidak memakainya; D-470)

### T-C030 — Komentar PHPStan di CI menyebut migrasi di luar lingkup analisis
- Dokumen lama & bagian: `project_doc/02-trd.md` §4, CI GitHub Actions (baris 263–266) dan `project_doc/06-code-style.md` §A5 (baris 94–99).
- Bukti kode: `.github/workflows/tests.yml:26–27`, `phpstan.neon:5–11` dan `database/migrations/2026_11_12_013014_create_odontogram_entries_table.php:9–12`.
- Jenis: lain (komentar kode bertentangan dengan konfigurasi).
- Uraian: komentar workflow menyebut konfigurasi PHPStan tanpa path migrasi. `phpstan.neon` memasukkan seluruh `database/`, yang berisi folder migrasi.
- Opsi: (a) Betulkan komentar sesuai lingkup saat ini. (b) Ajukan perubahan lingkup analisis bila migrasi memang perlu dikecualikan.
- Rekomendasi: (a), agar komentar dapat dipakai untuk memahami pemeriksaan yang dijalankan.
- Dampak bila dibiarkan: penulis migrasi dapat mengira PHPStan mengabaikan berkasnya.
- Asal & tujuan: P3-01 → `07-environments.md` dan `05-code-style.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): komentar PHPStan di workflow dibetulkan di pekerjaan terpisah; D-470)

### T-C031 — Aturan ekspor Git masih merujuk workflow lama
- Dokumen lama & bagian: `project_doc/02-trd.md` §4, CI GitHub Actions (baris 250–264), dan `project_doc/06-code-style.md` §F3 (baris 535–538).
- Bukti kode: `.gitattributes:11` dan `.github/workflows/tests.yml:24–32`. `.github/workflows/browser-tests.yml` absen dari pohon berkas acuan.
- Jenis: lain (konfigurasi ekspor merujuk path usang).
- Uraian: `export-ignore` terpasang pada nama workflow lama. CI aktif dan shard Browser berada di `tests.yml`.
- Opsi: (a) Hapus entri usang. (b) Arahkan entri ke `tests.yml` jika arsip ekspor memang harus mengecualikan workflow aktif. (c) Biarkan entri sebagai cadangan.
- Rekomendasi: (a), karena path tidak berlaku dan penggantian target akan mengubah isi arsip.
- Dampak bila dibiarkan: pembaca dapat mengira workflow aktif sudah dikecualikan saat mengekspor arsip Git.
- Asal & tujuan: P3-05 → `07-environments.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): entri .gitattributes usang dihapus di pekerjaan terpisah; D-470)

### T-C032 — Metadata scaffold masih tersisa di manifest dan lockfile
- Dokumen lama & bagian: `project_doc/README.md` §Urutan baca (baris 3–11) dan `project_doc/02-trd.md` §3 dan §4 (baris 160–175, 188–208).
- Bukti kode: `composer.json:3–5,94–97`, `package-lock.json:1–6` dan `package.json:1–14`.
- Jenis: lain (identitas dan skrip scaffold tersisa).
- Uraian: Composer menyimpan nama dan deskripsi starter kit serta langkah `post-create-project-cmd` yang membuat berkas SQLite. Panduan aplikasi memakai MySQL. Lockfile npm masih bernama `feature-m12a`, sementara `package.json` root tidak menamai paket.
- Opsi: (a) Tetapkan identitas proyek untuk kedua manifest dan tinjau langkah SQLite terhadap cara setup yang berlaku. (b) Bersihkan nama lockfile saja setelah nama paket npm ditentukan. (c) Biarkan metadata scaffold dan nyatakan kapan skrip awal itu berlaku.
- Rekomendasi: (a), agar identitas dan cara setup memiliki rujukan yang konsisten.
- Dampak bila dibiarkan: pengguna dapat mengira SQLite adalah jalur setup proyek dan alat pelaporan paket menampilkan nama berbeda.
- Asal & tujuan: P3-09 + P3-13 → `07-environments.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): identitas proyek di composer.json dan package-lock.json serta tinjauan langkah SQLite di pekerjaan terpisah; D-470)

### T-C033 — Statistik authorize di panduan mencatat potret lama
- Dokumen lama & bagian: `project_doc/06-code-style.md` §B5 (baris 253–255).
- Bukti kode: deklarasi `function authorize():` di `app/Http/Requests/` pada commit acuan berjumlah 77 `bool` dan 15 `Response`. Contoh `app/Http/Requests/Admin/IndexBranchRequest.php:10` dan `app/Http/Requests/Staff/SavePeriodontalToothRequest.php:15`.
- Jenis: dokumen-usang.
- Uraian: dokumen menulis hitungan bertanggal 24 November 2026, yaitu 76 `bool` dan 15 `Response`. Hitungan statis pada commit acuan kini 92 deklarasi. Dua tipe yang diizinkan tetap sama.
- Opsi: (a) Tulis aturan tipe pengembalian dan contoh aktual tanpa hitungan seluruh repo. (b) Perbarui hitungan statis dengan commit acuan.
- Rekomendasi: (a), karena aturan tipe tidak bergantung pada jumlah request yang ada.
- Dampak bila dibiarkan: angka dalam panduan dapat keliru dipakai sebagai patokan kelengkapan otorisasi saat ini.
- Asal & tujuan: P3-11 → `05-code-style.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): tulis aturan dan contoh tanpa hitungan; D-470)

### T-C034 — Inventaris test WhatsApp masih memuat hitungan lama
- Dokumen lama & bagian: `project_doc/08-testing.md` §5 (baris 3419, 3432).
- Bukti kode: deklarasi `test(` di `whatsapp-service/test/server.test.ts` berjumlah 36. `signature.test.ts`, `mask-phone.test.ts` dan `whatsapp-connection.test.ts` di folder yang sama masing-masing berjumlah 12, 5 dan 37.
- Jenis: dokumen-usang.
- Uraian: tabel mendokumentasikan 86 deklarasi pada 24 November, termasuk 32 test server, dan menandai hitungan run belum diverifikasi. Pada commit acuan terdapat 90 deklarasi. Hitungan ini berasal dari baca kode.
- Opsi: (a) Tulis cakupan dan path penjaga tanpa jumlah tetap. (b) Catat 90 sebagai jumlah deklarasi pada commit acuan, dengan hasil eksekusi dicatat dari CI saat diperlukan.
- Rekomendasi: (a), karena path dan cakupan lebih stabil daripada jumlah kasus.
- Dampak bila dibiarkan: angka 86 dapat disangka jumlah test yang diharapkan dari CI saat ini.
- Asal & tujuan: P3-16 → `06-testing.md` dan `domains/12-whatsapp-service/tests.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): cakupan dan lokasi test WhatsApp tanpa jumlah tetap; D-471)

### T-C035 — Aturan data periodik belum membedakan jam lokal kalender
- Dokumen lama & bagian: `project_doc/06-code-style.md` §C3 (baris 429–443).
- Bukti kode: `resources/js/components/assistant-calendar/use-now-time.ts:6–20` dan `resources/js/components/assistant-calendar/use-calendar-reload.ts:62–71`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: aturan data periodik mengarahkan pembaca ke `usePolling` dan menjelaskan satu pengecualian untuk reload Inertia kalender. `useNowTime` memakai timer satu menit untuk memperbarui `Date` lokal dan membersihkan timer saat dilepas. Ia tidak mengambil data dari server.
- Opsi: (a) Jelaskan bahwa aturan `usePolling` berlaku untuk pembaruan dari server dan catat jam lokal di UI kalender. (b) Tentukan mekanisme jam lokal terpusat bila muncul kebutuhan pemakaian bersama.
- Rekomendasi: (a), agar pola pengambilan data dan pembaruan waktu lokal dikenali dari perilakunya.
- Dampak bila dibiarkan: pengembang dapat mencoba memakai polling jaringan untuk jam lokal atau membenarkan reload data menggunakan contoh timer jam.
- Asal & tujuan: P3-21 (sebagian) → `05-code-style.md` dan `domains/08-assistant-calendar/ui.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): usePolling hanya untuk data server; jam lokal kalender dicatat di dokumen kalender; D-470)
