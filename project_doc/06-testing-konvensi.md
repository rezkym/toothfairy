# 06 — Testing: Konvensi

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: konvensi menulis test (Pest, Vitest, factory, seeder uji, fixture, asersi Inertia, 403/404, N+1, test tidak stabil, merek) di proyek ini. |
| Sumber kebenaran | `tests/Pest.php`, `tests/TestCase.php`, `phpunit.xml`, `vite.config.ts`, `resources/js/**/*.test.tsx`, `tests/Feature/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [06-testing.md](06-testing.md) (berkas induk: Strategi, Level, CI, Cara menjalankan), [06-testing-pola-browser.md](06-testing-pola-browser.md), [05-code-style.md](05-code-style.md) |

Berkas ini adalah isi bagian **Konvensi** dari [06-testing.md](06-testing.md); dipecah agar ukuran berkas tetap terbaca.

## Konvensi

### Penulisan test PHP (Pest)

- Satu berkas test per Action atau fitur; nama berkas `<NamaFitur>Test.php`.
- Deskripsi `it()` berbahasa Indonesia, diawali ID kebutuhan, TC, atau keputusan (contoh `tests/Concurrency/ParallelMedicalRecordNumberTest.php:10`). Setiap `it()` menyebut ID sumber. Rujukan dokumen di deskripsi mengikuti [05-code-style.md](05-code-style.md#14-komentar) §1.4.
- Pola Arrange–Act–Assert; data dari factory dengan state bermakna.
- Asersi terhadap database **dan** response, bukan hanya kode status.
- Test otorisasi memakai dataset Pest (`->with([...])`) untuk role atau cakupan yang berbeda.
- Test tidak membengkak: satu kasus per hal. Jangan menulis test yang sama di dua level (Unit, Feature, Browser, Vitest) tanpa alasan tertulis di komentar. Daftar nilai yang disebut dokumen satu per satu (token warna, nomor gigi, role) boleh berupa dataset di Unit; di Browser dikumpulkan dalam satu kunjungan.
- Bila ragu apakah sebuah test boleh digabung atau dihapus, anggap wajib dipertahankan. Test skema per migrasi, TC, test keamanan wajib, dan Concurrency tidak dikurangi. Test yang benar-benar setara boleh digabung dengan tetap mempertahankan bukti skema, TC wajib, konkurensi, otorisasi tiap endpoint, dan perbedaan input yang bermakna.

### Penamaan berkas Browser

`*FlowTest.php` untuk alur ujung ke ujung; `*Test.php` untuk tata letak atau keadaan tampilan. Tidak ada berkas yang diganti nama; keduanya ada di `tests/Browser/` (contoh `StaffQueueShowTest.php`, `AdminBranchOwnFlowTest.php`).

### Factory dan data uji

- Factory memberi state bermakna (contoh `withCurrentConsent()` dan `patientWithSelfProfile()` di `UserFactory`, `withOpeningHours()` di `BranchFactory`). `BranchFactory` tidak mengisi jam buka secara bawaan; test yang membuat jadwal atau sesi lewat jalur yang memeriksa jam buka memakai `withOpeningHours()` (tujuh hari 00.00–23.59), dan test yang menguji keadaan “belum diatur” memakai bawaan. Data fiktif memakai Faker `id_ID`. Tidak ada ID yang ditulis keras.
- <a id="nilai-tetap-pada-test-pencarian"></a>**Nilai tetap pada test pencarian (pengecualian atas aturan Faker di atas).** Aturan Faker `id_ID` tetap berlaku untuk data uji pada umumnya. Pada test pencarian daftar, setiap baris dalam lingkup daftar yang dapat tercocokkan kata cari diberi nilai tetap pada kolom yang dicari (nama, judul, NIK, dan sebagainya), bukan nilai Faker acak. Kata cari dipilih dari nilai tetap itu. Asersi yang membandingkan urutan hasil cari (`toBe([...])`, `data.N`) hanya memakai urutan yang dijamin dokumen pemilik daftar; asersi jumlah (`toHaveCount`, `has(..., n)`, `assertJsonCount`, `meta.total`) tidak bergantung pada urutan. Alasan: daftar nama Faker `id_ID` memuat kata umum (contoh 'Rina' dan 'Sabrina') dan pencarian memakai LIKE "mengandung" ([`ListSearch`](05-code-style-laravel.md#39-daftar-berpaginasi-pencarian-dan-urut)), sehingga baris lain dapat ikut tercocokkan secara acak. Keputusan: D-548 ([06-testing.md](06-testing.md) §Keputusan & alasan). Contoh: `tests/Feature/Admin/AdminBranchUserManagementTest.php`.
- Seeding dasar hanya `RoleAndPermissionSeeder` (lihat [06-testing.md](06-testing.md) §Level, Konfigurasi PHP); `ToothConditionSeeder` tidak ada di seeding global.
- **Factory bernomor memakai penomoran aplikasi.** `AppointmentFactory` (nomor referensi), `PatientFactory` (No. RM), dan `ConsentTextFactory` (versi) memakai generator yang sama dengan aplikasi (`GenerateAppointmentReference`, `GenerateMedicalRecordNumber`, `ResolveNextConsentTextVersion`), jadi factory dan aplikasi berbagi satu urutan: tidak ada angka acak dan tidak ada rentang terpisah.
  - Nomor dipesan saat baris disimpan (trait `database/factories/Concerns/ReservesNumberOnStore.php`, di transaksi yang sama dengan insert), bukan saat `make()` atau `raw()`; keduanya belum bernomor dan tidak menghabiskan nomor.
  - Nilai yang diberi test dipakai apa adanya dan tidak memesan nomor. Nomor eksplisit tidak memajukan deret, jadi test tidak memberi nomor eksplisit yang sama dengan nomor berikutnya dari deret yang sama (contoh: `withCurrentConsent()` membuat teks persetujuan fixture berversi 1, sehingga test yang membuat versi eksplisit rendah memberi versi tinggi pada fixture lebih dulu, `tests/Feature/Admin/BranchConsentTextListTest.php`).
  - Transaksi yang sedang berjalan dipakai; di suite tanpa transaksi test (Concurrency) factory membuka transaksinya sendiri, karena `ReserveNextNumber` menolak pemanggilan tanpa transaksi ([03-data-model.md](03-data-model.md#5-transaksi--locking)).
  - Di suite Feature, nomor yang dipesan factory tidak ikut batal saat insert factory gagal sampai transaksi test di-rollback, berbeda dengan aplikasi yang membatalkan nomor bersama insert; test yang memeriksa deret sesudah kegagalan factory harus memperhitungkannya.
  - Karena factory ikut mengisi `number_sequences`, test yang membuktikan "nomor ikut batal bila aksi gagal" membandingkan isi tabel itu (semua kunci dan `last_number`) sebelum dan sesudah aksi, bukan menegaskan tabel kosong.
  - `NumberSequenceFactory` memberi kunci bawaan di wilayah nama `factory:` yang tidak dipakai aplikasi, sehingga tidak bisa sama dengan `medical_record:{tahun}` atau `appointment_reference:{YYYYMMDD}`.
  - Test: `tests/Feature/Appointments/AppointmentFactoryNumberTest.php`, `tests/Feature/Database/PatientFactoryNumberTest.php`, `tests/Feature/Database/ConsentTextFactoryVersionTest.php`, `tests/Feature/Database/NumberSequenceFactoryKeyTest.php`, `tests/Concurrency/FactoryNumberingTest.php`. Rincian No. RM: [06-clinical-records/tests.md](domains/06-clinical-records/tests.md) §3.
- Fixture nama aplikasi dipasang terpusat di `phpunit.xml` (`APP_NAME`). Test merek memakai konfigurasi, bukan teks yang disalin (lihat §Judul tab dan nama aplikasi).
- Faker dapat menahan memori antar-test; panggilan `gc_collect_cycles()` dipakai bila test data besar membutuhkannya.

### Seeder uji dan data demo

- Seeder jadwal uji `NearNowScheduleSeeder` adalah alat uji visual, bukan fitur aplikasi. Ia tidak dipanggil `DatabaseSeeder`; dijalankan manual. Pemilik aturan datanya: [03-schedule-sessions/tests.md](domains/03-schedule-sessions/tests.md) §3 (pendaftaran dan kunjungan ujinya ditautkan dari [04-booking/tests.md](domains/04-booking/tests.md)).
- **Lingkungan:** seeder jadwal uji berjalan di `local`, `testing`, dan `staging`; di `production` tanpa query dan satu peringatan (`database/seeders/NearNowScheduleSeeder.php:41–45`, test `tests/Feature/Database/NearNowScheduleSeederTest.php` (kasus production)). `DemoDataSeeder` dipanggil `DatabaseSeeder` pada tiga lingkungan yang sama (`database/seeders/DatabaseSeeder.php:22–24`). Test baru tidak boleh menganggap staging harus tanpa efek.
- **Keterbatasan alat uji:** batas "maksimal 5 sesi per dokter per hari" dihitung dari sesi yang sudah ada pada tanggal itu, tetapi jendela hari ini selalu dihitung dari jam saat seeder dijalankan. Bila seeder dijalankan ulang di hari lain, satu dokter dapat memiliki lebih dari 5 sesi pada satu tanggal. Ini keterbatasan alat uji, bukan aturan aplikasi.
- **Aturan yang disetujui (belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah)):** tidak ada migrasi atau laporan data lama. Setelah aturan baru diterapkan, database development, testing, dan staging diisi ulang dari migrasi dan seeder, dan **semua** seeder, termasuk `NearNowScheduleSeeder`, wajib mematuhi aturan sesi dokter tidak bentrok, satu pasien tidak punya pendaftaran aktif yang beririsan, dan sesi berada dalam jam buka cabang. Asisten yang bertugas di dua cabang pada jam beririsan hanya diberi peringatan, tidak ditolak ([domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md)), jadi bukan syarat seeder. Kepatuhan dibuktikan test.
- **Keadaan kode sekarang:** `NearNowScheduleSeeder` melewati slot yang bentrok dengan sesi dokter yang sama di cabang mana pun (`database/seeders/NearNow/NearNowSessions.php:21–31`, interval setengah terbuka dalam UTC). Pemeriksaan irisan pendaftaran pasien yang sama dan jam buka cabang tidak ada; pencarian kata `overlap` dan `isTaken` di `NearNowTodayAppointments.php` dan `NearNowVisitHistory.php` kosong. [VERIFIKASI] perilaku efektif pendaftaran uji terhadap aturan pasien belum dilacak.
- Seeder demo dan akun demo: aturan lingkungan dan risiko sandi awal di [04-security-privacy.md](04-security-privacy.md); rincian seeding lokal di [07-environments.md](07-environments.md) §Lokal dan §Docker staging.

### Fixture, harness, dan data golden

**Aturan:** berkas pendukung test (fixture, harness, data golden) yang masih dipakai dipindah ke folder fixture khusus test dan tetap di git. Tujuannya agar berkas khusus test tidak mudah terimpor sumber produksi dan lokasi fixture baru konsisten. Nama dan lokasi folder ditetapkan saat pekerjaan pemindahan.

**Keadaan sekarang (belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah)):** berkas pendukung berada di folder sumber `resources/js` dan ikut dicakup `tsconfig.json` (`include: resources/js/**/*.ts` dan `*.tsx`):

- fixture: `components/appointments/approval-fixture.ts`, `components/appointments/staff-appointment-fixture.ts`, `components/assistant-calendar/calendar-fixtures.ts`, `components/assistant-calendar/panels/panel-fixtures.ts`, `components/booking/reschedule-fixture.ts`, `components/change-requests/change-request-fixture.ts`, `components/follow-ups/follow-up-fixture.ts`, `components/medical-files/medical-file-fixture.ts`, `components/odontogram/odontogram-fixture.ts`, `components/visits-history/patient-visit-fixture.ts`, `components/visits/staff-visit-fixture.ts`;
- harness: `components/appointments/approval-table-harness.tsx`, `components/assistant-calendar/panels/panel-harness.tsx`;
- pembantu: `components/ui/empty-table-expectation.ts`, `hooks/stub-match-media.ts`;
- data golden: `components/odontogram/odontogram-geometry.golden.ndjson.gz`.

(semua path relatif ke `resources/js/`). Rujukan pada test, contoh `components/assistant-calendar/panels/walk-in-panel.test.tsx:11–19`, ikut diperbarui saat dipindah.

### Test kebocoran: satu nilai per asersi

Aturan: test kebocoran (sandi, kode OTP, token, nomor HP, dan data sensitif lain) memeriksa **satu nilai per asersi**: satu `not->toContain($nilai)` untuk tiap nilai, atau satu `foreach` atas daftar nilai dengan satu asersi per nilai. `not->toContain($a, $b)` dengan banyak nilai tidak dipakai.

Alasan (terbukti, Pest `^5.3`, `vendor/pestphp/pest/src/Expectations/OppositeExpectation.php` dan `vendor/pestphp/pest/src/Mixins/Expectation.php`): `toContain(...$needles)` memeriksa semua nilai dan gagal bila **satu** nilai tidak ada. Negasinya (`OppositeExpectation::__call`) lulus bila pemanggilan aslinya gagal, jadi `not->toContain($rahasia, $lain)` lulus selama **salah satu** nilai tidak ada, walau `$rahasia` bocor. Bentuk dua asersi gagal pada teks yang sama. Matcher lain yang menerima banyak nilai dan bernasib sama lewat `__call`: `toContainEqual(...$needles)` dan `toHaveProperties($names)`. `not->toHaveKeys([...])` punya implementasi negasi sendiri yang gagal bila **ada** satu kunci, jadi aman. Argumen kedua `toBe($nilai, $pesan)` adalah pesan, bukan nilai.

Aturan turunan:

- Kalimat penjelas bukan nilai kedua `toContain` (itu menjadi nilai yang diperiksa dan membuat asersi selalu lulus); tulis sebagai komentar satu baris di atas asersi.
- Nilai disebut sebagai daftar (`...$larik`) tidak dipakai pada `not->toContain`; pakai `foreach` dengan satu asersi per nilai.
- Memeriksa isi baris audit dilakukan pada baris mentah dari database (`json_encode(DB::table(...)->where('id', ...)->first(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)`), bukan `$activity->toJson()` bila test sudah memuat relasi `causer` atau `subject`: relasi itu membawa kolom model User (termasuk nomor HP) ke dalam JSON, sedangkan yang diperiksa adalah isi baris. Pakai flag JSON yang sama dengan nilai yang diperiksa agar nilai berisi garis miring atau huruf non-ASCII tidak lulus palsu.

Keputusan: D-949 ([06-testing.md](06-testing.md) §Keputusan & alasan).

**Keadaan sekarang:** semua test kebocoran di `tests/` memakai satu nilai per asersi; tidak ada `not->toContain` dengan lebih dari satu nilai atau dengan spread. Tidak ada penjaga pemindai untuk pola ini (lihat butir "Tidak ada penjaga pemindai" di §Pola test khusus lain); pencegahannya adalah review.

### Asersi halaman Inertia

- `Feature` dengan `assertInertia` memeriksa nama komponen dan props. Pemeriksaan keberadaan berkas halaman sudah dijaga `config/inertia.php` (`testing.ensure_pages_exist` bernilai `true`).
- `withoutVite()` hanya dipakai test yang menguji props tanpa memerlukan aset build (manifest Vite). Test yang merender halaman penuh membutuhkan hasil `npm run build` (lihat [06-testing.md](06-testing.md) §Cara menjalankan).
- `component('nama', false)` tidak dipakai untuk halaman yang sudah ada: argumen `false` melemahkan asersi tanpa manfaat.
- **Keadaan sekarang (belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah)):** `component('…', false)` masih ada di test halaman yang sudah ada, contoh `tests/Feature/Calendar/AssistantCalendarPageTest.php:47,52,64,72`, `tests/Feature/Admin/WhatsappConnectionTest.php:52,83`, `tests/Feature/FollowUps/StaffFollowUpsPropsTest.php:58`, `tests/Feature/MedicalFiles/StaffMedicalFilesPropsTest.php:67`. Pelepasan `false` dikerjakan terpisah.

### Status HTTP penolakan: 403 dan 404

Aturan umum: tanpa izin atau peran → **403**; di luar lingkup (data yang pemanggil tidak berhak mengetahui keberadaannya) → **404**. Pola test:

- kasus tanpa izin: `assertForbidden()` (403);
- kasus di luar lingkup (dokter praktik lain, Admin cabang lain, penugasan asisten yang dicabut, ID tidak ada): 404, respons tidak memuat data, dan tabel jejak tetap kosong bila relevan;
- keduanya diuji untuk tiap endpoint berparameter.

Contoh: `tests/Feature/MedicalFiles/UploadMedicalFileTest.php:281–293` (unggah lampiran: peran tidak sesuai → 403, kunjungan di luar lingkup → 404), `tests/Feature/Access/IdorTest.php`, `tests/Feature/Calendar/CalendarAppointmentEndpointAccessTest.php`. Aturan di sisi aplikasi: [04-security-privacy.md](04-security-privacy.md) §Otorisasi berlapis.

### Gerbang lintas modul

Gerbang yang berlaku di banyak endpoint (sandi sementara, persetujuan data, tamu, role/cakupan) diuji **satu kasus per endpoint**; matriks lengkapnya di satu berkas utama:

| Gerbang | Berkas utama |
|---|---|
| sandi sementara | `tests/Feature/Auth/TemporaryPasswordGateTest.php` ([01-auth-account/tests.md](domains/01-auth-account/tests.md) §2) |
| teks persetujuan | `tests/Feature/Consents/ConsentTextVersionTest.php` ([11-admin-settings/tests.md](domains/11-admin-settings/tests.md) §2) |
| role dan cakupan | `tests/Feature/Access/IdorTest.php`, `PracticeScopeTest.php`, `DoctorWithoutAssistantTest.php` ([02-access-organization/tests.md](domains/02-access-organization/tests.md) §2) |

Kasus tamu tidak punya berkas utama: satu per endpoint di modulnya. Fitur di balik gerbang persetujuan memakai `withCurrentConsent()` secara eksplisit; test gerbang memakai akun yang belum setuju ([01-auth-account/tests.md](domains/01-auth-account/tests.md) §3).

Test menu dan izin pasien-akun: izin yang dikirim ke menu untuk asisten dan dokter diuji di `tests/Feature/Ui/PatientMenuPermissionsTest.php` (tidak menerima `appointments.book-own`); menu Keluarga membuka halamannya diuji Browser di `tests/Browser/PatientSidebarTest.php`; tampilan menu per izin oleh Vitest `resources/js/components/app-sidebar.test.tsx`. Pemilik: [02-access-organization/tests.md](domains/02-access-organization/tests.md) §2.

### Bukti tanpa N+1

- `Model::preventLazyLoading` aktif di luar produksi (`app/Providers/AppServiceProvider.php:103`), jadi aktif di test.
- Test daftar berpaginasi atau cari **memanaskan** satu permintaan (cache izin Spatie dimuat sekali; permintaan pertama dalam proses memuat lebih banyak query, itu bukan N+1), lalu membandingkan `DB::getQueryLog()` halaman kecil (mis. 2–3 baris atau halaman 2 berisi 1 baris) dengan halaman penuh (bawaan 10 baris, atau `per_page` pilihan test). Jumlah query harus **sama**.
- Test yang lulus sejak awal pada kode yang memang tidak N+1 adalah bukti, bukan test merah.
- Laravel hanya menandai lazy loading terlarang bila satu query memuat lebih dari satu model. Test policy asisten pada relasi yang di-eager-load wajib memakai minimal dua baris; satu baris lulus walau relasi lupa dimuat.
- Contoh per domain: pasien [01-auth-account/tests.md](domains/01-auth-account/tests.md) §3; `Feature/Admin/*` di [11-admin-settings/tests.md](domains/11-admin-settings/tests.md) §3 dan [10-reports-audit/tests.md](domains/10-reports-audit/tests.md) §3; `QueueQueryCountTest` di [05-queue/tests.md](domains/05-queue/tests.md) §3; `OdontogramDetailPropsTest` di [07-odontogram/tests.md](domains/07-odontogram/tests.md) §3; `StaffShortcutLinksTest` di [04-booking/tests.md](domains/04-booking/tests.md) §3. Aturan eager loading: [05-code-style.md](05-code-style.md) §Laravel.

### Batas aksi massal

Validasi `ids` aksi massal (mis. "Setujui yang dipilih", "Tandai tidak hadir") menerima satu sampai `ListPagination::MAX_PER_PAGE` id, saat ini 50 (pilihan halaman terbesar, `app/Support/ListPagination.php:23`); aturan di `app/Http/Requests/Staff/SelectedAppointmentsRequest.php:22`, test `tests/Feature/Appointments/SelectedAppointmentsAccessTest.php`. Test baru memakai konstanta itu, bukan angka tetap: kasus batas = 1, `MAX_PER_PAGE`, dan `MAX_PER_PAGE + 1`. Pilihan jumlah baris per halaman: 10, 20, 25, 30, 40, 50 (`ListPagination::PER_PAGE_OPTIONS`), bawaan 10; nilai di luar pilihan jatuh ke 10 dan bukan bilangan bulat ditolak; rincian perilaku: [design/04-components/README.md](design/04-components/README.md), logika: [02-architecture.md](02-architecture.md) §Lapisan. Pemilik test aksi massal: [04-booking/tests.md](domains/04-booking/tests.md) dan [05-queue/tests.md](domains/05-queue/tests.md).

### Test gagal atau tidak stabil

- Test yang gagal atau kadang gagal di CI dicari akarnya (lingkungan atau kode: hit-test, animasi, penantian `*_SETTLED`, beban). Test tidak dilonggarkan, dilewati, atau dihapus agar hijau.
- **Run ulang yang lulus bukan bukti hijau.** Timeout Browser yang hanya muncul saat paralel dicatat dan akarnya dicari; menjalankannya serial membantu mengisolasi, tetapi hasil serial dan paralel dilaporkan apa adanya.
- **Alamat atau teks acak Faker yang mendekati batas pemotongan dapat memicu osilasi tata letak** (kasus PK-44.7, run `50089315091`: menu cabang tidak "stabil" sehingga `click` habis waktu). Akarnya ada di komponen ([D-955](design/04-components/03-tables-lists.md#keputusan--alasan)), bukan di test; buktinya memakai nilai tetap dan mengukur posisi elemen selama beberapa frame (`BranchManagementFlowTest`, test D-955).
- Dugaan penyebab tetap berlabel dugaan sampai terbukti. Keadaan: akar timeout `StaffQueueShowTest` (kasus "Tandai Tidak Hadir") dan test Browser v1 "Esc menutup panel teratas" yang kadang gagal pada run gabungan belum dipastikan, lihat [06-testing.md](06-testing.md) §Strategi, Hal terbuka dan pekerjaan terpisah, dan §CI, Belum diverifikasi.

### Test konfigurasi

Test yang mengubah variabel lingkungan (contoh `tests/Unit/AppNameConfigTest.php`) mengosongkan dan memulihkan ketiga sumber yang dibaca `env()`: `$_ENV`, `$_SERVER`, dan `putenv`, di blok `try/finally`. `Env::getRepository()->clear()` tidak cukup karena variabel dari luar Dotenv (mis. `phpunit.xml`, env job CI) bersifat immutable. Pola ini berlaku pada proses serial dan paralel, termasuk saat memeriksa nama cabang.

### Judul tab dan nama aplikasi

- Judul tab mengikuti nama aplikasi (`APP_NAME`): `resources/js/app.tsx:7–11` memberi judul `"{h1} · {nama aplikasi}"` dari shared prop `name`; judul awal Blade memakai `config('app.name', 'Laravel')` (`resources/views/app.blade.php:24`); nilai bawaan `config/app.php:16` adalah `Klinik Gigi Dr. Edrizal`. Judul tab **tidak** tetap nama klinik: ia mengikuti `APP_NAME`.
- Cadangan nama `Laravel` pada judul awal Blade bersifat ganda dengan nilai bawaan konfigurasi. **Belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md):** menghapus cadangan itu.
- **Kelemahan test judul tab:** `tests/Browser/PageTitleTest.php` memakai konstanta `PAGE_TITLE_SUFFIX = 'Klinik Gigi Dr. Edrizal'`, yang kebetulan sama dengan `APP_NAME` di `phpunit.xml`. Bila `APP_NAME` diubah, test gagal bukan karena judul salah. Test juga tidak membuktikan bahwa judul mengikuti konfigurasi (bukan teks tetap). Test baru memakai nilai dari konfigurasi.
- Test merek memeriksa nama dari konfigurasi, bukan teks yang disalin; aturan teks: [design/05-ux-writing.md](design/05-ux-writing.md). Pembagiannya:
  - merek kerangka publik: `tests/Browser/PublicBrandTest.php` (teks dari `config('app.name')` di baris 56, target sentuh 44/40 px di baris 46, jumlah baris nama paling banyak satu di 390/768/1440 dan dua di 360; header berkas baris 5–8);
  - merek layout auth: Vitest `resources/js/layouts/auth/auth-card-layout.test.tsx` memeriksa keluaran yang terlihat (`data-test="auth-brand"` berisi satu nama dari prop `name`, dan tetap tautan ke beranda);
  - nama klinik di pesan OTP: `tests/Feature/Otp/PasswordResetOtpMessageTest.php:11–34` mengubah `config('app.name')` dan memeriksa nama di pesan; test ini tidak memeriksa target sentuh atau jumlah baris.

### Pola test khusus lain

- **Mode pemeliharaan (503):** test memakai driver cache `array` per proses (`config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array'])` sebelum `app()->maintenanceMode()->activate()`, contoh `tests/Feature/Errors/ErrorPagesTest.php:92`). Driver file bawaan memakai `storage/framework/down` yang dibagi semua proses uji paralel dan membuat test lain sesekali menerima 503. Halaman galat dan 503: [02-architecture.md](02-architecture.md) §Alur request; teks: [design/05-ux-writing.md](design/05-ux-writing.md).
- **Notifikasi setelah commit (`DB::afterCommit`):** `RefreshDatabase` membungkus test dalam transaksi, sehingga callback `afterCommit` baru berjalan saat transaksi luar di-commit. Pola: buka transaksi manual (`beginTransaction`), panggil Action, pastikan belum ada notifikasi (`Notification::assertNothingSent()` atau `assertDatabaseCount('notifications', 0)`), lalu `commit()` dan periksa hasilnya (`tests/Feature/Schedules/SessionChangedTest.php:34,43,194–203`). Pola ini dicatat di [03-schedule-sessions/tests.md](domains/03-schedule-sessions/tests.md) §3, ditautkan dari [09-notifications/tests.md](domains/09-notifications/tests.md); `DB::afterCommit` dipakai Action di lima area (jadwal, pendaftaran, asisten, rekam medis, akun).
- **Flash toast:** empat jenis toast (`success`, `info`, `warning`, `error`) dikirim lewat `page.flash.toast`; Feature memakai `assertInertia(... hasFlash('toast', [...]))` (`tests/Feature/Ui/FlashToastTest.php`). Pasang dan konfigurasi toast diuji Vitest di `resources/js/components/ui/sonner.test.tsx` dan `resources/js/hooks/use-flash-toast.test.tsx`; aturan tampilan: [design/04-components/README.md](design/04-components/README.md); `02-architecture.md` §Alur request memuat alur flash.
- **Pesan validasi:** teks validasi dirakit dari pola aturan dan label atribut di `lang/id/validation.php`; test boleh memeriksa teks lengkap yang dirakit dari satu baris pola + satu label atribut. Pesan khusus fitur (`lang/id/<modul>.php`) disebut di kontrak fiturnya. Pesan kuota punya dua sumber yang sah: pesan khusus fitur di `lang/id/system-settings.php` (kunci `session_quota.*`, mis. "Kuota awal minimal 1.") untuk pengaturan sistem, dan pola `min` + atribut `default_capacity` ("Kuota default minimal 1.") untuk jadwal rutin. Aturan teks: [design/05-ux-writing.md](design/05-ux-writing.md).
- **Tema dan nilai desain:** tidak ada kelas `dark:` di `resources/js` (dipindai `tests/Feature/Settings/AppearanceRemovedTest.php`); hex mentah di komponen dijaga tinjauan kode ([05-code-style.md](05-code-style.md) §Alur kerja dan checklist review) dan penjaga token (di bawah).
- **Daftar berpaginasi/diurut/dicari:** urut kolom memakai whitelist per daftar ([design/04-components/README.md](design/04-components/README.md)); test sisi server: `tests/Feature/Support/ListSortTest.php` (whitelist, kolom asing → galat validasi, arah tidak valid, kolom relasi satu query) dan `tests/Feature/Support/ListSearchApplyTest.php`. Data uji test pencarian memakai nilai tetap: [Factory dan data uji](#nilai-tetap-pada-test-pencarian). Closure `ListSort` di FormRequest ditulis `: void` karena PHPStan tidak memindai `tests/` ([05-code-style.md](05-code-style.md) §Laravel).
- **Tidak ada penjaga pemindai "tanpa nomor HP mentah":** penjaga semacam itu rapuh dan YAGNI; tidak ditambahkan lagi.

### Vitest

- **Asersi kelas Tailwind** (`toHaveClass`, `className`, `classList`) sah sebagai pengecualian hanya untuk: (a) kelas yang tertulis sebagai harapan di dokumen komponen atau tata letak, dan (b) penjaga token dan kit. Asersi kelas lain tidak otomatis sah dan menunggu [OQ-110](09-open-items.md#oq-110).
- **Jenis kit (varian atau tone)** `Button`, `Alert`, `Badge`, dan `PaginationLink` diuji lewat atribut `data-variant` dan `data-tone` (Vitest `getAttribute`, Browser `dataset`), bukan kelas warna. Tanda itu adalah varian kit, bukan warna akhir; warna yang ditimpa `className` pemakai tidak terbaca darinya. Pemetaan jenis → token diuji hanya oleh test kit (`resources/js/components/ui/*.test.tsx`, contoh `button.test.tsx`). Daftar atribut: [design/04-components/README.md](design/04-components/README.md).
- **Tooltip Radix dan `ExpandableText` di jsdom:** stub `ResizeObserver` (`vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} })`) dan palsukan `scrollHeight` dan `clientHeight` (tombol "Tampilkan selengkapnya" hanya muncul bila teks terpotong); contoh `resources/js/components/expandable-text.test.tsx` dan `resources/js/components/branches/branch-sheet.test.tsx`.
- **`window.matchMedia`:** test jsdom yang merender komponen berhook `useIsPhone` (mis. toolbar Data Table) memasang stub di `beforeAll`: `stubMatchMedia()` dari `resources/js/hooks/stub-match-media.ts` (tidak menimpa `matchMedia` yang ada; `matches` bawaan false = layar ≥ 768 px). Test yang butuh ponsel memasang `vi.stubGlobal('matchMedia', …)` sendiri per test.
- **Pola `*.test.tsx`:** test fungsi murni baru pun bernama `.test.tsx` karena `include` di `vite.config.ts`.
- **Karakterisasi dan penjaga bertemu `vite.config.ts`:** penjaga lintas berkas ada di `resources/js/lib/` (lihat Penjaga otomatis).
- **Test komponen kosong tabel:** `resources/js/components/ui/empty-table-expectation.ts` memeriksa bentuk tabel kosong (tabel tetap ada, judul semua kolom, satu baris isi dengan `colSpan` = jumlah kolom) dan dipakai test tabel admin dan laporan; perilaku: [design/04-components/README.md](design/04-components/README.md). Cakupan per tabel ada di `tests.md` domain pemilik tabel (user, cabang, dokter: [02](domains/02-access-organization/tests.md); jadwal: [03](domains/03-schedule-sessions/tests.md); laporan: [10](domains/10-reports-audit/tests.md); teks persetujuan: [11](domains/11-admin-settings/tests.md); kondisi gigi: [07](domains/07-odontogram/tests.md); pengiriman WhatsApp: [12](domains/12-whatsapp-service/tests.md)).
- **Test per halaman:** `*.test.tsx` di samping halaman memeriksa judul, kolom, kalimat kosong, badge, dan atribut dengan props sebagai masukan.

#### Vitest Data Table

- `@inertiajs/react` di-mock: `router.get` (lewat `vi.hoisted`), `usePage` (mengembalikan `{ url }` yang diubah per test; keadaan urut dan query dibaca dari URL), dan `Link`. Atribut `data-test` dicari lewat `document.querySelector` (Testing Library tidak memakai atribut itu).
- Kolom pilih baris bukan kolom TanStack: `SelectHeadCell` dan `SelectCell` dirender `DataTable` dan membaca `rowSelection`. [VERIFIKASI] akar mengapa kolom pilih sebagai kolom TanStack tidak berfungsi di test belum diselidiki (dugaan: identitas fungsi `cell` berganti tiap render atau memoisasi React Compiler); diperiksa di pekerjaan terpisah.
- Opsi `Select` Radix dibuka dengan `fireEvent.keyDown(trigger, { key: 'Enter' })` dan dipilih dengan `keyDown` Enter pada opsi.
- Cakupan test fondasi: `resources/js/components/data-table/` (`data-table-query`, `data-table`, `data-table-toolbar`, `data-table-source`, `data-table-per-page`, `data-table-pagination`, `use-data-table-selection`): siklus urut, `aria-sort`, pengganti urut ponsel, pilih baris, dua tabel per halaman, penjaga berkas produksi, pemilih "Baris per halaman" (`PAGE_SIZE_OPTIONS`, `data-table-per-page.tsx:41`). Perilaku komponen: [design/04-components/README.md](design/04-components/README.md).
- Pencarian otomatis (debounce `LIST_SEARCH_DEBOUNCE_MS` di `resources/js/components/list-search.ts`, Enter langsung, tanpa tombol Cari; pasien, riwayat, dan kontrol minimal 2 huruf) diuji dengan mengetik lalu menunggu asersi. Pengecualian: halaman walk-in memakai tombol "Cari" ([04-booking/ui.md](domains/04-booking/ui.md) §3).

#### Penjaga otomatis

Penjaga yang memindai sumber dan menggagalkan CI saat aturan dilanggar:

| Penjaga | Menjaga |
|---|---|
| `resources/js/lib/design-tokens.test.tsx` | nilai token tema `app.css`, `app.css` mengimpor `odontogram.css`, satu nama per nilai, tanpa warna mentah di luar definisi token, tiap `var(--x)` terdefinisi |
| `resources/js/lib/kit-adoption-jalur-a.test.tsx`, `kit-adoption-jalur-f2a.test.tsx` | berkas sumber dipindai: tanpa `<label>`, `<button>`, `<table>` native di luar pengecualian, tanpa kartu manual, tanpa `text-white`, `rounded-xl`, atau hex |
| `resources/js/lib/kit-adoption-isian-tanggal-jam.test.tsx` | seluruh sumber `resources/js` dipindai: tanpa `type="date"`, `"datetime-local"`, atau `"time"` di mana pun, termasuk `date-field.tsx` dan `time-input.tsx`; `ui/calendar` hanya diimpor `single-date-calendar.tsx`, `date-range-filter.tsx`, dan `assistant-calendar/calendar-date-title.tsx` |
| `resources/js/lib/data-table-adoption.test.tsx` | tiap daftar di konstanta `AREAS` memakai `<DataTable`; tanpa elemen tabel native dan tanpa `ui/table` di luar `UI_TABLE_USERS`; tanpa `SearchField` langsung; `ui/pagination` hanya diimpor `data-table-pagination.tsx` (`PAGINATION_PRIMITIVE_USERS`); halaman dengan satu paginator untuk dua tabel di `SHARED_PAGINATOR_FILES` |
| `resources/js/components/data-table/data-table-source.test.tsx` | berkas bar atas bersama (`search-field`, `date-range-filter`, `date-picker-filter`, `date-filter-popover`, `ui/calendar`, `ui/popover`) dan berkas `data-table`: tanpa hex/`rgb(`/`hsl(`/`oklch(`, tanpa kelas varian gelap, tanpa nilai arbitrer `[…px]`, `[…rem]`, `[calc(…)]`, `[…vw]` |
| `resources/js/components/odontogram/arch-layout.test.tsx`, `odontogram-panel-tokens.test.tsx` | nilai berpasangan TypeScript ↔ CSS (`resources/css/odontogram.css`) dan token tata letak odontogram; tanpa ukuran arbitrer pada kelas |
| `resources/js/components/assistant-calendar/calendar-source.test.tsx` | token kalender; memindai berkas langsung di folder kalender dan `pages/staff/assistant-dashboard.tsx` |

- Penjaga ada di `resources/js/lib/` atau di samping komponen karena `vite.config.ts` hanya memuat `resources/js/**/*.test.tsx`. Nama `kit-adoption-jalur-*` mengandung kata proses ("jalur"); aturan penjaganya yang dibawa.
- **Belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md):** penjaga token kalender belum memindai folder `panels/` (rekursif); grid arbitrer di `walk-in-panel.tsx:141` diperbaiki bersama perluasan itu; cek 390/768/1440. Pemilik: [08-assistant-calendar/tests.md](domains/08-assistant-calendar/tests.md).
- Primitif paginasi kit yang tidak punya pemakai dan test khususnya akan dicopot setelah cakupan diverifikasi (pekerjaan terpisah); varian kit yang terbukti tak terpakai juga (daftar di [design/04-components/README.md](design/04-components/README.md)).
- Pemeriksaan font dan token: `design-tokens.test.tsx` menjaga kontrak import font dan digit tabular; pemetaan token CSS tema dan token kalender dijaga test di atas; nilai: [design/02-design-tokens.md](design/02-design-tokens.md) (tema) dan [design/02-design-tokens-ukuran.md](design/02-design-tokens-ukuran.md) §7.4 Token dan skala kalender sesi asisten. Pemuatan font (hosting sendiri, `swap`, preload subset latin): test preload `tests/Feature/Ui/FontPreloadTest.php`; pengukuran tata letak menunggu huruf siap (lihat [06-testing-pola-browser.md](06-testing-pola-browser.md) §Penantian: tanpa jeda tetap, butir Font).

#### Pemeriksaan aksesibilitas

Standar: WCAG 2.1 AA ([design/06-accessibility.md](design/06-accessibility.md)). Cara dibuktikan:

- keyboard dan fokus: Browser dengan `tabUntilFocused` dan helper cincin fokus ([06-testing-pola-browser.md](06-testing-pola-browser.md) §Keyboard saja, §Cincin fokus dan warna terhitung);
- ukuran target sentuh dan reflow: Browser pada 390/768/1440 ([06-testing-pola-browser.md](06-testing-pola-browser.md) §Pola K1, §Bingkai tabel dan ukuran target sentuh);
- semantik komponen (peran, label, `aria-sort`, `aria-live`): Vitest dan Feature;
- kalender asisten (panel, Spasi/Enter, pengumuman): [08-assistant-calendar/tests.md](domains/08-assistant-calendar/tests.md) §2;
- empat kriteria WCAG 2.2 yang diusulkan, warna di bawah ambang, penanda `aria-current` sidebar, dan ukuran sel kalender/pil odontogram: [09-open-items.md](09-open-items.md) §OQ.
