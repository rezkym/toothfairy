# 06 — Testing

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana test ditulis dan dijalankan di proyek ini (strategi TDD, level, konvensi, pola Pest Browser, CI, cara menjalankan lokal) dan di mana test wajib tiap domain dicatat. |
| Sumber kebenaran | `phpunit.xml`, `tests/Pest.php`, `tests/TestCase.php`, `tests/Support/`, `tests/Concurrency/`, `tests/Browser/`, `vite.config.ts` (blok `test`), `package.json` dan `composer.json` (`scripts`, dependensi dev), `whatsapp-service/package.json`, `.github/workflows/tests.yml` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [06-testing-konvensi.md](06-testing-konvensi.md) (isi bagian Konvensi), [06-testing-pola-browser.md](06-testing-pola-browser.md) (isi bagian Pola Browser), [README.md](README.md), [04-security-privacy.md](04-security-privacy.md) §Checklist, [05-code-style.md](05-code-style.md), [07-environments.md](07-environments.md) §Lokal dan §CI GitHub, [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda, [09-open-items.md](09-open-items.md), [design/06-accessibility.md](design/06-accessibility.md), `domains/*/tests.md` |

Berkas ini memuat aturan umum. Pemetaan TC ke berkas test, test wajib keamanan/tampilan, dan pola khusus domain ada di `domains/<NN-nama>/tests.md` (§1, §2, §3); daftar tautannya di §Indeks test wajib per domain. Cakupan test ditulis tanpa jumlah kasus tetap karena angkanya cepat usang. Dokumen ini tidak memuat catatan per tiket (bukti merah/hijau, hasil run, log lokal).

## Strategi

### Alur TDD

Setiap pekerjaan mengikuti siklus merah → hijau → rapikan:

1. **Merah:** tulis test sebelum kode fiturnya. Jalankan dan pastikan gagal karena fiturnya belum ada (bukan salah ketik atau konfigurasi). Laporkan bahwa test sempat merah.
2. **Hijau:** tulis kode secukupnya sampai test lulus.
3. **Rapikan:** perbaiki struktur tanpa mengubah perilaku; test tetap hijau.

Aturan:

- Test ditulis di pekerjaan yang membuat fiturnya. TC yang mencakup beberapa fitur dipecah per bagian, dan tiap bagian ditulis bersama fiturnya.
- **Harapan test berasal dari spesifikasi**, bukan dari kode: aturan di `domains/*/spec.md`, dokumen umum, dan keputusan tertulis. Setiap `it()` menyebut ID sumbernya (TC, kebutuhan, atau keputusan).
- Dilarang mengubah harapan (nilai, status, pesan, akses) agar cocok dengan kode. Bila test gagal, perbaiki kodenya. Bila spesifikasinya keliru, tidak jelas, atau bertentangan: berhenti dan lapor user; test diubah setelah dokumen pemiliknya diperbarui (aturan satu pemilik, [README.md](README.md) §Aturan dokumen).
- Dilarang menyalin keluaran kode yang berjalan menjadi nilai harapan (snapshot perilaku kode) tanpa mencocokkannya dengan dokumen.
- Test yang lulus sebelum kode fiturnya ditulis tidak menguji apa-apa: perbaiki test-nya.
- Tidak ada pengecualian TDD untuk komponen dasar tanpa halaman pemakai (varian badge, `date-strip`, `usePolling`): Vitest ditulis lebih dulu. Satu-satunya pengecualian resmi ada di §Refaktor tanpa perubahan perilaku.
- Harapan nomor HP pasien yang tampil di layar memakai bentuk lokal berkelompok (`0812 3456 7890`), bukan bentuk simpan `62…` mentah (contoh `resources/js/components/booking/walk-in-patient-field.test.tsx:234–235`).
- Persiapan alat (memasang paket, konfigurasi) bukan kode fitur dan boleh mendahului test.
- Test tidak dimatikan atau dilewati agar hijau. Skip hanya dengan alasan tertulis.
- Harapan lama diganti hanya bila ada keputusan tertulis dan dokumen pemiliknya sudah diperbarui; harapan tidak dilonggarkan. Test untuk fungsi yang dihapus dihapus bersama fungsinya, dalam commit terpisah.

Jenis test pertama (merah) per jenis pekerjaan:

| Pekerjaan | Test |
|---|---|
| Migrasi | test skema dari tabel di `domains/*/data.md` §1 |
| Backend (HTTP, Action, Policy) | Feature |
| Komponen atau hook React | Vitest + React Testing Library |
| Halaman | isi halaman (teks, judul, kolom, kalimat kosong, badge, atribut) dibuktikan **Vitest halaman** (dirender dengan props) dan **Feature `assertInertia`** untuk props |
| Alur kritis ujung ke ujung, tata letak/ukuran/warna terhitung, keyboard/fokus, integrasi | Browser, hanya untuk hal ini (aturan di [06-testing-pola-browser.md](06-testing-pola-browser.md) §Kapan Browser dipakai) |

Test yang sama tidak ditulis di dua lapisan.

### Prinsip

1. Tidak ada fitur selesai tanpa test yang membuktikan kebutuhannya.
2. Test membuktikan perilaku dari luar (HTTP atau Action), bukan detail implementasi privat.
3. Setiap aturan bisnis diuji untuk jalur sukses, gagal, batas, dan otorisasi.
4. Test deterministik: waktu dibekukan (`$this->travelTo()`), tanpa `sleep`, tanpa ketergantungan urutan test; pada test pencarian, nilai yang dapat tercocokkan kata cari dibuat tetap ([06-testing-konvensi.md](06-testing-konvensi.md#nilai-tetap-pada-test-pencarian)).
5. Hasil test pada dokumen atau SRS lama bukan bukti: semua TC dijalankan ulang pada build yang berjalan. Lima skenario yang dicatat lulus di SRS lama tidak menjadi bukti bahwa fitur yang kemudian ditambahkan (multi-dokter, cabang, WhatsApp, undangan, persetujuan klinis, unggah, polling) sudah diuji.

### Refaktor tanpa perubahan perilaku

- Refaktor yang tidak mengubah perilaku boleh memakai **test karakterisasi**: test yang hijau sebelum dan sesudah refaktor, sehingga bukan bukti merah → hijau.
- Syaratnya: test memuat komentar atau label yang menyatakan sifat itu. Contoh yang memenuhi: `resources/js/hooks/use-initials.test.tsx:6` (judul `describe` "karakterisasi sebelum dan sesudah refactor").
- Keadaan sekarang: `resources/js/components/ui/card.test.tsx` (judul `it` baris 47 "sama dengan sebelum refactor") dan `tests/Feature/Auth/ManualPasswordResetIssuedTimeTest.php` tidak memuat komentar yang menyatakan sifat karakterisasi.
- Perubahan perilaku sungguhan tidak lewat jalur ini: butuh keputusan dan test baru dari dokumen.
- Pengecualian yang sama berlaku untuk data golden geometri odontogram: `resources/js/components/odontogram/odontogram-geometry-golden.test.tsx` membandingkan keluaran fungsi geometri murni dengan `odontogram-geometry.golden.ndjson.gz`, yang direkam sekali dari kode yang disetujui user. Hanya untuk refaktor murni fungsi geometri; berkas golden tidak diperbarui untuk menyesuaikan kode. Rincian: [07-odontogram/tests.md](domains/07-odontogram/tests.md) §3.

### Kriteria lulus

- Test baru ditulis lebih dulu dan sempat merah; semua test baru dan lama hijau; tidak ada skip tanpa alasan tertulis.
- Untuk fitur dengan TC terkait: TC itu ada di suite dan lulus ([DoD: 01-product.md](01-product.md) §DoD).
- Pemeriksaan lokal ringan bersih (§Cara menjalankan di berkas ini) dan CI hijau (§CI di berkas ini) sebelum perubahan digabung ke `pre-staging` atau `staging`; alur Git di [05-code-style.md](05-code-style.md#75-branch-dan-alur-menuju-staging).
- Test yang gagal hanya di CI dicari akarnya ([06-testing-konvensi.md](06-testing-konvensi.md) §Test gagal atau tidak stabil), tidak dilonggarkan.

### Bukti kebutuhan, TC, dan NFR

- ID lama (`BOOK-03`, `AUTH-11`, `TC-15`, `NFR-nn`, `ER-n.n`) dipertahankan untuk melacak kebutuhan ke test. Kolom "diuji di" pada `domains/*/spec.md` §3 menaut ke `tests.md` domain yang sama; `tests.md` §1 memetakan TC ke berkas test.
- Kriteria penerimaan berlaku pada server dan UI kecuali disebut hanya salah satunya. Pembatasan akses dokter dan cabang selalu berlaku walau tidak diulang di tiap kebutuhan, jadi tiap fitur punya test otorisasi.
- QA dilakukan per modul, bukan hanya di akhir. Modul klinis dan berkas privat baru dikerjakan setelah policy-nya dapat diuji. Pemulihan akun manual tidak menunggu SOP ([01-auth-account/spec.md](domains/01-auth-account/spec.md) §4).
- **TC-05** (transport aman, hash sandi, akses klinis) dipecah: sandi dan akun di [01-auth-account/tests.md](domains/01-auth-account/tests.md) §1, akses klinis di [06-clinical-records/tests.md](domains/06-clinical-records/tests.md) §1, bagian transport (TLS) dicek manual pada deployment ([04-security-privacy.md](04-security-privacy.md) §Checklist).
- **TC-31** (nomor antrean dan kuota berubah tanpa muat ulang lewat polling) di [05-queue/tests.md](domains/05-queue/tests.md) §1. Targetnya (≤ 3 detik) belum terbukti, lihat §Yang belum diuji.
- Sasaran teknis `ER-1.1`..`ER-3.2` ditautkan ke ID kebutuhan dan TC di [01-product.md](01-product.md) §NFR & KPI. Yang berupa angka performa (`ER-1.3` halaman jadwal, `ER-2.2` refresh kuota, `ER-3.1` rekap) belum punya bukti ukur.
- Kuota awal (bawaan 5) dan batas maksimal (bawaan 10) ditetapkan per cabang dan dapat diubah. Test kuota pada sesi berkapasitas 5 tetap valid; yang diuji adalah penolakan pendaftaran di atas kapasitas sesi dan penolakan kuota form petugas di atas batas maksimal cabang ([03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) §4 "Kuota").
- Registrasi dengan sandi sementara seragam adalah risiko yang diterima, bukan bukti keamanan terpenuhi: test sandi tidak boleh dibaca sebagai pemenuhan ancaman ([04-security-privacy.md](04-security-privacy.md) §Ancaman).
- Artefak yang disyaratkan PRD terkait pengujian: suite test (unit, integration, feature, e2e minimal untuk alur kritis), test policy, laporan QA, bukti UAT, catatan keamanan, manual per peran, SOP re-pair WhatsApp. Lokasi berkas laporan, UAT, dan manual diputuskan saat pekerjaannya dimulai; statusnya di [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda. Artefak lain ditautkan ke pemiliknya: setup lokal [07-environments.md](07-environments.md) §Lokal, migrasi/seeder/ERD [03-data-model.md](03-data-model.md), spesifikasi polling [02-architecture.md](02-architecture.md) §Polling, kontrak service WhatsApp [12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §1, checklist keamanan [04-security-privacy.md](04-security-privacy.md) §Checklist.

Cara tiap NFR dibuktikan (bukti aktif; tanpa nomor tiket):

| NFR | Bukti |
|---|---|
| NFR-01 Responsif | Browser `ResponsiveLayoutTest` diperluas tiap halaman utama; audit tampilan dan aksesibilitas ([design/06-accessibility.md](design/06-accessibility.md)) |
| NFR-02 Registrasi/login ≤ 4 menit, NFR-03 booking ≤ 4 menit | alur diuji TC-01; durasi lewat UAT (belum dilaksanakan) |
| NFR-04 Halaman jadwal ≤ 3 detik | uji jumlah query; uji beban belum ada |
| NFR-05 Konsistensi kuota | TC-17 dan TC-18 (Concurrency) |
| NFR-06 Freshness, NFR-07 refresh parsial | TC-31; polling diuji Feature, Vitest, Browser; ukur ≤ 3 detik belum ada |
| NFR-08 Rekap ≤ 5 detik, NFR-09 efisiensi rekap | uji jumlah query laporan; ukur belum ada; NFR-09 lewat pengamatan pilot/UAT |
| NFR-10 Transport | TC-05 bagian TLS, manual di deployment |
| NFR-11 Sandi | TC-05, TC-08, TC-09, pembatas laju login |
| NFR-12 Otorisasi | TC-11, TC-36 (`IdorTest`), TC-30 |
| NFR-13 Lampiran medis | TC-29, TC-30 |
| NFR-14 Keandalan | polling galat, klasifikasi kirim ulang, TC-32 |
| NFR-15 Keutuhan audit | test audit per fitur di `tests.md` domain pemilik |
| NFR-17 Privasi | TC-30, `VisitHistoryPrivacyTest` |
| NFR-18 Penggunaan data | seeder demo dibatasi lingkungan ([06-testing-konvensi.md](06-testing-konvensi.md) §Seeder uji dan data demo) |

Syarat bukti ukur (performa, freshness): catat perangkat dan browser, jaringan, jumlah pengguna, volume data, server, waktu server dan klien, pola beban, median dan p95. Satu kali uji di localhost tidak cukup. Target ≤ 3 detik tidak boleh diklaim terpenuhi bila tab di-pause atau offline.

### Polling

Perilaku polling (hook `usePolling`) dijaga Vitest di `resources/js/hooks/use-polling.test.tsx`: versi lebih kecil diabaikan, tidak ada request baru selama request sebelumnya berjalan, berhenti saat tab tersembunyi lalu fetch sekali saat terlihat, basi setelah gagal berturut-turut atau data lebih tua dari 3× interval, sesi berakhir (401/419/redirect) menghentikan polling dan `refresh()` mencoba sekali lagi, 429 menunda tick sampai `Retry-After`. Route polling dan throttle diuji Feature. Perilaku di halaman (angka berubah tanpa muat ulang, fokus dan posisi elemen fokus tetap setelah ≥ 2 siklus) diuji Browser, lihat [06-testing-pola-browser.md](06-testing-pola-browser.md) §Polling di Browser. Arsitektur polling: [02-architecture.md](02-architecture.md) §Polling; indikator kesegaran: [design/04-components/README.md](design/04-components/README.md). Teks "Diperbarui" bukan live region; hanya peringatan basi yang memakai `role="status"`.

### UAT

UAT dilakukan bersama klinik (minimal dokter PIC dan asisten) setelah seluruh pekerjaan selesai, dengan skenario nyata dan data uji yang aman. UAT bukan demonstrasi tampilan: petugas menjalankan sendiri alur booking, walk-in, pembuatan sesi, panggil antrean, terlambat/tidak hadir, catatan klinis, permintaan persetujuan, ekspor, dan pemulihan akun.

Bukti minimum: daftar skenario beserta langkah, hasil aktual, tanggal, penguji, perangkat, versi build, bug tersisa, dan berita acara penerimaan atau penolakan. Jangan menulis "UAT lulus" sebelum bukti untuk build itu ada.

### Yang belum diuji

| Hal | Keadaan sekarang | Status |
|---|---|---|
| Uji beban (k6) | `tests/Load/` tidak ada; tidak ada skrip k6 di repo | ditunda, [08-roadmap-status.md](08-roadmap-status.md) §Yang ditunda; sebaiknya sebelum data nyata |
| Uji keamanan resmi (IDOR menyeluruh, privasi, OTP, file) | test keamanan per fitur ada; pemeriksaan resmi belum dilaksanakan | ditunda, sama; sebaiknya sebelum data nyata |
| UAT | berkas dan template belum ada | ditunda, sama |
| Target performa (rekap ≤ 5 detik, pekerjaan rekap ≤ 30 menit, bagian performa TC-31, TC-38) | belum terbukti | hal terbuka, [OQ-112](09-open-items.md#oq-112) ([09-open-items.md](09-open-items.md#oq-112)); target dan jadwal ukur diputuskan user |

Cara memasang k6 di macOS: [VERIFIKASI] belum dicek; k6 belum terpasang di mesin pengembang dan baru dipasang setelah izin user.

### Hal terbuka dan pekerjaan terpisah

Detail dan nomor di [09-open-items.md](09-open-items.md) §OQ. Tidak satu pun dari ini sudah diterapkan di kode; semuanya pekerjaan terpisah.

| Hal | Keadaan sekarang |
|---|---|
| Daftar asersi kelas Tailwind yang bisa diganti perilaku atau ukuran terhitung | [OQ-110](09-open-items.md#oq-110) terbuka |
| Pengukuran ukuran tautan nama di 768 dan 1024 px | [OQ-51](09-open-items.md#oq-51) terbuka |
| Sisa perapian test tampilan: pembantu test di folder komponen, `use-data-table-selection.test.tsx`, tab status 40 px di 390 px, pelonggaran lebar delegasi, dan tombol urut 32 px `[VERIFIKASI]` | [OQ-56](09-open-items.md#oq-56) terbuka |
| Pembuktian semantik `not->toContain` banyak nilai, lalu pemecahan test kebocoran | pekerjaan terpisah ([09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah)); lihat [06-testing-konvensi.md](06-testing-konvensi.md) §Test kebocoran: satu nilai per asersi |
| Pelepasan `component('…', false)` dari test halaman yang sudah ada | pekerjaan terpisah ([09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah)); lihat [06-testing-konvensi.md](06-testing-konvensi.md) §Asersi halaman Inertia |
| Pemindahan berkas pendukung test yang masih dipakai ke folder fixture khusus test | pekerjaan terpisah ([09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah)); lihat [06-testing-konvensi.md](06-testing-konvensi.md) §Fixture, harness, dan data golden |
| Seeder (termasuk `NearNowScheduleSeeder`) patuh aturan jadwal dan pendaftaran baru, dibuktikan test | pekerjaan terpisah ([09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah)); lihat [06-testing-konvensi.md](06-testing-konvensi.md) §Seeder uji dan data demo |
| Opsi hapus atau terbit ulang sesi kosong oleh generator (generator hanya menambah) | belum ada keputusan; [OQ-134](09-open-items.md#oq-134) (alasan generator hanya menambah ada di §Keputusan & alasan), pemilik [03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md) §8 |
| Pemeriksaan teknis yang masih dugaan (nama paket dan langkah Pest Browser/Playwright, akar timeout `StaffQueueShowTest`, test v1 "Esc menutup panel teratas" yang kadang gagal, penerusan path Vitest lewat `npm run test --`, `parseMultipartBody` di server uji Browser, akar kotak centang TanStack) | [OQ-133](09-open-items.md#oq-133); hasil pemeriksaan dicatat di dokumen, yang terbukti bermasalah menjadi perbaikan |

## Level

| Level | Alat | Lokasi | Database | Isi |
|---|---|---|---|---|
| Unit | Pest | `tests/Unit/` | tidak perlu | enum (`tests/Unit/Enums`), kelas pendukung (`tests/Unit/Support`), konfigurasi (`AppConfigTest`, `AppNameConfigTest`, `ClinicConfigTest`) |
| Unit JS (komponen, hook, halaman) | Vitest + React Testing Library + `jsdom` | `resources/js/**/*.test.tsx`, di samping file yang diuji | tidak perlu | varian komponen, hook, halaman yang dirender dengan props, penjaga token dan kit |
| Feature | Pest + `RefreshDatabase` | `tests/Feature/<Modul>/` | MySQL testing; transaksi di-rollback per test | endpoint HTTP, Policy, Action, validasi, Resource (tidak bocor), notifikasi, command, skema, seeder |
| Concurrency | Pest + `DatabaseTruncation` + `Process::pool` | `tests/Concurrency/` | MySQL testing; commit nyata | booking paralel, penomoran No. RM, aksi massal, undangan asisten, jenis gigi, factory bernomor tanpa transaksi test |
| Browser (ujung ke ujung) | Pest Browser Testing (Playwright, Chromium) | `tests/Browser/` | MySQL testing | alur kritis, tampilan terhitung, keyboard/fokus, integrasi |
| Service WhatsApp | `node --test` | `whatsapp-service/test/*.test.ts` | perlu, `toothfairy_whatsapp_testing` (hanya test antrean) | pengaman tanda tangan, penutupan nomor, koneksi, server, antrean; cakupan di [12-whatsapp-service/tests.md](domains/12-whatsapp-service/tests.md) |
| Performa | k6 | `tests/Load/` | lingkungan uji yang dicatat | NFR-04, NFR-06, NFR-08; belum ada |
| Manual/UAT | checklist | belum ada | data fiktif | UAT klinik; belum ada |

Kolom "Level" di `domains/*/tests.md` §1 memakai nilai tabel ini. Database test adalah MySQL (`toothfairy_poli_gigi_testing`), bukan SQLite, karena test konkurensi butuh `FOR UPDATE` dengan perilaku yang sama dengan produksi.

### Konfigurasi PHP

`phpunit.xml`:

- Testsuite: `Unit` (`tests/Unit`), `Feature`, `Concurrency`, `Browser`. Sumber cakupan: `app/`. Bila direktori suite tidak ada, PHPUnit berhenti dengan galat.
- `memory_limit` 1G (`<ini>`).
- `<env>`: `APP_ENV=testing`, `APP_MAINTENANCE_DRIVER=file`, `APP_NAME="Klinik Gigi Dr. Edrizal"`, `BCRYPT_ROUNDS=4`, `BROADCAST_CONNECTION=null`, `CACHE_STORE=array`, `DB_CONNECTION=mysql`, `DB_DATABASE=toothfairy_poli_gigi_testing`, `DB_URL` kosong, `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=array`, `PULSE_ENABLED`, `TELESCOPE_ENABLED`, `NIGHTWATCH_ENABLED` = `false`. `APP_NAME` dikunci di `phpunit.xml` (baris 30) agar test tidak bergantung pada `.env` mesin; test yang butuh nama lain mengubah `config('app.name')` di dalam test (contoh `tests/Feature/Otp/PasswordResetOtpMessageTest.php:11–34`).
- `<server>` untuk `DB_CONNECTION` dan `DB_DATABASE` dengan nilai yang sama (pengaman database test): variabel yang sudah di-export di shell dapat mengalahkan `<env>`, sehingga test bisa menyentuh database development. Host, pengguna, dan sandi database test dibaca dari variabel `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` (dari `.env` di lokal, dari env job di CI). Jangan menyetel `DB_CONNECTION` atau `DB_DATABASE` di env job CI.

`tests/Pest.php`: `Feature` dan `Browser` memakai `TestCase` + `RefreshDatabase`; `Concurrency` memakai `TestCase` + `DatabaseTruncation`; `Unit` tidak diikat (pakai `uses(TestCase::class)` bila butuh container, contoh `tests/Unit/AppNameConfigTest.php`). `tests/TestCase.php` menetapkan `$seeder = RoleAndPermissionSeeder::class`: role dan izin di-seed sekali per proses lewat `migrate:fresh` (`RefreshDatabase`) dan setelah tiap pengosongan tabel (`DatabaseTruncation`). Tidak ada `beforeEach` global untuk seed. Seeder lain tidak ada di seeding global; test yang butuh memanggilnya sendiri (contoh `ToothConditionSeeder`: [07-odontogram/tests.md](domains/07-odontogram/tests.md) §3).

Test yang menyentuh service WhatsApp memakai `Http::fake()` untuk `WHATSAPP_SERVICE_URL`; tidak ada pesan WhatsApp sungguhan. Pola: [12-whatsapp-service/tests.md](domains/12-whatsapp-service/tests.md) §3.

### Konfigurasi Vitest

- Vitest dibawa Vite+ (`vite-plus`). API test diimpor dari `vite-plus/test`. `vitest` tidak dipasang terpisah; dependensi dev yang ditambahkan: `@testing-library/react` dan `jsdom` (`package.json`).
- Blok `test` di `vite.config.ts`: `environment: 'jsdom'`, `include: ['resources/js/**/*.test.tsx']`. Akibatnya semua test frontend, termasuk test fungsi murni, bernama `*.test.tsx`; penjaga lintas berkas ada di `resources/js/lib/`.
- Script: `npm run test` = `vp test` (sekali jalan).
- Tanpa `globals`, cleanup React Testing Library tidak otomatis: panggil `afterEach(cleanup)` (contoh `resources/js/components/breadcrumbs.test.tsx:6`).
- `resources/js/components/ui/*` dikecualikan dari lint (`lint.ignorePatterns` di `vite.config.ts`); tetap diperiksa `tsc` (`tsconfig.json` mencakup `resources/js/**/*.tsx`).

### Concurrency

Request paralel tidak bisa dibuktikan di dalam satu proses PHP. Pola:

1. Test menyiapkan data dan melakukan commit (`DatabaseTruncation`, bukan transaksi).
2. `Process::pool` menjalankan N proses `php tests/Support/<skrip>.php …`. Skrip mem-bootstrap Laravel (lingkungan testing diteruskan lewat `->env([...])` karena `phpunit.xml` tidak dimuat proses anak) dan memanggil Action yang sama dengan controller.
3. Skrip menolak berjalan bila bukan lingkungan `testing`, driver `mysql`, dan database `toothfairy_poli_gigi_testing` (contoh `tests/Support/create-patient.php`); exception membuat proses keluar dengan kode 1 agar test induk menerima sebabnya; keluaran JSON.
4. Test menghitung hasil di database.

Skrip pendukung hanya ada di `tests/Support/`, tidak ikut kode produksi. Detail skrip booking (pemilik dari `Patient::accountUser`, jam beku lewat stdin, hanya `ValidationException` berkunci booking dihitung penolakan): [04-booking/tests.md](domains/04-booking/tests.md) §3.

| Test (`tests/Concurrency/`) | Skrip (`tests/Support/`) | Domain terkait |
|---|---|---|
| `ParallelMedicalRecordNumberTest.php` | `create-patient.php` | [06-clinical-records](domains/06-clinical-records/tests.md) |
| `ParallelSelectedAppointmentsTest.php` | `apply-to-selected-appointments.php` | [04-booking](domains/04-booking/tests.md), [05-queue](domains/05-queue/tests.md) |
| `ParallelAssistantInviteTest.php` | `accept-assistant-invite.php` | [02-access-organization](domains/02-access-organization/tests.md) |
| `ParallelBookingTest.php` | `attempt-booking.php` | [04-booking](domains/04-booking/tests.md) |
| `ParallelPatientDentitionTest.php` | `set-patient-dentition.php` | [07-odontogram](domains/07-odontogram/tests.md) |
| `ParallelClinicalSaveTest.php` | `save-clinical-record.php` | [06-clinical-records](domains/06-clinical-records/tests.md), [07-odontogram](domains/07-odontogram/tests.md) |
| `AuditRetentionLockedReadTest.php` | tanpa skrip (pendengar query + koneksi kedua dalam satu proses: tulis commit tepat di antara snapshot dan kunci) | [10-reports-audit](domains/10-reports-audit/tests.md) |
| `ParallelPatientOverlapTest.php` | `attempt-overlap-booking.php` | [04-booking](domains/04-booking/tests.md) |
| `ParallelCallTest.php` | `attempt-call.php` | [05-queue](domains/05-queue/tests.md) |
| `ParallelOtpVerificationTest.php` | `attempt-otp-verification.php` | [01-auth-account](domains/01-auth-account/tests.md) |
| `ParallelOtpRequestTest.php` | `request-password-reset-otp.php` | [01-auth-account](domains/01-auth-account/tests.md) |
| `ParallelPatientNikTest.php` | `attempt-same-nik.php` | [01-auth-account](domains/01-auth-account/tests.md) |
| `ParallelTreatmentNameTest.php` | `attempt-treatment-name.php` | [06-clinical-records](domains/06-clinical-records/spec-bank-tindakan.md) |
| `ParallelRecordAndTreatmentBankTest.php` | `save-record-against-treatment-bank.php` (urutan antarproses lewat berkas penanda dengan batas tunggu; membuat deadlock simpanan dokter dengan penulis bank) | [06-clinical-records](domains/06-clinical-records/tests.md) |
| `DeadlockRetryTest.php` | tanpa skrip (galat deadlock dipicu sekali di proses test, tanpa transaksi test) | [06-clinical-records](domains/06-clinical-records/tests.md) |
| `PatientNikUniqueMigrationTest.php` | tanpa skrip (migration dijalankan dari test; perintah ubah tabel MySQL langsung commit) | [01-auth-account](domains/01-auth-account/tests.md) |
| `ParallelAppointmentLockOrderTest.php` | `attempt-appointment-lock-order.php` (urutan antarproses lewat berkas penanda dengan batas tunggu satu detik) | [04-booking](domains/04-booking/tests.md) |
| `ParallelPracticeLockOrderTest.php` | `attempt-paired-save.php` lewat `PairedSaves.php` (urutan antarproses lewat berkas penanda dengan batas tunggu) | [02-access-organization](domains/02-access-organization/tests.md) |
| `ParallelAccountLockOrderTest.php` | `attempt-paired-save.php` lewat `PairedSaves.php` (urutan antarproses lewat berkas penanda dengan batas tunggu) | [01-auth-account](domains/01-auth-account/tests.md) |
| `ParallelScheduleReconciliationTest.php` | `attempt-schedule-reconciliation.php` (urutan antarproses tetap lewat berkas penanda; percobaan habis memakai koneksi kedua) | [03-schedule-sessions](domains/03-schedule-sessions/tests.md) |
| `ParallelSessionDelayTest.php` | `attempt-session-delay.php` (urutan antarproses lewat berkas penanda) | [05-queue](domains/05-queue/tests.md), [03-schedule-sessions](domains/03-schedule-sessions/tests.md) |
| `FactoryNumberingTest.php` | tanpa skrip (factory dipanggil dari test, tanpa transaksi test) | [04-booking](domains/04-booking/tests.md), [06-clinical-records](domains/06-clinical-records/tests.md), [11-admin-settings](domains/11-admin-settings/tests.md) |

Suite ini wajib dijalankan serial dan dengan `phpunit.xml` asli (lihat §Cara menjalankan).

## Konvensi

Isi lengkap ada di [06-testing-konvensi.md](06-testing-konvensi.md): penulisan test PHP (Pest), penamaan berkas Browser, factory dan data uji, seeder uji dan data demo, fixture/harness/golden, test kebocoran satu nilai, asersi halaman Inertia (`withoutVite`, `component(…, false)`), status 403/404, gerbang lintas modul, bukti tanpa N+1, batas aksi massal, test gagal atau tidak stabil, test konfigurasi, judul tab dan nama aplikasi, pola khusus lain (503, `afterCommit`, flash toast, pesan validasi), Vitest, Vitest Data Table, penjaga otomatis, pemeriksaan aksesibilitas.

## Pola Browser

Isi lengkap ada di [06-testing-pola-browser.md](06-testing-pola-browser.md): prasyarat, kapan Browser dipakai, pola K1 (satu kunjungan, tiga lebar), penantian tanpa jeda tetap, keyboard saja, cincin fokus dan warna terhitung, tangkapan layar dan bukti merah, selector, Data Table di Browser, bingkai tabel dan target sentuh, sheet dan dialog, jam beku, polling, navigasi, halaman galat, keterbatasan alat.

## CI

Workflow `.github/workflows/tests.yml` menjalankan suite penuh dan satu-satunya tempat suite penuh dijalankan. Pemicu: `push` ke `main` dan `staging`, dan `pull_request`. Satu run per ref (`concurrency` dengan `cancel-in-progress`); izin `contents: read`. Detail runner, pin versi aksi, dan layanan: [07-environments.md](07-environments.md) §CI GitHub.

Apa yang diuji tiap job:

| Job | Nama tampil | Yang diuji |
|---|---|---|
| `cek` | Pemeriksaan kode | Pint `--test`, PHPStan, `npm run check`, `npm run types:check`, Vitest (`npm run test` dengan `LARAVEL_BYPASS_ENV_CHECK=1`), typecheck dan test service WhatsApp (dengan MySQL, database `toothfairy_whatsapp_testing`) |
| `php` | Unit, Feature, Concurrency | Unit dan Feature paralel; Concurrency serial |
| `browser` | Browser i/3 | Pest Browser per shard |
| `ci` | ci | gagal bila ada job `failure` atau `cancelled`; satu nama status tetap untuk proteksi branch |

Timeout, urutan menunggu (`needs`), layanan MySQL, cache npm, dan versi alat tiap job: [07-environments-ci.md](07-environments-ci.md) §Job.

Perintah test:

```bash
php artisan test --parallel --processes=4 --testsuite=Unit,Feature --log-junit storage/logs/junit-pest.xml
php artisan test --testsuite=Concurrency --log-junit storage/logs/junit-concurrency.xml
vendor/bin/pest --parallel --processes=4 --testsuite=Browser --shard=i/3 --log-junit storage/logs/junit-pest.xml
```

Aturan:

- **Shard:** `--shard=i/3` membagi per berkas test (kelas), bergilir menurut urutan daftar, dan dapat digabung dengan `--parallel`. Tiga shard, satu runner dan satu MySQL untuk tiap shard. Mengubah jumlah shard: ubah `matrix.shard`, angka `/3` pada `name`, dan perintahnya.
- **Browser lewat `vendor/bin/pest`, bukan `php artisan test`:** artisan menambah `--runner=\Illuminate\Testing\ParallelRunner` (opsi paratest) dan Shard meneruskannya ke proses anak `--list-tests` yang memakai Pest biasa dan menolaknya (`Unknown option --runner`).
- **`--processes=4`:** sama dengan jumlah vCPU runner publik `ubuntu-latest`; tiap proses membuat database `toothfairy_poli_gigi_testing_test_N` (akun `root` berhak) dan satu Chromium. Skrip Composer `setup` dan `ci:check` bawaan kit tidak dipakai CI.
- **Concurrency serial:** test-nya mengharuskan nama database persis `toothfairy_poli_gigi_testing`.
- **Pembagian berimbang (`--update-shards`, berkas `shards.json`) tidak dipakai.** Bila pembagian timpang, opsi itu terbuka.
- **Tidak ada pengulangan otomatis** dan batas waktu test tidak dinaikkan. Test yang gagal tidak dihapus atau dilewati agar CI hijau.
- **Playwright:** `.npmrc` `ignore-scripts=true`, sehingga job `browser` menjalankan `npx playwright install --with-deps chromium` (Pest Browser memakai Chromium secara bawaan).
- **Langkah "Catat huruf di runner"** hanya diagnostik: mencatat `fc-match sans-serif`, `fc-match system-ui`, jumlah font DejaVu, dan daftar keluarga huruf; setiap perintah memakai `|| true` dan tidak boleh menggagalkan job. Alasan: tinggi kartu di test Browser bergantung pada huruf cadangan bila huruf bundel belum termuat.
- **Artifact:** `pest-junit-php-<run_id>-<attempt>` (junit Unit+Feature dan Concurrency, selalu), `pest-junit-browser-<shard>-<run_id>-<attempt>` (selalu), `browser-screenshots-<shard>-<run_id>-<attempt>` (isi `tests/Browser/Screenshots/`, hanya saat job gagal); retensi 14 hari. Unduh dengan `gh run download <id> -n <nama artifact>`.
- Tiap job menjalankan `npm run build` sebelum Pest karena test yang merender halaman butuh manifest Vite.
- Penggunaan MySQL pada job `cek` dan cakupan PHPStan dijelaskan di [07-environments-ci.md](07-environments-ci.md#keadaan-yang-diketahui).

### Belum diverifikasi

Butir berikut berstatus [VERIFIKASI] — belum diverifikasi:

1. [VERIFIKASI] Timeout 5000 ms pada test Browser kadang muncul di run lama (pada `StaffQueueShowTest`). Perbaikannya (penantian khusus elemen dialog) masih dugaan; belum dijamin tidak kembali sampai banyak run hijau. Aturan: akar dicari, run ulang bukan bukti ([06-testing-konvensi.md](06-testing-konvensi.md) §Test gagal atau tidak stabil).
2. [VERIFIKASI] Keseimbangan tiga shard hanya terukur pada beberapa run. Bila bergeser, pembagian berimbang lewat berkas pembagian tetap opsi.
3. [VERIFIKASI] Varians waktu runner (jumlah waktu per test Unit+Feature berbeda ratusan detik antara dua run pada runner berbeda) belum dijelaskan.

## Cara menjalankan

Dua tempat: **di Mac hanya test yang berkaitan dengan perubahan, paling banyak 2 proses; suite penuh hanya di GitHub Actions** lewat PR ([§CI](06-testing.md); tujuan PR dan alur Git di [05-code-style.md](05-code-style.md#75-branch-dan-alur-menuju-staging)). Mac pengembang (8 GB) menjadi panas bila suite penuh dijalankan.

Di Mac (ringan; serial atau paling banyak `--processes=2`):

```bash
docker compose up -d                                   # pastikan MySQL healthy (07-environments.md §Lokal)

php artisan test tests/Feature/Appointments            # berkas atau folder test yang ditambah atau diubah + modul terkait
php artisan test --filter="BOOK-04"                    # atau lewat --filter
php artisan test --testsuite=Unit                      # murah
php artisan test tests/Browser/NamaHalamanTest.php     # Browser: hanya berkas halaman yang disentuh, serial (butuh Playwright dan hasil npm run build)
php artisan test --parallel --processes=2 tests/Browser/NamaHalamanTest.php   # bila berkasnya besar; tidak lebih dari 2 proses
php artisan test --testsuite=Concurrency               # SERIAL, hanya bila menyentuh kuota atau penomoran
npm run test -- resources/js/components/ui/button.test.tsx   # vp test menerima path berkas (G5-otp/tukang-2b-hijau-vitest-2.txt, 3 berkas lulus)
npm --prefix whatsapp-service test                     # bila menyentuh service
```

Pemeriksaan statis (Pint, PHPStan, `npm run check`, `npm run types:check`, typecheck service): [05-code-style.md](05-code-style.md) §7.2 Pemeriksaan lokal sebelum menyatakan selesai.

**Dilarang di Mac:** suite penuh (`php artisan test` atau `--parallel` tanpa path atau filter, `--testsuite=Browser` penuh, `npm run test` penuh untuk perubahan kecil), lebih dari `--processes=2`, dan beban CPU buatan. Skrip Composer `test` dan `ci:check` bawaan kit menjalankan `php artisan test` penuh (`composer.json`), jadi tidak dipakai di Mac dan tidak dipakai CI.

Aturan lain:

- **Memori:** `memory_limit` 1G di `phpunit.xml`; tidak mengubah `php.ini` global atau kode vendor.
- **Mode paralel** memakai database terpisah per proses: `toothfairy_poli_gigi_testing_test_N`. Akun database test wajib berhak atas pola nama `toothfairy_poli_gigi_testing_test_%`. Database ini tertinggal dan dipakai ulang; buat ulang dengan `--recreate-databases` atau hapus dengan `--drop-databases`.
- **Concurrency tidak boleh paralel** dan hanya dengan `phpunit.xml` asli: test dan subprosesnya mengharuskan nama database persis `toothfairy_poli_gigi_testing`; salinan konfigurasi dengan nama database berbeda membuatnya gagal pada gerbang nama itu, bukan karena kode.
- **Browser:** jalankan `npm run build` sebelum test Browser (dan setelah menarik `staging`); Pest Browser memakai aset hasil build. Test Browser yang timeout hanya saat paralel diulang serial untuk mengisolasi, dan keduanya dilaporkan apa adanya ([06-testing-konvensi.md](06-testing-konvensi.md) §Test gagal atau tidak stabil).
- **Service WhatsApp:** test dijalankan Node langsung (`node --env-file-if-exists=.env --test "test/**/*.test.ts"`, `whatsapp-service/package.json`); test antrean butuh MySQL dan variabel `WHATSAPP_DB_*` ([07-environments-whatsapp.md](07-environments-whatsapp.md)); `npm run check` di akar ikut memeriksa `whatsapp-service/**/*.ts`, sehingga `node_modules` service harus terpasang (`npm --prefix whatsapp-service ci --ignore-scripts`). Aturan Node: [05-code-style.md](05-code-style.md) §5 Node (whatsapp-service). Folder sesi service (`whatsapp-service/storage/`, diabaikan Git) bukan bahan test; aturan izin dan cadangan: [12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §8 dan [04-security-privacy.md](04-security-privacy.md) §Secret.
- **Uji beban:** belum ada; cara memasang k6: [VERIFIKASI], lihat §Yang belum diuji.

## Indeks test wajib per domain

Test wajib keamanan dan tampilan ditulis di `tests.md` §2 domain pemilik, tidak disalin ke sini. Daftar keamanan lintas domain: [04-security-privacy.md](04-security-privacy.md) §Checklist.

| Domain | Test wajib dan pola |
|---|---|
| 01 Auth dan akun | [01-auth-account/tests.md](domains/01-auth-account/tests.md) §2, §3 |
| 02 Akses dan organisasi | [02-access-organization/tests.md](domains/02-access-organization/tests.md) §2, §3 |
| 03 Jadwal dan sesi | [03-schedule-sessions/tests.md](domains/03-schedule-sessions/tests.md) §2, §3 (pola `afterCommit`, seeder uji jadwal) |
| 04 Booking | [04-booking/tests.md](domains/04-booking/tests.md) §2, §3 (skrip Concurrency booking, nomor referensi factory) |
| 05 Antrean | [05-queue/tests.md](domains/05-queue/tests.md) §2, §3 |
| 06 Rekam klinis | [06-clinical-records/tests.md](domains/06-clinical-records/tests.md) §2, §3 (No. RM factory) |
| 07 Odontogram | [07-odontogram/tests.md](domains/07-odontogram/tests.md) §2, §3 (data golden, `ToothConditionSeeder`) |
| 08 Kalender asisten | [08-assistant-calendar/tests.md](domains/08-assistant-calendar/tests.md) §2, §3 (jam beku, `wait(11)`, drag, Spasi pada kotak tanpa `can_drag`) |
| 09 Notifikasi | [09-notifications/tests.md](domains/09-notifications/tests.md) §2, §3 (menaut pola `afterCommit` di domain 03) |
| 10 Laporan dan audit | [10-reports-audit/tests.md](domains/10-reports-audit/tests.md) §2, §3 |
| 11 Pengaturan admin | [11-admin-settings/tests.md](domains/11-admin-settings/tests.md) §2, §3 (teks persetujuan, versi factory) |
| 12 Service WhatsApp | [12-whatsapp-service/tests.md](domains/12-whatsapp-service/tests.md) §2, §3 (pesan OTP lupa sandi `tests/Feature/Otp/PasswordResetOtpMessageTest.php`) |

Keadaan terkini yang perlu diketahui saat menelusuri penempatan:

- Test toleransi pasien terlambat (pengaturan dokter) (`tests/Feature/Schedules/DoctorLateToleranceTest.php`, `ScheduleLateTolerancePropsTest.php`, `LateToleranceLimitTest.php`, `FirstScheduleToleranceTest.php`) dan test batas lama sesi (`SessionLengthLimitTest.php`) dicatat di domain 03 ([domains/03-schedule-sessions/tests.md](domains/03-schedule-sessions/tests.md)); aturannya: [domains/03-schedule-sessions/spec.md](domains/03-schedule-sessions/spec.md).
- Seeder uji jadwal dan sesi dicatat di domain 03 dan ditautkan ke domain 04.
- Pola `afterCommit` dicatat di domain 03 dan ditautkan dari domain 09.

## Keputusan & alasan

- D-04 — Pest dipakai untuk test backend; alasan tidak tertulis di sumber.
- D-07 — Pest Browser Testing dipakai untuk test ujung ke ujung; alasan tidak tertulis di sumber.
- D-13 — k6 dipilih untuk skrip JavaScript uji beban NFR-04/06/08 dan TC-38, karena target SRS `ER-1.3`, `ER-2.2`, `ER-3.1` dan risiko beban polling 2 detik.
- D-36 — Test ditulis lebih dulu dari kriteria dokumen (TDD), harapan hanya berubah mengikuti spesifikasi, dan `ResponsiveLayoutTest` diperluas setiap halaman utama baru; alasan tidak tertulis di sumber.
- D-37 — Vitest + React Testing Library + `jsdom` untuk komponen dan hook, dan tidak ada pengecualian TDD untuk komponen dasar; alasan tidak tertulis di sumber.
- D-38 — UAT bersama klinik dijalankan setelah seluruh pekerjaan selesai, kecuali pelaksanaan UAT itu sendiri dan manual pengguna yang menunggu UAT; alasan tidak tertulis di sumber.
- D-43 — Pest Browser memakai Playwright, dan tangkapan layar serta trace lokal diabaikan Git, karena panduan pemasangan plugin Pest Browser menetapkan direktori hasil yang diabaikan.
- D-101 — `memory_limit` 1G di konfigurasi test, karena suite penuh dua kali kehabisan batas 128 MB saat memuat aset Browser.
- D-98 — Generator sesi hanya menambah dan tidak menghapus atau menerbitkan ulang sesi kosong; opsi hapus dan terbit ulang ditunda dan belum diputuskan.
- D-103 — Notifikasi perubahan sesi memakai channel database dan dikirim sinkron lewat `DB::afterCommit`, menunggu commit transaksi aplikasi terluar; karena itu test membedakan transaksi aplikasi dari transaksi pembungkus `RefreshDatabase`.
- D-110 — Test paralel diberi database terisolasi per proses, dan Concurrency serial dengan database bernama persis, karena suite perlu dipercepat sedangkan Concurrency butuh satu database testing.
- D-111 — Seeding role sekali per proses, pola K1, dan penggabungan test setara, karena biaya tetap ±0,29 dtk per test Feature dan 64% kasus berasal dari dataset yang disalin antarfile.
- D-114 — Cincin fokus diperiksa lewat helper bersama di `tests/Pest.php`, bukan helper per berkas; alasan tidak tertulis di sumber.
- D-146 — Nomor RM `PatientFactory` diambil unik dari rentang 50000–99999 (terpisah dari urutan produksi yang mulai dari 1), karena nomor acak yang kadang sama dengan nomor urut membuat test paralel gagal acak dengan `UniqueConstraintViolation` (keputusan user); diganti D-547.
- D-157 — Teks "Diperbarui" bukan live region; hanya peringatan basi memakai `role="status"`.
- D-158 — Test fungsi murni baru bernama `.test.tsx`, karena Vitest hanya memakai pola `*.test.tsx` di `vite.config.ts`.
- D-164 — Seeder kondisi gigi membuat katalog awal tanpa menimpa konfigurasi klinik dan tidak masuk seeding global; alasan tidak tertulis di sumber.
- D-240 — Kerapian kode dikerjakan sebagai refaktor tanpa mengubah perilaku dan tanpa mengubah harapan test lama (semua test lama tetap hijau); test karakterisasi diberi komentar yang menyatakan sifatnya.
- D-241 — Uji beban k6 dan pemeriksaan keamanan resmi tidak dikerjakan sekarang (keputusan user).
- D-255 — Daftar berpaginasi dan cari dibuktikan tanpa N+1 dengan membandingkan jumlah query halaman kecil dan penuh.
- D-257 — Harapan ukuran pada tiga test (tombol "Teks persetujuan baru" di 390 px pada `ConsentTextManagementFlowTest`, bar aksi `patient/appointments/show` di ponsel pada `PatientAppointmentShowTest`) mengikuti tata letak lembar inset yang disetujui user, karena lembar inset membuat lebar aktual di ponsel berbeda dari ukuran tepi ke tepi; aturan tata letaknya di [design/03-layout-navigation.md](design/03-layout-navigation.md) §2.3 Lembar konten dan §3 Kerangka pasien ponsel (di bawah 1024 px).
- D-261 — Data golden geometri odontogram adalah pengecualian atas aturan harapan dari dokumen, hanya untuk refaktor murni, agar geometri tidak berubah diam-diam.
- D-265 — Semua daftar memakai Data Table dengan penjaga adopsi; alasan di [design/04-components/README.md](design/04-components/README.md).
- D-271 — Aksi massal berkonfirmasi di Persetujuan dan Antrean, dan target sentuh tautan nama pada ponsel 44 px; alasan di domain 04 dan 05.
- D-273 — Tabel bergaris dan keadaan kosong tetap berbentuk tabel; alasan di [design/04-components/README.md](design/04-components/README.md).
- D-278 butir 5e — `playwright` dicatat di `devDependencies`; alasan tidak tertulis di sumber.
- D-280 — Perubahan harapan test yang menjadi akibat langsung nama klinik mengikuti `APP_NAME` (empat array `bookingWindow` di tiga test, dataset dan daftar kunci `ClinicConfigTest`, baris `APP_NAME` di `phpunit.xml`, cara mengosongkan variabel lingkungan di `AppNameConfigTest`, harapan nomor HP di test walk-in) sah, karena peninjau menilai semuanya konsekuensi langsung D-278; keputusan visual merek publik: lihat [06-testing-konvensi.md](06-testing-konvensi.md) §Judul tab dan nama aplikasi.
- Tanpa nomor D (konteks standar nomor HP, D-282) — tidak ada penjaga pemindai "tanpa nomor HP mentah": penjaga itu rapuh dan YAGNI, dan tidak ditambahkan lagi.
- D-285 — Seluruh daftar memakai Data Table, sehingga penjaga adopsi memindai semua area daftar; alasan di [design/04-components/README.md](design/04-components/README.md).
- D-286 — Jumlah baris per halaman bawaan 10 dengan pilihan 10/20/25/30/40/50; alasan di [design/04-components/README.md](design/04-components/README.md).
- D-287 — Cari otomatis di tabel (debounce, Enter langsung, tanpa tombol Cari); alasan di [design/04-components/README.md](design/04-components/README.md).
- D-294 — Primitif `ui/pagination` hanya dipakai `DataTablePagination`; alasan di [design/04-components/README.md](design/04-components/README.md).
- D-296 — Test untuk fungsi tak terpakai dihapus bersama fungsinya, dalam commit terpisah, agar test tidak menjaga kode mati.
- D-303 — Berkas bar atas bersama ikut dipindai penjaga sumber Data Table agar tidak ada nilai mentah.
- D-304 — Paginasi di baris bawah tabel tanpa bar info jumlah data, sehingga selector `-info` tidak dipakai lagi.
- D-331 — Bar atas dua baris; test jsdom memasang stub `matchMedia` karena toolbar memakai `useIsPhone`.
- D-334 — Pola "tanpa gulir samping" di sheet dan dialog, karena asersi lebar dokumen tidak menangkap luapan di dalam wadah sheet.
- D-385 — Kasus lebar Browser dengan asersi sama memakai loop K1; asersi kelas dibatasi pada kontrak tata letak tertulis dan penjaga token/kit.
- D-387 — Tiga test `Select` yang membungkus adalah pengecualian dari aturan ellipsis; alasan di [design/04-components/README.md](design/04-components/README.md).
- D-391 — Test policy asisten pada relasi eager-load memakai minimal dua baris, karena Laravel menandai lazy loading terlarang hanya bila satu query memuat lebih dari satu model.
- D-392 — Saran tampilan hasil cek visual memakai harapan kelas yang sah menurut D-385 dan pola K1 tanpa berkas baru (keputusan user).
- D-397 — GitHub Actions menjalankan pemeriksaan penuh dan pengiriman ke staging lewat PR, karena workflow starter kit tidak mencukupi kebutuhan MySQL dan Browser.
- D-398 — Uji konfigurasi mengubah dan memulihkan `$_ENV`, `$_SERVER`, `putenv`, dan font di-host sendiri dengan preload serta pengukuran setelah huruf siap; alasan tidak tertulis di sumber.
- D-400 — CI mengunggah tangkapan layar saat Browser gagal dan laporan junit waktu per test, karena timeout Browser membutuhkan bukti kondisi halaman dan data waktu dibutuhkan untuk membagi suite.
- D-401 — Mac hanya test terkait (maksimal 2 proses) dan suite penuh hanya di GitHub Actions, karena suite penuh membuat Mac 8 GB panas dan Browser mendominasi waktu proses.
- D-402 — Isi halaman diuji Vitest halaman dan Feature `assertInertia`, dan Browser hanya untuk alur kritis, layout terhitung, fokus/keyboard, dan integrasi, karena audit menemukan duplikasi dan test yang salah lapisan.
- D-403 — CI dipecah menjadi `cek`, `php`, tiga shard `browser`, dan `ci`, karena bagian Browser paling berat dan perlu dikerjakan paralel; Pest dipanggil langsung karena artisan menyisipkan `--runner` yang ditolak `--shard`.
- D-404 — Jenis kit diuji lewat `data-variant` dan `data-tone`, dan warna lewat warna terhitung, karena asersi kelas warna mengunci implementasi komponen.
- D-405 — Pola Browser: K1 satu kunjungan per lebar, `tabUntilFocused` dari awal halaman, penantian `*_SETTLED`, tanpa `->screenshot()` tanpa asersi (tangkapan tanpa asersi mencemari artifact CI), build setelah sabotase `.tsx`, warna lewat probe token; satu kasus (Tandai Tidak Hadir) masih dipantau karena penantian dialog belum terbukti sebagai koreksi akar timeout.
- D-414 — Seeder demo boleh di local, testing, dan staging; production tidak punya seeder demo.
- D-433 — Judul tab mengikuti `APP_NAME` (sesuai kode); kelemahan test judul dicatat. Test menjaga cadangan nama pengirim email dan pengguna Slack sama dengan nama aplikasi (lihat [Lingkungan](07-environments.md#env)).
- D-444 — Tanpa izin atau peran 403 dan di luar lingkup 404, sesuai pola Policy yang ada dan praktik OWASP.
- D-463 — Target performa (rekap ≤ 5 detik, pekerjaan rekap ≤ 30 menit, bagian performa TC-31, TC-38) dicatat belum terbukti; `tests/Load` belum ada; target dan jadwal ukur diputuskan user nanti.
- D-470 — Berkas pendukung test yang masih dipakai dipindah ke folder fixture khusus test dan tetap di git, agar batasnya jelas dan data golden tetap terjaga.
- D-471 — `not->toContain` banyak nilai dibuktikan dulu lalu dipecah satu nilai per asersi bila lemah; `withoutVite()` hanya untuk test props dan `component(…, false)` dilepas terpisah; timeout Browser dicari akarnya; test karakterisasi diizinkan untuk refaktor; tanpa rujukan log lokal; aksi massal 1..`MAX_PER_PAGE`; seeder jadwal uji berjalan di local, testing, dan staging; pemetaan test ke berkas sekarang; `*FlowTest` untuk alur dan `*Test` untuk tampilan atau keadaan tanpa ganti nama; test tanpa jumlah tetap agar tidak usang.
- D-473 — Bagian CI ditandai belum diverifikasi (12.4); data contoh seeder lebih dari 5 sesi per hari bila dijalankan ulang di hari lain adalah keterbatasan alat uji (12.16); aturan yang berlaku dipertahankan (12.2); label dugaan diperiksa di pekerjaan terpisah (12.23); uji beban dan keamanan resmi hanya ditunda, sebaiknya sebelum data nyata (12.24).
- D-487 — Satu test Browser milik domain 08 membuktikan Spasi membuka panel pada kotak tanpa `can_drag`, agar keputusan itu terjaga.
- D-508 — Tidak ada migrasi data lama; database development, testing, dan staging diisi ulang dari migrasi dan seeder, dan semua seeder wajib mematuhi aturan sesi, pasien, dan jam buka cabang (D-489, D-491, D-503, D-515), dibuktikan test.
- D-547 — Satu sumber nomor untuk data uji: factory pendaftaran, pasien, dan teks persetujuan memakai penomoran yang sama dengan aplikasi, tanpa angka acak dan tanpa rentang terpisah, dan nilai eksplisit dari test tetap dipakai; menggantikan D-146 dan aturan factory empat digit acak di domain 04 (keputusan user, 10 Des 2026). Alasan: nomor acak factory bentrok acak dengan nomor urut aplikasi di tanggal yang sama (`Duplicate entry 'BK-20261111-0002'`, CI PR #16, TC-03), dan rentang terpisah hanya menggeser kemungkinan bentrok. Aturan factory: [06-testing-konvensi.md](06-testing-konvensi.md) §Factory dan data uji.
- D-548 — Pada test pencarian, setiap nilai yang dapat tercocokkan kata cari dibuat tetap, bukan nilai Faker acak (pengecualian tertulis atas aturan Faker `id_ID`; keputusan user, 10 Des 2026), karena daftar nama Faker `id_ID` memuat kata umum ('Rina', 'Sabrina') dan pencarian memakai LIKE "mengandung", sehingga akun lain ikut tercocokkan dan membuat test gagal acak (CI run `47515957364`, `AdminBranchUserManagementTest`). Aturan: [06-testing-konvensi.md](06-testing-konvensi.md#nilai-tetap-pada-test-pencarian).
- D-949 — Test kebocoran memeriksa satu nilai per asersi: `not->toContain` dengan banyak nilai lulus bila salah satu nilai tidak ada (terbukti di kode Pest dan lewat percobaan), jadi 48 pemanggilan di 19 berkas dipecah tanpa mengurangi nilai yang diperiksa; kalimat pesan yang salah menjadi nilai kedua dipindah menjadi komentar; isi baris audit diperiksa pada baris mentah database karena `toJson()` ikut memuat relasi User; alasan: asersi lama tidak menjaga kebocoran sandi, OTP, token, dan nomor HP. Aturan: [06-testing-konvensi.md](06-testing-konvensi.md#test-kebocoran-satu-nilai-per-asersi).
- DL-08 — Test memakai MySQL khusus testing dan uji konkurensi memakai `Process::pool` dengan skrip pendukung, karena perilaku `FOR UPDATE` harus sama dengan produksi.
- DL-55 — `phpunit.xml` mengunci `DB_CONNECTION` dan `DB_DATABASE` lewat entri `<server>`, karena variabel shell dapat mengalahkan `<env>` dan test dapat mengenai database development.
