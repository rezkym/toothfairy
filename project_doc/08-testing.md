# 08 — Testing Strategy

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; TDD dan penempatan test diperbarui D-36 (7 November 2026) |
| Sumber | PRD §14 (TC-01..TC-54), §13 (NFR), §19 (DoD); D-04 (Pest), D-07 (Pest Browser Testing) |
| Database test | MySQL `toothfairy_poli_gigi_testing` di container `toothfairy-mysql` [DL-08] |

## 0. Alur TDD (wajib) [D-36]

Setiap tiket/microtask mengikuti siklus **merah → hijau → rapikan**:

1. **Merah:** tulis test lebih dulu, sebelum kode fiturnya. Jalankan, pastikan **gagal karena fiturnya belum ada** (bukan karena salah ketik/konfigurasi). Laporkan bahwa test sempat merah.
2. **Hijau:** tulis kode secukupnya sampai test lulus.
3. **Rapikan:** perbaiki struktur kode tanpa mengubah perilaku; test tetap hijau.

Aturan:

- Test ditulis **di tiket yang membuat fiturnya**. Tidak ada test yang dijadwalkan di tiket sebelum fiturnya dibuat. TC yang mencakup beberapa fitur dipecah per bagian, dan tiap bagian ditulis di tiket fiturnya (kolom Test plan menyebut "bagian …").
- **Harapan test berasal dari spesifikasi**, bukan dari kode: PRD (requirement, acceptance criteria, TC), decision log, dan dokumen `project_doc/`. Setiap `it()` menyebut ID sumbernya (§3).
- **Dilarang** mengubah harapan test (nilai, status, pesan, akses) agar cocok dengan kode. Bila test gagal: perbaiki kodenya. Bila spesifikasinya keliru, tidak jelas, atau bertentangan: berhenti dan lapor user; test baru diubah setelah dokumen diperbarui.
- Dilarang menyalin output kode yang sedang berjalan menjadi nilai harapan (snapshot dari perilaku kode) tanpa dicocokkan dengan dokumen.
- Test yang lulus sebelum kode fiturnya ditulis = test yang tidak menguji apa-apa → perbaiki test-nya.
- Jenis test merah per jenis pekerjaan: **migration** → test skema dari tabel `05-backend-schema.md`; **backend** → Feature test (HTTP/Action/Policy); **komponen/hook React** → Vitest + React Testing Library [D-37]; **halaman** → Browser test isi baris `design/06` + Feature `assertInertia` untuk props.
- **Tidak ada pengecualian TDD** [D-37]: komponen dasar tanpa halaman pemakai (mis. `ui/badge` tone, `date-strip`, `usePolling`) diuji lebih dulu dengan Vitest.
- Langkah persiapan alat (memasang paket, konfigurasi) bukan kode fitur dan boleh mendahului test.

## 1. Prinsip

1. **Tidak ada fitur selesai tanpa test** yang membuktikan requirement-nya [PRD §19.1].
2. Test membuktikan perilaku dari luar (HTTP/Action), bukan detail implementasi privat.
3. Setiap aturan bisnis diuji untuk jalur **sukses, gagal, batas (boundary), dan otorisasi**.
4. Test harus deterministik: waktu dibekukan (`$this->travelTo()`), tanpa `sleep`, tanpa ketergantungan urutan test.
5. Hasil test PDF/SRS lama **tidak** dianggap bukti; semua TC dijalankan ulang pada build ini [PRD §14.1].

## 2. Level test

| Level | Alat | Lokasi | Database | Isi |
|---|---|---|---|---|
| Unit | Pest | `tests/Unit/` | tidak perlu | Enum (transisi, kuota), `PhoneNumber`, `FdiTooth`, `ClinicClock`, perhitungan batas terlambat |
| Unit JS (komponen & hook React) | Vitest + React Testing Library + `jsdom` [D-37] | `resources/js/**/*.test.tsx` (di samping file komponennya) | tidak perlu | Varian badge `tone`, `date-strip`, `doctor-chip`, `usePolling`, `freshness-indicator`, komponen lain tanpa server |
| Feature | Pest + `RefreshDatabase` | `tests/Feature/<Modul>/` | MySQL testing (transaksi di-rollback per test) | HTTP endpoint, Policy, Action, validasi, Resource (tidak bocor), notifikasi, command |
| Concurrency | Pest + `DatabaseTruncation` + `Process::pool` | `tests/Concurrency/` | MySQL testing (commit nyata) | Booking paralel, penomoran No. RM paralel |
| Browser (e2e) | Pest Browser Testing (Playwright) | `tests/Browser/` | MySQL testing | Alur kritis ujung-ke-ujung di browser |
| Performa | k6 [D-13] | `tests/Load/` (skrip JS, di luar suite Pest) | lingkungan uji yang dicatat | NFR-04, NFR-06, NFR-08 |
| Manual/UAT | Checklist | `project_doc/uat/` (dibuat tahap I) | data fiktif | PRD §14.3 |

### 2.1 Konfigurasi

- `phpunit.xml`: `DB_CONNECTION=mysql`, `DB_DATABASE=toothfairy_poli_gigi_testing`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `BCRYPT_ROUNDS=4`.
- Konfigurasi bawaan kit yang memakai SQLite in-memory diganti ke MySQL. Hasil VERIFIKASI (MT-T0.4-01, 7 Nov 2026): `phpunit.xml` kit memuat testsuite `Unit` dan `Feature` saja, serta `<env>` `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `DB_URL=""`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `BCRYPT_ROUNDS=4`, `MAIL_MAILER=array` (dan beberapa lainnya). Yang diubah hanya `DB_CONNECTION=mysql`, `DB_DATABASE=toothfairy_poli_gigi_testing`, ditambah testsuite `Concurrency` dan `Browser`; nilai lain sudah sesuai. Host, user, dan password database test diambil dari `.env`.
- Testsuite kosong: PHPUnit 13 berhenti dengan galat `Test directory ".../tests/Concurrency" not found` (exit 2) bila foldernya tidak ada, sehingga `tests/Concurrency/.gitkeep` dan `tests/Browser/.gitkeep` dibuat. Selama folder masih kosong, `php artisan test` tetap hijau (exit 0); `php artisan test --testsuite=Concurrency` atau `--testsuite=Browser` menampilkan "No tests found." dengan exit 1; `./vendor/bin/pest tests/Browser` menampilkan "No tests found." dengan exit 0.
- Pengaman database test [DL-55]: nilai `<env>` di `phpunit.xml` kalah oleh variabel yang sudah di-export di shell (Laravel membaca `$_SERVER` lebih dulu; atribut `force="true"` tidak menolong). Karena itu `phpunit.xml` juga memuat `<server name="DB_CONNECTION" value="mysql"/>` dan `<server name="DB_DATABASE" value="toothfairy_poli_gigi_testing"/>`. Dicek 7 Nov 2026: dengan `DB_DATABASE=toothfairy_poli_gigi` di-export di shell, test tetap memakai `toothfairy_poli_gigi_testing` (sebelum baris `<server>` ditambahkan, test membaca `toothfairy_poli_gigi`).
- Vitest [D-37]. Hasil VERIFIKASI (MT-T0.4-03, 7 Nov 2026): Vite+ kit (`vite-plus` 1.4.0) sudah membawa Vitest 5.0.5 sebagai dependensinya; `vp test` menjalankan Vitest bawaan itu dan API test diimpor dari `vite-plus/test` (dokumentasi Vite+ `node_modules/vite-plus/docs/guide/test.md`). Karena itu `vitest` **tidak** dipasang terpisah; yang dipasang sebagai paket dev hanya `@testing-library/react` 16.3.3 dan `jsdom` 31.0.0. `@testing-library/dom` (peer dependency `@testing-library/react`) sudah ada di pohon paket lewat `vite-plus`, jadi tidak ditambahkan ke `package.json`.
  - Konfigurasi di blok `test` pada `vite.config.ts` (Vite+ tidak menganjurkan `vitest.config.ts`): `environment: 'jsdom'`, `include: ['resources/js/**/*.test.tsx']`. `include` dibatasi karena tanpa itu Vitest ikut menjalankan file contoh di `vendor/pestphp/pest-plugin-browser/tests-examples/`.
  - Script `package.json`: `"test": "vp test"`, dijalankan dengan `npm run test` (sekali jalan, tidak masuk mode watch).
  - Tanpa `globals`, cleanup React Testing Library tidak berjalan otomatis; panggil `cleanup()` di `afterEach` (contoh: `resources/js/components/ui/button.test.tsx`).
  - `resources/js/components/ui/*` dikecualikan dari lint dan format `vp check` oleh konfigurasi kit, jadi file test di folder itu tidak ikut diperiksa `vp check` (tetap diperiksa `tsc`).
- `tests/Pest.php`: `pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Browser');` folder `Concurrency` memakai `DatabaseTruncation`. `RoleAndPermissionSeeder` di-seed lewat properti `protected $seeder` di `tests/TestCase.php` (cara resmi Laravel): sekali per proses lewat `migrate:fresh --seeder` untuk `RefreshDatabase`, dan setelah tiap pengosongan tabel untuk `DatabaseTruncation`. Tidak ada lagi `beforeEach` global untuk seed [D-111].
- Integrasi WhatsApp di test memakai `Http::fake()` untuk `WHATSAPP_SERVICE_URL`; tidak ada pesan WhatsApp sungguhan.
- Pest Browser butuh Playwright. Hasil VERIFIKASI (MT-T0.4-02, 7 Nov 2026) dari dokumentasi resmi <https://pestphp.com/docs/browser-testing> bagian "Getting Started":
  ```bash
  composer require pestphp/pest-plugin-browser --dev
  npm install playwright@latest
  npx playwright install
  ```
  Terpasang: `pestphp/pest-plugin-browser` v5.2.0 (`require-dev`, `^5.2`), `playwright` 1.65.0. Perintah npm resmi tanpa `-D`, jadi `playwright` tercatat di `dependencies` (bukan `devDependencies`) di `package.json`. `npx playwright install` mengunduh browser ke cache Playwright di mesin (di luar repo); wajib dijalankan sekali per mesin. Perintah ini mengunduh Chromium, Chromium headless shell, Firefox, WebKit, dan FFmpeg; bila koneksi putus di tengah, jalankan ulang perintah yang sama (yang sudah terunduh dilewati).
  - Pest inti sudah punya fungsi `visit()` sebagai stub: bila plugin belum terpasang, fungsi itu menampilkan petunjuk instal lalu berhenti — jadi keberadaan `visit()` bukan tanda plugin sudah ada.
  - Dokumentasi resmi juga meminta `tests/Browser/Screenshots` dan `tests/Browser/Traces` ditambahkan ke `.gitignore`; sudah ditambahkan [D-43].

### 2.2 Test konkurensi (nyata, bukan simulasi)

Request paralel tidak bisa dibuktikan di dalam satu proses PHP. Pola yang dipakai:
1. Test menyiapkan data dan **commit** (karena `DatabaseTruncation`, bukan transaksi).
2. `Process::pool` menjalankan N proses `php tests/Support/<skrip>.php ...`; skrip ini mem-bootstrap Laravel (env testing) dan memanggil Action yang sama dengan controller.
3. Test menghitung hasil di database (mis. nomor unik, tanpa duplikat, pemakaian kode/assignment hanya sekali).
Skrip pendukung hanya ada di `tests/Support/` (tidak ikut kode produksi).

Isi saat ini (dicek 10 Nov 2026):

| Test (`tests/Concurrency/`) | Skrip pendukung (`tests/Support/`) | Bukti |
|---|---|---|
| `ParallelMedicalRecordNumberTest.php` | `create-patient.php` | TC-49: sepuluh No. RM paralel tanpa ganda |
| `ParallelAssistantInviteTest.php` | `accept-assistant-invite.php` | TC-12, D-23, D-83: penerimaan undangan paralel hanya memakai satu kode atau satu assignment sekali |
| `ParallelBookingTest.php` | `attempt-booking.php <sessionId> <patientId>` | TC-17/18, BOOK-03/04: 64 proses ke satu slot tersisa dan dua proses pasien sama masing-masing hanya menerima satu booking; jumlah aktif, event, versi sesi dan pesan penolakan diperiksa |

Skrip booking mengambil owner dari relasi `Patient::accountUser`, menerima jam test beku melalui stdin, dan mencetak JSON `{database, accepted, errors}` mengikuti pola skrip undangan/No. RM. Hanya `ValidationException` dengan key booking yang menjadi penolakan; exception lain menyebabkan exit 1. Pesan penolakan diverifikasi persis kontrak 03 §2.2 sehingga kegagalan setup tidak dihitung sebagai penolakan booking yang sah. Test Concurrency mengharuskan nama database persis `toothfairy_poli_gigi_testing` sehingga **tidak boleh** dijalankan dengan `--parallel` (§6) [D-110].

### 2.3 Factory & data

- Setiap model punya factory dengan state bermakna: `AppointmentFactory::pendingApproval()`, `->registered()`, `->late()`; `AppointmentSessionFactory::running()`, `->finished()`, `->withCapacity(1)`; `UserFactory::temporaryAccount()`, `->patientWithSelfProfile()` (dibuat di T1.5), `->doctor()`, `->assistantOf($doctor, $branch)`.
- Data **fiktif** saja (Faker locale `id_ID`).
- Tidak ada ID hardcode; tidak bergantung seeder kecuali `RoleAndPermissionSeeder`, yang sudah terisi sebelum test berjalan (§2.1) — test tidak perlu menyeed sendiri [D-111]. (`ToothConditionSeeder` belum ada di kode; bila dibuat, tiketnya yang menentukan cara seed-nya.)
- Seeding sekali per proses [D-111]: data role/izin dibuat di luar transaksi test sehingga tetap ada setelah rollback tiap test. Test yang memeriksa isi seeder itu sendiri (`Feature/Database/RoleAndPermissionSeederTest.php`) mengosongkan tabel role/izin dulu dengan `DELETE` (bukan `TRUNCATE`, yang commit implisit di MySQL) di dalam transaksi test, agar tetap merah bila seeder rusak.
- Catatan Faker: `Faker\Generator::__destruct()` memanggil `mt_srand()` tanpa argumen sehingga *garbage collector* yang kebetulan jalan sesudah `fake()->seed(n)` mengacak urutan. Test yang bergantung pada urutan seed Faker (`DemoDataSeederTest` NFR-18) memanggil `gc_collect_cycles()` di awal test.

Kontrak factory dokter [D-74, MT-T2.1-01]: `User::factory()->doctor()->create()` memberi role `doctor` dan tepat satu profil `Doctor`, tanpa cabang atau persetujuan otomatis; dapat digabung dengan `temporaryAccount()` dan `withCurrentConsent()`. `DoctorFactory` menghasilkan profil valid dengan user ber-role `doctor` tanpa profil ganda, `speciality = null`, `late_after_minutes = null`, `is_active = true`; `DoctorBranchFactory` menghasilkan pasangan dokter/cabang valid dengan `is_active = true`. Test skema, constraint, relasi dan factory ada di `tests/Feature/Database/DoctorsSchemaTest.php` dan `DoctorBranchesSchemaTest.php`. Callback factory mengikuti [dokumentasi resmi Laravel 13](https://laravel.com/docs/13.x/eloquent-factories#factory-callbacks).

**Hasil verifikasi MT-T2.1-01 (8 Nov 2026):** dua file test tersebut ditulis sebelum implementasi; perintah `php artisan test tests/Feature/Database/DoctorsSchemaTest.php tests/Feature/Database/DoctorBranchesSchemaTest.php` sempat merah (exit 2; 26 test, 0 lulus, 6 kegagalan assertion dan 20 error karena tabel/model/state belum tersedia), lalu hijau (26/26, 108 assertion). Log merah/hijau lokal tersimpan di `storage/logs/mt-t2-1-01-{red,green}.log` (diabaikan git). Skema kolom, null/default, unique, indeks FK dan restrict delete cocok dengan schema §1/§3.4/§3.5; relasi dan factory sesuai D-74. Tidak ada enum pada kedua tabel ini.

**F2 MT-T2.1-01:** `vendor/bin/pint --test` lulus; `vendor/bin/phpstan analyse --memory-limit=1G` lulus (0 error); `php artisan test` lulus **997/997, 4.059 assertion**; `npm run check` lulus (69 file format, 62 file lint tanpa warning); `npm run types:check` lulus; `npm run test` lulus **64/64 pada 11 file**. Pemeriksaan service WhatsApp tidak berlaku karena service tidak disentuh. Setelah semuanya hijau, target MySQL development `toothfairy_poli_gigi` diverifikasi dan `php artisan migrate:fresh` dijalankan sesuai pengecualian tertulis microtask: exit 0, seluruh 17 migration `DONE`, termasuk `2026_11_08_052239_create_doctors_table` dan `2026_11_08_052240_create_doctor_branches_table`. Pest/PHPStan memerlukan akses port lokal di luar sandbox; hambatan sandbox diselesaikan lewat eskalasi, tanpa mengubah perintah pemeriksaan.

Kontrak factory dan model asisten [D-75, MT-T2.1-02]: `User::factory()->assistantOf($doctor, $branch)->create()` memberi role `assistant` dan satu assignment `Active` dengan `configured_at = now()`, undangan/`revoked_at` null; tanpa consent, jadwal, toleransi atau pasangan `doctor_branches` otomatis. Dapat digabung dengan `temporaryAccount()` dan `withCurrentConsent()`. `DoctorAssistantAssignmentFactory` biasa menghasilkan `PendingConfiguration` tanpa undangan/tanggal konfigurasi/pencabutan; `DoctorAssistantInviteFactory` memakai dokter pemilik sebagai pembuat, hash SHA-256 acak, masa berlaku dan `max_uses` dari config; `MedicalEditDelegationFactory` memakai field diagnosis, berlaku sampai besok, tanpa assignment otomatis. Factory assignment/delegasi memberi role `assistant` kepada user terkait. Relasi `BelongsTo`: invite `doctor()/branch()/createdByUser()`, assignment `doctor()/assistantUser()/branch()/invite()`, delegasi `doctor()/assistantUser()/branch()`; tanpa relasi invers. Model cast status ke enum, tanggal ke datetime, `can_manage_visibility` ke boolean, `allowed_fields` ke array. Validasi isi `allowed_fields` (enum, tanpa `internal_note`, kosong hanya bila izin tampilan) dan masa depan `valid_until` tetap FormRequest + Action T6.3 [D-75], belum dibuat pada microtask model ini.

**Hasil verifikasi MT-T2.1-02 (8 Nov 2026):** `tests/Feature/Database/DoctorAssistantInvitesSchemaTest.php`, `DoctorAssistantAssignmentsSchemaTest.php`, dan `MedicalEditDelegationsSchemaTest.php` ditulis sebelum implementasi. Perintah `php artisan test tests/Feature/Database/DoctorAssistantInvitesSchemaTest.php tests/Feature/Database/DoctorAssistantAssignmentsSchemaTest.php tests/Feature/Database/MedicalEditDelegationsSchemaTest.php` sempat merah (exit 2; 53 test, 0 lulus, 16 kegagalan assertion dan 37 error karena tabel/model/state belum tersedia), lalu hijau (exit 0; 53/53, 168 assertion). Log lokal `storage/logs/mt-t2-1-02-{red,green}.log` diabaikan git. Skema kolom/null/default, unique, index, FK restrict, cast enum/tanggal/JSON/boolean, relasi dan factory cocok dengan schema §3.6/§3.7/§4.8.4 serta D-75. Koreksi test disetujui orchestrator: tiga default string metadata tanpa petik SQL tambahan (nilai bisnis tetap), serta pembuat undangan valid pada fixture FK agar penolakan berasal dari constraint database (harapan tetap `QueryException`). Dua nama index eksplisit yang pendek dicatat di schema untuk memenuhi batas identifier MySQL, tanpa mengubah kolom index. PHPStan lulus tanpa suppression setelah lookup dokter pada factory memakai `whereKey()->firstOrFail()` agar tipe hasil selalu satu model.

**F2 MT-T2.1-02:** `vendor/bin/pint --test` lulus; `vendor/bin/phpstan analyse --memory-limit=1G` lulus (0 error); `php artisan test` lulus **1.050/1.050, 4.227 assertion** (log lokal `storage/logs/mt-t2-1-02-f2-pest.log`); `npm run check` lulus (69 file format, 62 file lint tanpa warning); `npm run types:check` lulus; `npm run test` lulus **64/64 pada 11 file**. Pemeriksaan service WhatsApp tidak berlaku karena service tidak disentuh. Setelah semua hijau, koneksi MySQL development `toothfairy_poli_gigi` diverifikasi dan `php artisan migrate:fresh` dijalankan sesuai pengecualian microtask: exit 0, seluruh 20 migration `DONE`, termasuk tiga migration baru `2026_11_08_063000_create_doctor_assistant_invites_table`, `2026_11_08_063001_create_doctor_assistant_assignments_table`, dan `2026_11_08_063002_create_medical_edit_delegations_table`. Pest/PHPStan memerlukan eskalasi akses port lokal karena sandbox; tidak ada perubahan perintah F2 atau suppression. Validasi delegasi di T6.3 tetap pekerjaan tiket berikutnya sesuai D-75; tidak ada perubahan kontrak skema di luar nama index eksplisit yang disetujui.

### 2.4 Admin cabang — MT-T2.2-01 bagian A [D-76]

`tests/Feature/Admin/BranchManagementTest.php` menguji kontrak GET/POST/PATCH, props `admin/branches` melalui Resource whitelist, daftar kosong dan urutan aktif/nonaktif, default dan batas schema, validasi IANA, PATCH parsial, aktivasi/nonaktif, penolakan field sisipan, pesan Indonesia dan flash `page.flash.toast`, akses tamu/empat role bawaan, admin berizin eksplisit, Superadmin tanpa permission (tanpa bypass), serta gerbang password dan consent. Action diuji untuk whitelist dan `Clinic::sole()` (nol/lebih dari satu klinik tidak dipilih diam-diam). Dataset `route cabang admin berparameter` di `tests/Feature/Access/IdorTest.php` menambah TC-36 untuk PATCH cabang: akun tanpa izin mendapat 403 tanpa perubahan saat ID diganti; admin berizin mendapat 404 untuk ID tidak ditemukan.

**Bukti TDD (8 Nov 2026):** sebelum implementasi, `php artisan test tests/Feature/Admin/BranchManagementTest.php tests/Feature/Access/IdorTest.php` merah, exit 2: 57 test, 3 test lama lulus, 51 kegagalan assertion dan 3 error (route/Action belum tersedia); contoh `Expected response status code [200] but received 404`, `Route [admin.branches.update] not defined`, `Target class [App\Actions\Admin\CreateBranch] does not exist`. Sesudah implementasi hijau, exit 0: **57/57, 334 assertion**. Log lokal `storage/logs/mt-t2-2-01-a-{red,green}.log` diabaikan git. Koreksi fixture tanpa mengubah harapan: snapshot data awal diambil sesudah `refresh()` agar representasi raw MySQL (boolean/integer dan urutan atribut) konsisten; fixture consent mengakses model `Consent` yang tersedia. Percobaan pertama terhalang sandbox (`Operation not permitted` saat koneksi MySQL/port Pest); pengulangan memakai eskalasi, bukan dihitung sebagai bukti merah fitur.

**F2 bagian A (8 Nov 2026):** `vendor/bin/pint --test` lulus (`result: passed`); `vendor/bin/phpstan analyse --memory-limit=1G` lulus (0 error); `php artisan test` lulus **1.104/1.104, 4.542 assertion**, exit 0, 419.650 ms (log lokal `storage/logs/mt-t2-2-01-a-f2-pest.log`); `npm run check` lulus (69 file format, 62 file lint, tanpa warning); `npm run types:check` lulus; `npm run test` lulus **64/64 pada 11 file**. Pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh. Pint sempat menemukan urutan import pada dataset IDOR baru, diperbaiki lalu pemeriksaan ulang lulus. Tidak menjalankan perintah DB manual, menambah paket, mengubah file halaman/Browser, atau mengubah schema/enum. Hasil route list: tepat tiga route cabang (GET/HEAD, POST, PATCH), semuanya `web` + `auth`.

**Batas bagian A:** belum membuat halaman/Browser test; hanya test halaman cabang sementara memakai `withoutVite()` dan `component('admin/branches', false)`. Bagian B wajib mengembalikan pemeriksaan file/aset, membuat UI/Browser test, dan memeriksa 390/768/1440, kontras serta fokus. Kontrak route, props, input, error dan toast dicatat di `03-system-design.md` §2.2; keputusan D-76 di decision log. Tidak ada perubahan schema/enum atau `[VERIFIKASI]` baru yang tertunda pada backend.

**Bagian B (halaman `admin/branches`, 8 Nov 2026) [D-77]:** `tests/Browser/BranchManagementFlowTest.php` (h1/judul, tombol utama, kolom tabel, badge Aktif/Nonaktif, state kosong, sheet tambah/ubah, toast bernama cabang, zona waktu WIB/WITA/WIT dan nilai di luar tiga pilihan, galat di bawah field + `aria-describedby` + fokus, kotak centang aktif, keyboard/Esc/fokus kembali, 390/768/1440 tanpa scroll horizontal + target sentuh, daftar dua baris di ponsel, grup sidebar Administrasi per role/izin) dan tiga kasus Vitest di `resources/js/components/app-sidebar.test.tsx` ditulis sebelum halaman. `withoutVite()` dan argumen `false` pada `component('admin/branches', false)` dihapus dari `tests/Feature/Admin/BranchManagementTest.php`; assertion lain tetap. **Bukti merah:** `php artisan test tests/Feature/Admin/BranchManagementTest.php tests/Browser/BranchManagementFlowTest.php` → 75 test, 51 lulus, **24 gagal** (contoh: `Unable to locate file in Vite manifest: resources/js/pages/admin/branches.tsx`, `Not a valid Inertia response`, timeout tombol "Tambah cabang"/menu Cabang tidak ada); `npm run test` → 2 gagal dari 67. Log lokal `storage/logs/mt-t2-2-01-b-red.log`. **Hijau:** 75/75, 489 assertion (`storage/logs/mt-t2-2-01-b-green2.log`). Dua koreksi selector test tanpa mengubah harapan: Pest menganggap selector tanpa `#.[` sebagai teks, sehingga `main table thead` diganti `[data-test="branch-table"] thead`; opsi zona waktu diklik lewat `[role="option"]:has-text(...)` karena Radix punya `<option>` tersembunyi berduplikat di dalam form.

**F2 bagian B:** `vendor/bin/pint --test` lulus; `vendor/bin/phpstan analyse --memory-limit=1G` lulus (0 error); `php artisan test` lulus **1.127/1.127, 4.721 assertion** (`storage/logs/mt-t2-2-01-b-f2-pest.log`); `npm run check` lulus (72 file format, 65 file lint tanpa warning); `npm run types:check` lulus; `npm run test` lulus **67/67 pada 11 file**; `npm run build` sukses. Pemeriksaan WhatsApp tidak berlaku. `grep dark: resources/js` kosong; tanpa hex/ukuran piksel mentah di file baru.

## 3. Konvensi penulisan

```php
// tests/Feature/Appointments/CreateOnlineAppointmentTest.php
it('BOOK-04: menolak pendaftaran ketika kuota sesi sudah penuh', function () {
    $session = AppointmentSession::factory()->withCapacity(1)->create();
    Appointment::factory()->registered()->for($session, 'session')->create();
    $owner = User::factory()->patientWithSelfProfile()->create();

    $response = $this->actingAs($owner)->post(route('patient.appointments.store'), [
        'patient_id' => $owner->patients->first()->id,
        'appointment_session_id' => $session->id,
    ]);

    $response->assertSessionHasErrors('appointment_session_id');
    expect($session->appointments()->consumingCapacity()->count())->toBe(1);
});
```

- Satu file test per Action/fitur; nama file `<NamaFitur>Test.php`.
- Deskripsi `it()` bahasa Indonesia, diawali ID requirement/TC bila ada.
- Assertion terhadap **database dan response**, bukan hanya status code.
- Test otorisasi memakai dataset Pest untuk role/scope berbeda (`->with([...])`).

### Agar test tidak membengkak [D-111]

Latar: evaluasi menemukan biaya tetap ±0,29 dtk per test Feature dan 64% kasus berasal dari dataset yang disalin antarfile. Aturan:

1. **Browser hanya untuk** alur ujung-ke-ujung, tampilan terhitung (ukuran, warna, scroll), keyboard/fokus, dan integrasi yang tidak bisa dibuktikan oleh Feature atau Vitest. Hal yang cukup dibuktikan Feature (status, data, otorisasi) atau Vitest (komponen) tidak diulang di Browser.
2. **Pemeriksaan 390/768/1440 per halaman memakai pola K1:** satu `it()` (tanpa dataset lebar), halaman/fixture dibuat sekali, tiap lebar berurutan `resize(lebar, tinggi)` + `refresh()` lalu seluruh assertion, setiap `expect` menyebut lebar di pesan (`"lebar {$width}"`). State yang terbawa antarlebar (data DB, limiter, dialog/sheet, galat form) dikembalikan atau halaman dibuka ulang. Contoh: `tests/Browser/ResponsiveLayoutTest.php`, `ButtonOutlineTest.php`.
3. **Daftar nilai yang disebut dokumen satu per satu** (token warna, nomor gigi, role) boleh berupa dataset di **Unit** (murah). Di **Browser** diperiksa dalam satu kunjungan: kumpulkan selisih per nama lalu satu `expect(...)->toBe([])` (contoh: `DesignTokenTest`, 45 token).
4. **Gerbang lintas modul** (password sementara, consent, tamu, role/scope) cukup satu kasus per endpoint; matriks lengkapnya di satu file utama: password sementara `Feature/Auth/TemporaryPasswordGateTest.php`, consent `Feature/Consents/ConsentTextVersionTest.php`, role/scope `Feature/Access/IdorTest.php`, `PracticeScopeTest.php`, dan `DoctorWithoutAssistantTest.php`. Kasus tamu tidak punya file utama (satu per endpoint di modulnya).
5. **Jangan menulis test yang sama di dua level** (Unit/Feature/Browser/Vitest) tanpa alasan tertulis di komentar atau di tiket.
6. **Tanpa jeda tetap:** pakai assertion Pest Browser yang diulang otomatis (`assertScript`, `assertSee`, dst.), bukan `->wait()`, kecuali alasannya ditulis di komentar (mis. menunggu animasi sheet yang belum punya kondisi selesai).
7. **Setiap `it()` menyebut ID sumber** (TC/requirement/D-xx), seperti konvensi di atas.
8. **Pemeriksaan cincin fokus di Browser** memakai helper bersama `activeElementFocusRing()` + `DESIGN_FOCUS_RING` di `tests/Pest.php` lewat `$page->assertScript(...)` (diulang otomatis sampai nilai akhir), bukan helper per file [D-114].

Bila ragu apakah sebuah test boleh digabung atau dihapus: anggap **wajib dipertahankan**. Test skema per migration, TC PRD, §5, §5A, dan Concurrency tidak dikurangi.

## 4. Pemetaan TC PRD → test

### MT-T4.5-01 — Pendaftaran petugas dan sesi alternatif (11 Nov 2026, D-126)

- Harapan dari PRD §5.2/BOOK-02/03/04/05/12/18, TC-10/45/54, schema §4.4/§4.5/§5.1/§5.2, D-115/116/120/126. Feature baru `tests/Feature/Appointments/CreateStaffAppointmentTest.php` (41 kasus): Registered/Offline langsung, pembuat/pemberi persetujuan/waktu/referensi/antrean/event/versi, offline dan keluarga akun lain, kuota gabungan online/petugas, tujuh status pemakai kuota, nomor max termasuk pembatalan tanpa mengikuti sort_order, urutan validasi, model lama/ID hilang, horizon WIB/WIT/akhir bulan, sesi berjalan, alternatif sesudah sesi diminta/dokter-cabang sama/Open/horizon/kuota/tanpa duplikat/urutan/batas config 5 dan 2/daftar kosong/tanpa tulisan, permission/scope pasangan tepat/nonaktif/pencabutan/pengecualian Superadmin, SELECT pertama lock sesi, rollback event/versi/referensi dan retry, **tanpa notifikasi**.
- **Merah:** `php artisan test tests/Feature/Appointments/CreateStaffAppointmentTest.php` → exit **2**, `{"tool":"pest","result":"failed","tests":41,"passed":0,"assertions":11,"failed":11,"errors":30,"duration_ms":2769}`, contoh **Target class [App\Actions\Appointments\CreateStaffAppointment] does not exist.** Policy belum ada membuat skenario scope turut merah. Log `storage/logs/mt-t4-5-01-red.log`. Percobaan sandbox terhalang MySQL/port Pest; diulang dengan eskalasi. Fixture awal bentrok unique `(doctor_id, starts_at)` dibetulkan memakai jam berbeda sebelum kode ditulis, tanpa mengganti harapan bisnis; bukti merah ini setelah koreksi fixture.
- **Hijau/regresi:** `php artisan test tests/Feature/Appointments/CreateStaffAppointmentTest.php tests/Feature/Appointments/CreateOnlineAppointmentTest.php tests/Feature/Appointments/ApproveAppointmentTest.php` → exit **0**, `{"tool":"pest","result":"passed","tests":114,"passed":114,"assertions":697,"duration_ms":6656}` (`storage/logs/mt-t4-5-01-green.log`). Tidak ada perubahan harapan test lama. PHPStan awal port EPERM diulang dengan eskalasi; satu tipe callback withCount diperjelas memakai method privat berparameter `Builder<Appointment>` seperti pola AppointmentSession yang sudah ada, tanpa suppression/baseline/perubahan perilaku.
- **VERIFIKASI:** `config('clinic.alternative_sessions_max')` sudah tersedia **5**, tidak diubah; memakai scope `consumingCapacity`, `canOperatePractice`, `GenerateAppointmentReference`, `RecordAppointmentEvent`. Kontrak untuk MT-T4.5-03/04 di 03 §2.2/§5.1, keputusan D-126: alternatif melalui subtype ValidationException dan koleksi model internal, tanpa notifikasi. Docker MySQL healthy. Tidak ada penanda verifikasi microtask ini yang tersisa, schema/enum/route/UI/pasien baru/paket/DB artisan manual atau perubahan teks/config.
- **F2 akhir, semuanya exit 0:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test --parallel --testsuite=Unit,Feature,Browser` → `{"tool":"pest","result":"passed","tests":2190,"passed":2190,"assertions":14615,"duration_ms":82352}`; `php artisan test --testsuite=Concurrency` → `{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":426,"duration_ms":7324}`; `npm run check` → 132 file format/125 file lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → **257/257 passed, 27 file**. Dua pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh. Log lokal diabaikan git `storage/logs/mt-t4-5-01-{red,green,pint,phpstan,f2-parallel,f2-concurrency,check,types,vitest}.log`.
- **Review F3 sendiri:** 11 file sesuai izin D-126, lock sesi sebagai SELECT pertama, scope/Policy setelah lock, guard/horizon/penomoran bersama tanpa perubahan harapan test lama, kuota/pasien duplikat/alternatif disaring sebelum batas, data alternatif tanpa identitas pasien, event/nomor referensi/versi atomik, dan tidak ada notifikasi diperiksa; `git diff --check` bersih. Branch `feat/t4-5-walk-in-petugas` dari staging `1e9add7`, commit atas identitas user lalu merge --no-ff staging sesuai D-35, branch dipertahankan. Usulan atau penyimpangan: **tidak ada**; tidak ada subagent/DB manual/push/perubahan riwayat. Pembuatan pasien/akun, controller dan UI tetap MT-T4.5-02/03/04.

### MT-T4.4-01 — Pembatalan otomatis akhir sesi (11 Nov 2026, D-125)

- Sumber harapan: BOOK-16, TC-42, schema §4.4/§5.1, D-48/103/115/120/125. Feature baru `tests/Feature/Appointments/CancelUndecidedAppointmentsTest.php`: aktor sistem/alasan/waktu/event, kuota kembali, status lain tetap, sesi berjalan/mendatang, tepat ends_at dan UTC, semua state serta praktik nonaktif, idempotensi, versi per appointment/batch lintas sesi, keluarga satu akun/pemilik terkini/offline, immutable payload/penerima, commit terluar/rollback luar/rollback batch, lock sesi sebagai SELECT pertama transaksi, cek ulang waktu/pending, command jumlah 0/3 serta eksekusi nyata pada test, cron tiap menit dan schedule:list tanpa menjalankan Action.
- **Merah:** `php artisan test tests/Feature/Appointments/CancelUndecidedAppointmentsTest.php` → exit 2, **32 test, 0 passed, 3 failed, 29 errors, 11 assertion**, contoh “Target class [App\Actions\Appointments\CancelUndecidedAppointments] does not exist.” serta jadwal belum terdaftar. Log `storage/logs/mt-t4-4-01-red.log`. Percobaan sandbox terhalang MySQL/port Pest; bukti ini sesudah eskalasi, sebelum kode fitur.
- **Hijau:** perintah sama → exit 0, **32/32 passed, 180 assertion** (`storage/logs/mt-t4-4-01-green.log`). Run pertama implementasi 31/32: fixture Carbon +07 langsung disimpan Eloquent tanpa konversi UTC; dibetulkan **hanya penyiapan data** ke `ClinicClock::toUtc`, sesuai code style B13, harapan pembatalan tepat ends_at tetap. Penyiapan test immutable menangkap nomor referensi sebelum model dimutasi agar pembanding tetap nilai sebelum commit; tidak ada harapan bisnis/test lama yang diubah.
- **Hasil VERIFIKASI:** `php artisan schedule:list` exit 0 memuat `* * * * * php artisan app:cancel-undecided-appointments` (log `storage/logs/mt-t4-4-01-schedule.log`), tanpa menjalankan pembatalan ke development. MySQL healthy. Kontrak/rencana di 03 §2.2/§9 dan D-125; tidak ada perubahan schema/enum/route/paket/UI, penanda verifikasi microtask ini yang tertunda, atau DB artisan manual.


- **F2 akhir, semua exit 0:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test --parallel --testsuite=Unit,Feature,Browser` → `{"tool":"pest","result":"passed","tests":2149,"passed":2149,"assertions":14387,"duration_ms":78130}`; `php artisan test --testsuite=Concurrency` → `{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":426,"duration_ms":7405}`; `npm run check` → 132 file format/125 file lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → **257/257 passed, 27 file**. PHPStan awal terhalang port EPERM, schedule:list awal terhalang cache database; keduanya diulang dengan eskalasi dan lulus tanpa perubahan konfigurasi. Service WhatsApp tidak disentuh sehingga dua pemeriksaannya tidak berlaku. Log lokal diabaikan git: `storage/logs/mt-t4-4-01-{red,green,phpstan,f2-parallel,f2-concurrency,check,types,vitest,schedule}.log`.
- **Review F3 sendiri:** sembilan file dalam izin D-125, transaksi/kunci sesi sebelum pembacaan appointment, UTC/batas inklusif, enum/status kuota satu sumber, event atomik dan versi per appointment, eager loading, callback terluar/penerima immutable, command tipis/idempoten, whitelist tanpa klinis, scheduler tepat diperiksa. `git diff --check` bersih; tanpa subagent, suppression/skip, perubahan harapan test lama, paket baru, DB manual, push atau perubahan riwayat. Branch `feat/t4-4-batal-otomatis` dibuat dari staging `2b86d1c`; commit identitas user lalu merge no-ff staging sesuai D-35, branch dipertahankan. Usulan atau penyimpangan: **tidak ada**.

### MT-T4.3-03 bagian B — Halaman `staff/dashboard` (alert pengingat) + pengalihan `/dashboard` (11 Nov 2026, D-124)

- Sumber harapan: BOOK-17, design/06 §4 baris `staff/dashboard` butir (1), design/03 §2.1/§5, design/04 §4, design/07 §5, D-114, D-123/D-124 (03 §2.2 kontrak bagian B).
- **Test-first:** Feature baru `tests/Feature/Appointments/DashboardEntryTest.php` (7 kasus: dokter/asisten/superadmin berizin → redirect `staff.dashboard`; pasien/admin → kit `dashboard`; pengalihan mengikuti izin bukan nama role; tamu → login dan `/staff/dashboard` 403 tanpa izin); Browser baru `tests/Browser/StaffDashboardTest.php` (5 kasus: pengalihan + judul/h1 + menu Dashboard aktif, alert warning + "Tinjau" menuju `/staff/approvals`, N = 0 tanpa alert/placeholder, keyboard D-114 Tab → "Tinjau" + cincin fokus + Enter, K1 390/768/1440 tanpa scroll horizontal, tinggi tombol ≥44px ponsel/≥40px lain); Vitest 4 kasus baru di `resources/js/components/app-sidebar.test.tsx` (href Dashboard `/staff/dashboard` untuk izin `appointments.manage`, `/dashboard` untuk lainnya). `DashboardPendingApprovalsTest` dilepas dari `withoutVite()` + `component('staff/dashboard', false)`; assertion lain tidak berubah.
- **Merah sebelum implementasi:** Pest Feature dua file → **36 test: 15 passed, 21 failed** (3 pengalihan `received 200`; 18 `Not a valid Inertia response` karena halaman belum ada; log `storage/logs/mt-t4-3-03-b/red-pest-feature.txt`). Browser baru → **5 test: 0 passed, 5 failed** (h1/alert tidak ada; `red-browser.log`). Vitest sidebar → **3 failed | 30 passed** (`red-vitest.log`).
- **Harapan test lama yang berubah (kontrak D-123/D-124, hanya URL; isi pemeriksaan flash/akses/status tetap):**
  1. `tests/Feature/Appointments/RejectAppointmentTest.php` baris 34, "BOOK-14/15, TC-41: alasan tersimpan dan penolakan mengembalikan kuota tepat satu kali": `GET route('dashboard')` + `hasFlash('toast', …)` → `GET route('staff.dashboard')` + `hasFlash` yang sama.
  2. `tests/Feature/Appointments/ApproveAppointmentTest.php` baris 70, "BOOK-14/15, TC-41: persetujuan memakai max nomor sesi …": `GET route('dashboard')` → `GET route('staff.dashboard')`, `hasFlash` sama.
  3. `tests/Feature/Schedules/DoctorLateToleranceTest.php` baris 34, "TC-14, SCHED-14, Q42: asisten A mengisi 15 dan B mengganti 30 …": `GET '/dashboard'` → `GET '/staff/dashboard'`, `hasFlash` sama.
  4. Sama, baris 108, "D-85: menyimpan nilai sama tetap sukses tanpa perubahan timestamp atau audit": `GET '/dashboard'` → `GET '/staff/dashboard'`, `hasFlash` sama.
  5. `tests/Feature/Assistants/AssignmentOnboardingTest.php` baris 107, "TC-13, D-92: konfigurasi baru lengkap mengaktifkan assignment …": `GET route('dashboard')` → `GET route('staff.dashboard')`, `hasFlash` sama.
  6. Sama, baris 316 (dua dataset `doctor`, `superadmin`), "ACCESS-05, D-92: peran dokter atau Superadmin tidak dikunci gerbang onboarding": `GET route('dashboard')->assertOk()` (kini 302) → `GET route('staff.dashboard')->assertOk()`.
  7. `tests/Browser/AssignmentOnboardingFlowTest.php` baris 293, "TC-13, ACCESS-05, D-92/D-94: selesai dengan jadwal baru … pindah ke dashboard": `assertPathIs('/dashboard')` → `assertPathIs('/staff/dashboard')` (toast "Onboarding berhasil diselesaikan." tetap diperiksa dan lulus lewat dua redirect).
  8. Sama, baris 338, "D-91, D-94: sheet Ubah jadwal berisi nilai saat ini …": `assertPathIs('/dashboard')` → `'/staff/dashboard'`.
  9. Sama, baris 398, "design/07 §5, 08 §5A: keyboard — Spasi mencentang, Enter membuka sheet, Esc …": `assertPathIs('/dashboard')` → `'/staff/dashboard'`.
  Test lain yang membuka `/dashboard` (gerbang onboarding/password/consent, redirect `assertRedirect(route('dashboard'))`, `DashboardTest`, `HomeRedirectTest`, Browser menu admin/pasien) tidak berubah dan tetap hijau karena gerbang global berjalan sebelum entry dan user tanpa izin tetap menerima halaman kit. Tidak ada harapan yang tidak bisa dipertahankan.
- **Penyesuaian mekanis test baru (bukan harapan):** `href` tombol Tinjau diperiksa `/staff/approvals` (wayfinder menulis path relatif); h1 halaman tujuan diperiksa lewat `assertScript` (assertSeeIn pada transisi SPA tidak stabil).
- **Cek UI:** screenshot 390 dan 1440 diperiksa langsung (alert satu kolom, "Tinjau" penuh lebar di ponsel, menu Dashboard aktif di desktop); 768 diukur lewat K1. Token saja (varian `warning`/`outline` yang ada), tanpa `dark:`. Arahan tasteskill (app screens) dibaca sebagai prinsip: warna hanya untuk data/perhatian, tanpa header hero, tanpa kartu angka palsu — tidak ada perbedaan dengan `DESIGN.md`/design/*; `reference/main_dashboard_ui_reference.png` dilihat, `book_appointment_ui_reference.mp4` tidak relevan untuk layar ini.
- **F2:** Pint passed; PHPStan `--memory-limit=1G` 0 error; `npm run check` 132 file format/125 file lint tanpa warning; `npm run types:check` passed; `npm run test` **257 passed pada 27 file**; Pest paralel `--testsuite=Unit,Feature,Browser` **2.117 passed, 14.207 assertion**; Concurrency **6 passed, 426 assertion**. Log di `storage/logs/mt-t4-3-03-b/`. Service WhatsApp tidak disentuh.

### MT-T4.3-03 bagian A — Data pengingat dashboard petugas (11 Nov 2026, D-123)

- Sumber harapan: PRD BOOK-17, design/06 §4 butir (1), system design §9 PendingApprovalsReminder (kartu dashboard, bukan notifikasi), D-62/64/121/123. Feature baru **`tests/Feature/Appointments/DashboardPendingApprovalsTest.php`**, 29 kasus akhir (33 sebelum revisi entry): scope dokter/asisten pasangan tepat, pencabutan assignment, praktik nonaktif, pengecualian Superadmin, user berizin tanpa scope, hanya PendingApproval, hari ini/berjalan, state sesi, kemarin selesai/besok, tanggal cabang Jakarta/Makassar/Jayapura, tengah malam inklusif/eksklusif, lintas tengah malam dan akhir sesi eksklusif, tamu/izin/gerbang; test entry `/dashboard` ditunda ke bagian B sesuai revisi D-123. Route baru tidak berparameter; dataset IDOR tambahan tidak diperlukan.
- **Merah sebelum implementasi:** `php artisan test tests/Feature/Appointments/DashboardPendingApprovalsTest.php` → exit 1, **33 test, 5 passed, 28 failed, 66 assertion**, tanpa error fixture; contoh kegagalan **Expected response status code [201, 301, 302, 303, 307, 308] but received 404**, serta pengalihan `/dashboard` belum ada. Log lokal `storage/logs/mt-t4-3-03-a-red.log`. Run awal terkena sandbox MySQL/port Pest; dijalankan ulang dengan eskalasi. Fixture awal sesi duplikat diperbaiki agar unik `(doctor_id, starts_at)` tanpa mengubah harapan bisnis; bukti merah di atas berasal dari run setelah koreksi fixture, tetap sebelum kode fitur.
- **Hijau terarah:** `php artisan test tests/Feature/Appointments/DashboardPendingApprovalsTest.php tests/Feature/Appointments/AppointmentApprovalIndexTest.php tests/Feature/DashboardTest.php tests/Feature/Auth/LoginTest.php tests/Feature/Ui/SharedPropsTest.php` → exit 0, **92 passed, 750 assertion**; log `storage/logs/mt-t4-3-03-a-green.log`. Ini hasil sebelum penundaan entry; seluruh harapan test lama D-121/login/redirect tetap, tidak ada test lama diubah.
- **Verifikasi kontrak:** GET `/staff/dashboard` (`staff.dashboard`) mengirim integer `pendingApprovalsReminderCount` melalui `DashboardPendingApprovalsResource`; hitungan SQL memakai scope operableBy + prioritySessions yang sama dengan is_priority approvals. Shared pendingApprovalsCount tetap seluruh pending. **Revisi D-123:** `/dashboard` (`dashboard`) tetap route kit tanpa perubahan routes/web.php pada bagian A; entry/pengalihan staf berizin dan test entry ditunda ke bagian B bersamaan dengan staff/dashboard.tsx, nonoperasional tetap kit sampai T4.9-01. Kontrak bagian B + rencana D-123 dicatat di 03 §2.2, keputusan di decision log. Tidak ada schema/enum/DB manual/.tsx/Browser test baru; halaman bagian B dan isi penuh T5.7 tetap pekerjaan terpisah. Sampai bagian B, test baru memakai `withoutVite()` + `component('staff/dashboard', false)`.

**F2 percobaan pertama:** Pint exit 0; PHPStan exit 0 (0 error); npm check exit 0 (131 file format, 124 file lint, tanpa warning); types:check exit 0; Vitest exit 0 (253 passed, 27 file). Pest paralel exit 1: **2.109 test, 2.089 passed, 20 failed, 14.018 assertion**. Penyebab terverifikasi: entry `/dashboard` D-123 kini redirect (test Feature lama mengharapkan 200/Inertia pada URL itu), dan Browser lama menuju dashboard staf yang `.tsx`-nya belum tersedia sesuai pemisahan tugas. File test lama terdampak: RejectAppointmentTest, ApproveAppointmentTest, DoctorLateToleranceTest, AssignmentOnboardingTest, serta Browser menu/onboarding. Tidak ada harapan test lama diubah; koordinator kemudian menyetujui pilihan A (`msg_f974b79cf3e9`): menunda entry ke bagian B, membuang/menunda empat kasus baru khusus entry/kit (33 → 29 kasus) dan satu assertion pengalihan pada test scope asisten; harapan hitungan/scope/akses tidak berubah. D-123 dan 03 §2.2 diperbarui sesuai keputusan. Semua log F2 lokal memakai prefix `storage/logs/mt-t4-3-03-a-f2-` (`pint`, `phpstan`, `parallel`, `check`, `types`, `vitest`). Concurrency serial exit 0: **6 passed, 426 assertion** (`concurrency.log`). Bukti kegagalan paralel awal disimpan sebagai `parallel-before-deferral.log`, lalu pemeriksaan akhir menggunakan nama log F2 biasa.

**Hijau terarah setelah revisi D-123:** `php artisan test tests/Feature/Appointments/DashboardPendingApprovalsTest.php tests/Feature/Appointments/AppointmentApprovalIndexTest.php tests/Feature/Appointments/ApproveAppointmentTest.php tests/Feature/Appointments/RejectAppointmentTest.php tests/Feature/Schedules/DoctorLateToleranceTest.php tests/Feature/Assistants/AssignmentOnboardingTest.php` → exit 0, **204 passed, 1.445 assertion**, log `storage/logs/mt-t4-3-03-a-green-final.log`. Tidak ada harapan test lama diubah; empat kasus entry baru ditunda sesuai keputusan koordinator, dan semua 29 kasus backend akhir lulus.

**F2 akhir setelah revisi D-123:** seluruh perintah exit 0: `vendor/bin/pint --test` passed; `vendor/bin/phpstan analyse --memory-limit=1G` 0 error; `php artisan test --parallel --testsuite=Unit,Feature,Browser` **2.105 passed, 14.123 assertion**; `php artisan test --testsuite=Concurrency` **6 passed, 426 assertion**; `npm run check` 131 file format/124 file lint tanpa warning; `npm run types:check` passed; `npm run test` **253 passed pada 27 file**. Log prefix `storage/logs/mt-t4-3-03-a-f2-` seperti di atas. Service WhatsApp tidak disentuh sehingga dua pemeriksaannya tidak berlaku. Self-review sendiri memeriksa whitelist, SQL COUNT/scope bersama, gerbang Policy, tanggal zona cabang, diff izin file dan kontrak bagian B; tanpa subagent, perubahan test lama, schema, paket atau DB manual. Usulan/penyimpangan tidak disetujui: tidak ada; penundaan entry disetujui revisi D-123.

### MT-T4.3-02 bagian B — Halaman persetujuan, sheet detail, dialog tolak, badge sidebar (11 Nov 2026, D-122)

- Sumber harapan: BOOK-14/16/17, design/06 §4 baris `staff/approvals/index`, design/03 §2.1/§6, design/04 §1/§4/§5/§7.1/§8.1/§8.2/§9.4, design/07 §2/§4/§5, D-114, D-120/121/122.
- Test pertama: Browser `tests/Browser/AppointmentApprovalFlowTest.php` (13 kasus: isi tabel & filter, grup prioritas + alert warning, state kosong, filter URL, paginasi, sheet detail, Setujui di sheet dan per baris + toast + badge, dialog tolak + galat field, sesi ditutup = Setujui nonaktif, keyboard/fokus D-114, K1 390/768/1440, menu sidebar); Vitest `resources/js/components/appointments/approval-options.test.tsx` (11 kasus helper) dan 7 kasus baru di `resources/js/components/app-sidebar.test.tsx` (item Persetujuan, badge, aria-label, visibilitas). Feature `AppointmentApprovalIndexTest.php` melepas `withoutVite()` + `component(..., false)`; assertion lain tidak berubah. Harapan lama sidebar tidak ada yang diubah (hanya mock `pendingApprovalsCount` ditambahkan).
- **Merah sebelum implementasi:** Pest dua file → **39 test: 12 passed, 26 failed** (Feature: `Unable to locate file in Vite manifest: resources/js/pages/staff/approvals/index.tsx` / `Not a valid Inertia response`; Browser: halaman/elemen tidak ada). Vitest: sidebar **5 failed | 24 passed**; helper gagal impor `approval-options`. Log `storage/logs/orca/t43b/red-pest.log`, `red-pest-summary.txt`, `red-vitest.log`, `red-vitest-options.log`. Satu assertion K1 tambahan (tombol Setujui tidak terpotong lembar konten) ditulis setelah cek screenshot 768px dan sempat merah (`red-clip.log`: "lebar 768") sebelum perbaikan tata letak tablet.
- **Penyesuaian mekanis test (bukan harapan):** varian outline diperiksa lewat kelas `border-input` karena `ui/button` tidak punya atribut varian; badge header sheet dan teks "sisa kuota" dipilih dengan selector lebih sempit (getByText tidak peka huruf besar dan menemukan dua elemen); Escape dialog menunggu animasi selesai (D-111 b); fixture menu memakai satu sesi (unik dokter+jam).
- **Hijau:** Pest dua file **39 passed** (`green-pest.log`), Vitest 253 passed.

**F2 semuanya exit 0** (log di `storage/logs/orca/t43b/`):

| Pemeriksaan | Hasil | Log |
|---|---|---|
| `vendor/bin/pint --test` | passed | `f2-pint.log` |
| `vendor/bin/phpstan analyse --memory-limit=1G` | 0 error | `f2-phpstan.log` |
| `php artisan test --parallel --testsuite=Unit,Feature,Browser` | 2.076 passed | `f2-parallel.log` |
| `php artisan test --testsuite=Concurrency` | 6 passed | `f2-concurrency.log` |
| `npm run check` | passed | `f2-check.log` |
| `npm run types:check` | passed | `f2-types.log` |
| `npm run test` | 27 file, 253 passed | `f2-vitest.log` |

- **Tertunda:** tautan "Lihat detail" di sheet menunggu `staff/appointments/show` (MT-T4.6-03).

### MT-T4.3-02 bagian A — Daftar persetujuan backend dan count sidebar (10 Nov 2026, D-121)

- Sumber harapan: BOOK-14/16/17, design/03 §2.1, design/04 §7.1, design/06 §4, D-120/121, DL-32/40. Kontrak lengkap untuk worker UI bagian B di `03` §2.2; GET `staff.approvals.index` `/staff/approvals`, komponen sementara `staff/approvals/index` tanpa `.tsx` memakai `withoutVite()` + `component(..., false)`. Tidak ada Browser test baru atau cek UI pada bagian backend ini.
- Test pertama `tests/Feature/Appointments/AppointmentApprovalIndexTest.php` (26 kasus) + dua tambahan `tests/Feature/Ui/SharedPropsTest.php`: tamu, password/consent, permission termasuk Superadmin, dokter tanpa izin jadwal, scope pasangan asisten tanpa silang, praktik nonaktif, pencabutan assignment, user berizin tanpa scope, Superadmin praktik nonaktif/tanpa pasangan, filter dokter/cabang/tanggal lokal Jakarta/Jayapura dengan batas tengah malam dan galat format/ID luar scope, prioritas hari ini/berjalan lintas tengah malam, semua pending termasuk closed/cancelled/selesai, pagination 20 + query tetap, whitelist penuh pasien/sesi/events dengan count kuota, shared count sebelum filter/pagination dan berubah sesudah keputusan pada halaman lain. Tidak ada route berparameter baru sehingga dataset IDOR tambahan tidak diperlukan.
- **Merah sebelum implementasi:** `php artisan test tests/Feature/Appointments/AppointmentApprovalIndexTest.php tests/Feature/Ui/SharedPropsTest.php` → exit **1**, **38 test: 12 passed, 26 failed, 152 assertions**, 2,933 detik. GET masih 404 (`Expected response status code [200] but received 404`); `Property [pendingApprovalsCount] does not exist`. Log `storage/logs/mt-t4-3-02-a-red.log`. Percobaan sandbox sebelumnya gagal socket/MySQL EPERM, lalu diulang dengan izin lokal; hambatan sandbox bukan bukti merah fitur.
- **Hijau:** perintah dua file sama → exit **0**, **38 passed, 380 assertions**, 3,630 detik, log `mt-t4-3-02-a-green.log`. Run awal implementasi 37/38: jumlah query pertama 20 vs berikutnya 18; probe SQL membuktikan dua query inisialisasi cache permission Spatie (`permissions` dan `role_has_permissions`). Setup test kemudian menghangatkan cache sekali sebelum dua pengukuran; **harapan jumlah query tetap tidak diubah**, probe sementara di test dihapus (log lokal `mt-t4-3-02-a-query-probe.log`). Events sengaja dibuat tidak berurutan waktu untuk menguji pengurutan history.
- **Hasil verifikasi:** Resource hanya field kontrak, timestamps UTC/label enum server; pending memakai kuota, count SQL; scope daftar/count memakai helper yang sama, shared closure mengembalikan 0 tamu/tanpa izin; query tidak bertambah saat pasien/sesi/events bertambah, preventLazyLoading aktif. PHPStan semula enam galat enum terbaca string pada Resource event; izin D-121 dipakai **hanya PHPDoc casts** AppointmentEvent dengan literal `AppointmentEventType::class`/`AppointmentStatus::class`, runtime tetap, lalu 0 error tanpa suppression/baseline. Kontrak diperbarui `03` §2.2 dan keputusan D-121 di `10`; tidak ada perubahan skema atau dokumen PRD.

**F2 semuanya exit 0:**

| Pemeriksaan | Hasil | Log di storage/logs/ |
|---|---|---|
| `vendor/bin/pint --test` | passed | `mt-t4-3-02-a-pint.log` |
| `vendor/bin/phpstan analyse --memory-limit=1G` | passed, 0 errors | `mt-t4-3-02-a-phpstan.log` |
| `php artisan test --parallel --testsuite=Unit,Feature,Browser` | **2063 passed, 13698 assertions**, 67,409 detik | `mt-t4-3-02-a-f2-parallel.log` |
| `php artisan test --testsuite=Concurrency` | **6 passed, 426 assertions**, 7,506 detik | `mt-t4-3-02-a-f2-concurrency.log` |
| `npm run check` | 124 file format, 117 file lint, tanpa warning/error | `mt-t4-3-02-a-npm-check.log` |
| `npm run types:check` | tsc --noEmit passed | `mt-t4-3-02-a-types.log` |
| `npm run test` | **26 file, 235 test passed** | `mt-t4-3-02-a-vitest.log` |

Seluruh test jadwal/sesi existing tetap hijau **tanpa mengubah harapan**; tidak ada perubahan `.tsx`, paket, DB manual atau agent pembantu. Dua pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh. Self-review sendiri: izin/scope/query/whitelist/pagination/kontrak diperiksa; tidak ada usulan atau penyimpangan. Setelah F2, commit atas identitas user pada `feat/t4-3-persetujuan-pendaftaran`, merge --no-ff ke staging, branch dipertahankan; UI bagian B dan dashboard reminder MT-T4.3-03 tetap pekerjaan berikutnya.

### MT-T4.3-01 — Persetujuan dan penolakan pendaftaran backend (10 Nov 2026, D-120)

- Sumber harapan: PRD BOOK-14/15/16, LIVE-01, TC-36/41/42 bagian persetujuan/50; schema §4.4/5.1/5.2; code style B4; D-48/90/103/115/120. Dua POST sesuai kontrak `03` §2.2; GET daftar/props dan halaman tetap MT-T4.3-02, pembatalan otomatis T4.4, reschedule T4.7.
- Test pertama: dataset `route keputusan pendaftaran` pada `Feature/Access/IdorTest.php`, kemudian `Feature/Appointments/ApproveAppointmentTest.php`, `RejectAppointmentTest.php`, dan bagian persetujuan `Feature/Access/DoctorWithoutAssistantTest.php`. Luar scope/ID hilang 404 sesuai D-120 (koreksi teks microtask 403), tanpa perubahan data/versi/notifikasi.
- Approve: max nomor seluruh sesi termasuk nomor pendaftaran batal +1 (tidak memakai sort_order atau sesi lain), mulai 1 dan urutan persetujuan; approved_by/approved_at UTC, sort_order awal = nomor; whitelist input, toast nama/nomor; pending tetap bisa disetujui saat kuota penuh dan sesi berjalan hingga satu detik sebelum akhir, tepat akhir/Closed/Cancelled ditolak. Reject: alasan required/string/max255 termasuk trim/255/256/pemanggilan Action langsung, toast, kolom persetujuan/antrean tetap null, event alasan, kuota kembali sekali, keputusan ulang 422 tanpa perubahan tambahan; boleh meski sesi closed/cancelled/selesai.
- Kedua aksi: seluruh delapan status bukan pending ditolak lewat pesan enum D-48; model stale membaca ulang; permission wajib termasuk Superadmin, scope asisten pada pasangan cabang aktif, pengecekan ulang Policy di Action setelah assignment dicabut, dokter nonaktif/pengecualian Superadmin; gerbang login/password/consent; SELECT pertama mengunci sesi FOR UPDATE; event gagal rollback appointment+versi, transaksi luar rollback membuang callback. Notifikasi snapshot persis D-120, menunggu commit terluar, nama/pemilik akun/model berubah setelah keputusan tidak mengubah payload/penerima; tersimpan pada pemilik terkini dengan type/read_at benar dan tanpa fallback pasien offline. TC-50 tanpa assignment berhasil menyetujui dan menolak.
- **Merah sebelum implementasi:** `php artisan test tests/Feature/Appointments/ApproveAppointmentTest.php tests/Feature/Appointments/RejectAppointmentTest.php tests/Feature/Access/DoctorWithoutAssistantTest.php tests/Feature/Access/IdorTest.php` → exit **2**, **82 test: 21 passed, 6 failed, 55 errors**, 119 assertions; kegagalan fitur belum ada: `Route [staff.appointments.approve] not defined.`, `Target class [App\Actions\Appointments\ApproveAppointment] does not exist.` (Reject sama). Log `storage/logs/mt-t4-3-01-red.log`. Percobaan sandbox sebelumnya terhalang socket/MySQL EPERM, dijalankan ulang dengan izin akses lokal; bukan bukti merah fitur.
- **Hijau:** perintah empat file yang sama → exit **0**, **82 passed, 508 assertions** (5,52 detik), log `storage/logs/mt-t4-3-01-green.log`. Implementasi awal 80 passed/2 error setup karena relasi `User::consents()` tidak ada; koreksi hanya setup memakai `Consent::query()->where(user_id)->delete()` mengikuti middleware, seluruh harapan tetap. Tidak ada perubahan test lama selain penambahan kasus.
- Self-review sendiri tanpa subagent; tidak ada .tsx/Browser test baru, DB manual, paket, migration atau skema baru. Kontrak/verifikasi ditulis `03` §2.2/§9, D-120 pada decision log; teks batas UI booking usang dirapikan sesuai D-119.

**F2 seluruhnya hijau (exit 0):**

| Pemeriksaan | Hasil | Log di storage/logs/ |
|---|---|---|
| `vendor/bin/pint --test` | passed | `mt-t4-3-01-pint.log` |
| `vendor/bin/phpstan analyse --memory-limit=1G` | passed, 0 errors | `mt-t4-3-01-phpstan.log` |
| `php artisan test --parallel --testsuite=Unit,Feature,Browser` | **2035 passed, 13415 assertions**, 80,45 detik | `mt-t4-3-01-f2-parallel.log` |
| `php artisan test --testsuite=Concurrency` | **6 passed, 426 assertions**, 7,89 detik | `mt-t4-3-01-f2-concurrency.log` |
| `npm run check` | 124 file terformat, 117 file lint, tanpa warning/error | `mt-t4-3-01-npm-check.log` |
| `npm run types:check` | `tsc --noEmit`, exit 0 | `mt-t4-3-01-types.log` |
| `npm run test` | **26 file, 235 test passed** | `mt-t4-3-01-vitest.log` |

Service WhatsApp tidak disentuh sehingga dua pemeriksaan khusus service tidak berlaku; PHPStan awal terhalang port lokal EPERM dan diulang dengan izin akses lokal memakai perintah yang sama, tanpa mengubah konfigurasi atau baseline.

### MT-T4.2-05 — Sheet sukses `booking-summary-sheet` + browser test alur booking (10 Nov 2026)

**Sumber/keputusan:** BOOK-06/14, TC-01 (alur), LIVE-04, D-15, design/05 §5/§9, design/04 §8.2/§5.1, design/07 §3/§5, kontrak flash D-117; teks/perilaku/izin file **D-119** (jawaban Orca `msg_f98bf0fee9ac` atas ask `msg_ea6bad2c4c05`). Branch `feat/t4-2-pendaftaran-online` di-checkout dan fast-forward ke staging `167170d` sebelum edit. Tanpa perubahan backend/props/route.

**Test-first:** Browser `tests/Browser/PatientBookingFlowTest.php` (2 kasus: TC-01 alur **keyboard saja** — Tab sampai chip dokter, panah kanan memilih dokter, Tab ke kartu sesi + Spasi, Tab ke pasien lalu "Daftar" + Enter → sheet: fokus di judul, tanpa toast, DB `pending_approval` tanpa `queue_number`, nomor referensi sama dengan DB, sisa kuota kartu "5 dari 5" → "4 dari 5" (LIVE-04), fokus terkurung (Tab → "Daftar lagi" → "Tutup" → kembali), cincin fokus D-114 di tiap perhentian, Enter pada "Daftar lagi" menutup sheet, sesi dikosongkan, fokus ke alasan `tabindex=-1`; kasus kedua Esc + pasien Dodi dan filter dokter/tanggal tetap); perluasan `tests/Browser/ResponsiveLayoutTest.php` (halaman booking + sheet, pola K1 satu `it()`, tiap lebar sesi sendiri: tanpa scroll horizontal, sheet 440px di kanan ≥768px / penuh layar 390px, tombol "Daftar lagi" ≥40/44px dan di dalam layar, × ≥44px); Vitest baru `components/booking/booking-summary-sheet.test.tsx` (10 kasus isi design/05 §5: judul + subjudul + jam kirim zona cabang, ikon warning, kartu tanggal, sumur key-value, badge `status_label` tone warning + kalimat, tanpa nomor antrean/daftar antrean/No. RM, footer satu tombol, tiga cara tutup, fokus ke judul, tanpa toast) dan kasus `formatMonthShort` di `lib/format-date.test.tsx`. Tidak ada harapan lama yang diubah.

**Bukti merah sebelum kode produksi** (`storage/logs/mt-t4.2-05/red-*.log`):

```text
npx vp test run booking-summary-sheet.test.tsx format-date.test.tsx → Test Files 2 failed (2) · Tests 2 failed | 21 passed (23)
  (file sheet gagal dimuat — komponen belum ada; TypeError: formatMonthShort is not a function)
php artisan test PatientBookingFlowTest + ResponsiveLayoutTest → {"tool":"pest","result":"failed","tests":7,"passed":4,"failed":3}
  Expected to see text [Pendaftaran terkirim] within element [[role="dialog"]] … but it was not found or not visible. (×3)
```

**Implementasi:** `components/booking/booking-summary-sheet.tsx` (Sheet primitif seperti `FormSheet`, ikon `Clock` `--warning-solid`, fokus awal ke judul lewat `onOpenAutoFocus`, `onCloseAutoFocus` diatur halaman), `pages/patient/booking/create.tsx` (menangkap `router.on('flash')` → `flash.booking.appointment`; menutup sheet mengosongkan sesi terpilih; `focusSubmitArea` ke tombol "Daftar" bila aktif, bila tidak ke paragraf alasan `tabIndex=-1`), helper `formatMonthShort` di `lib/format-date.ts`. Sisa kuota kartu diperbarui oleh props hasil redirect (COUNT baru), `flash.booking.session` tidak dipakai klien [D-119 butir 5].

**Hijau terarah:** `npm run build` lalu `php artisan test PatientBookingFlowTest ResponsiveLayoutTest PatientBookingCreateTest` → `{"result":"passed","tests":15,"passed":15,"assertions":229}`; Vitest `booking-summary-sheet` 10/10. Dua koreksi **penulisan test, bukan harapan**: `getByTestId` diganti selektor `[data-test]` (proyek memakai atribut `data-test`), dan selektor teks "Menunggu Persetujuan" dipersempit ke `[data-slot="badge"]` karena subjudul "Menunggu persetujuan petugas" ikut cocok (Playwright tidak membedakan huruf besar). Cek visual 390/768/1440 lewat screenshot Pest sementara (file dihapus): sheet 440px di kanan, penuh layar di ponsel, tanpa scroll horizontal.

**F2 (10 Nov 2026), seluruhnya exit 0** (`storage/logs/mt-t4.2-05/f2-*.log`): `vendor/bin/pint --test` → passed; `vendor/bin/phpstan analyse --memory-limit=1G` → passed, 0 error; `php artisan test --parallel --testsuite=Unit,Feature,Browser` → `{"tool":"pest","result":"passed","tests":1974,"passed":1974,"assertions":13019}`; `php artisan test --testsuite=Concurrency` → 6/6; `npm run check` → 124 file terformat, 117 file tanpa warning; `npm run types:check` → exit 0; `npm run test` → 26 file, 235/235. Service WhatsApp tidak disentuh.

**Tertunda:** tombol/tautan "Lihat pendaftaran" di sheet (T4.9-02); varian sheet petugas (walk-in) dan judul reschedule (T4.7); polling sisa kuota (T5.5). Durasi TC-01 ≤ 4 menit diukur saat UAT.

### MT-T4.2-03 — HTTP booking pasien dan props halaman (10 Nov 2026)

**Sumber/keputusan:** BOOK-01/03/06/11/14/19, TC-36, D-62/64/105/113/116/117; kontrak dan rencana di `03-system-design.md` §2.2. Jawaban Orca `msg_33155ec4d152` menyetujui seluruh rekomendasi ask `msg_2d8d9bc9ece4`, termasuk tambahan scope model/query bersama dan label validasi. Branch `feat/t4-2-pendaftaran-online` di-checkout dan fast-forward ke staging `5c44705` sebelum edit. Hanya backend, tanpa halaman React, Browser test baru, notifikasi, DB manual atau subagent.

**Test-first:** `tests/Feature/Appointments/OnlineBookingHttpTest.php` (22 kasus) dan dua kasus tambahan `tests/Feature/Access/IdorTest.php` ditulis sebelum implementasi: tamu, dua gerbang, role + permission termasuk tanpa bypass Superadmin, 403/404, whitelist props/flash tanpa identitas orang lain/kolom privat, pemilihan pasien, seluruh status pemakai kuota untuk penanda duplikat, query filter/horizon, query agregat tetap, POST sukses untuk self/keluarga, input salah/ID hilang dan semua pesan bisnis 422 D-116 pada JSON maupun form. Test HTTP memakai Action asli (hasil insert/event/referensi/versi dan input sisipan diperiksa), bukan mock. GET kontrak sementara memakai `withoutVite()` dan `component('patient/booking/create', false)`; **MT-T4.2-04 wajib melepas keduanya** pada OnlineBookingHttpTest dan kasus GET booking IdorTest ketika halaman/aset dibuat.

**Bukti merah sebelum kode produksi:**

```text
php artisan test tests/Feature/Appointments/OnlineBookingHttpTest.php tests/Feature/Access/IdorTest.php
{"tool":"pest","result":"failed","tests":42,"passed":18,"assertions":102,"duration_ms":3210,"failed":21,"errors":3}
Expected response status code [201, 301, 302, 303, 307, 308] but received 404.
Route [patient.appointments.store] not defined.
```

Log `storage/logs/mt-t4-2-03-red.log`: seluruh 24 kasus baru merah karena endpoint belum ada; 18 IDOR lama lulus. Dua error `Appointment::sole()` pada kasus sukses terjadi karena POST belum menyimpan apa pun; satu error nama route belum terdaftar pada dataset IDOR. Percobaan sandbox awal ditolak MySQL/socket Pest (`mt-t4-2-03-sandbox.log`), tidak dihitung sebagai merah fitur; container MySQL healthy lalu test dijalankan dengan akses lokal.

**Implementasi/VERIFIKASI:** route GET `/booking` dan POST `/appointments`, dua controller, `StoreOnlineAppointmentRequest`, discovery `AppointmentPolicy`, tiga Resource booking dan dua attributes validasi. GET memakai ulang PublicScheduleRequest/empat Resource publik; SELECT horizon/withCount dipindah tanpa perubahan perilaku ke `AppointmentSession::scopeForBookingWindow`, juga dipakai controller publik. Bentuk props daftar sesi (VERIFIKASI design/05 §3.3), tambahan props keluarga/penanda duplikat/aturan, 403/404/422 dan flash satu respons `page.flash.booking={appointment,session}` tanpa toast sudah dicatat di 03 §2.2 dan D-117. Tidak ada provider/enum/schema baru.

**Penyesuaian fixture, harapan tetap:** pengukuran query semula menyiapkan sepuluh sesi pada jam dokter yang sama sehingga ditolak unique key; fixture memakai `Sequence` waktu berbeda. Perbandingan dua ukuran kemudian menunjukkan 12 vs 7 query karena request pertama memuat cache role/permission/shared user; satu request pemanasan ditambahkan sebelum **kedua** pengukuran. Harapan tetap satu SELECT sesi dengan COUNT dan jumlah query sama saat sesi bertambah. PHPStan mendeteksi callback Builder belum bertipe model; callback diberi deklarasi generic `Builder<Appointment>` mengikuti pola sebelumnya, tanpa ignore/baseline.

**Hijau terarah** (`storage/logs/mt-t4-2-03-green.log`; PublicScheduleTest tidak diubah):

```text
php artisan test tests/Feature/Appointments/OnlineBookingHttpTest.php tests/Feature/Access/IdorTest.php tests/Feature/Schedules/PublicScheduleTest.php
{"tool":"pest","result":"passed","tests":79,"passed":79,"assertions":1148,"duration_ms":5160}
```

**F2 akhir, semuanya exit 0** (`storage/logs/mt-t4-2-03-f2-*.log`):

```text
vendor/bin/pint --test
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}
php artisan test --parallel --testsuite=Unit,Feature,Browser
{"tool":"pest","result":"passed","tests":1963,"passed":1963,"assertions":12815,"duration_ms":70475}
php artisan test --testsuite=Concurrency
{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":426,"duration_ms":7958}
npm run check
pass: All 119 files are correctly formatted
pass: Found no warnings or lint errors in 112 files
npm run types:check
> tsc --noEmit
npm run test
Test Files 24 passed (24)
Tests 213 passed (213)
```

Suite penuh juga membuktikan Browser jadwal publik tetap hijau tanpa perubahan harapan. WhatsApp typecheck/test tidak berlaku karena service tidak disentuh. Self-review scope, Policy, whitelist, eager loading/agregasi dan diff selesai; tidak ada usulan atau penyimpangan di luar izin D-117. Commit atas identitas user dan merge `--no-ff` ke staging, branch tetap disimpan; UI booking dan sheet sukses tetap microtask berikutnya.

### MT-T4.2-04 — Halaman `patient/booking/create`: dua panel, alert masalah, checklist (10 Nov 2026)

**Sumber/keputusan:** BOOK-01/11/14/19, D-15, DL-50, design/05 §1–§4, §7, §9, design/06 §3, design/04 §4/§11, design/07; kontrak props/422 D-116/D-117; teks dan izin file tambahan **D-118** (jawaban Orca `msg_2f033790be9c` atas ask `msg_9beb564565a3`, rekomendasi A butir 1–9). Branch `feat/t4-2-pendaftaran-online` di-checkout dan fast-forward ke staging `eddfefe` sebelum edit. Tanpa perubahan backend/props.

**Test-first:** Browser `tests/Browser/PatientBookingCreateTest.php` (8 kasus: isi baris design/06 + panel/ringkasan/checklist/alasan nonaktif, ganti anggota keluarga, deteksi dini "Sudah terdaftar", kuota tinggal 1, 422 di tempat tanpa toast, gagal jaringan = toast error dengan isian tetap, alur keyboard + cincin fokus D-114, K1 390/768/1440 termasuk tombol menempel di atas bottom nav dan kolom `1fr 380px`); Vitest baru `components/booking/booking-checklist.test.tsx`, kasus baru `session-picker.test.tsx` (prop `registeredPatientName`) dan `lib/format-date.test.tsx` (`formatWeekdayDayMonth`, `formatPlainTimeRange`). Feature `OnlineBookingHttpTest` dan kasus booking `IdorTest` dilepas dari `withoutVite()` + argumen `false` (assertion lain tetap). **Harapan lama yang berubah (izin D-118 butir 6, hanya menambah item "Daftar"):** `patient-bottom-nav.test.tsx` daftar tautan `['Keluarga','Akun']` → `['Daftar','Keluarga','Akun']` (href `/booking`) dan "Daftar" dihapus dari daftar label yang wajib tidak ada; `app-sidebar.test.tsx` grup Pasien "hanya Keluarga" → "Daftar lalu Keluarga" ("Daftar" dihapus dari daftar label yang wajib tidak ada); `tests/Browser/PatientShellTest.php` urutan bottom nav `['Keluarga','Akun']` → `['Daftar','Keluarga','Akun']`.

**Bukti merah sebelum kode produksi** (`storage/logs/mt-t4.2-04/red-*.log`):

```text
npx vitest run (5 file terkait)  → Test Files 5 failed (5) · Tests 6 failed | 52 passed (58)
php artisan test OnlineBookingHttpTest + IdorTest → {"result":"failed","tests":42,"passed":34,"failed":8}
  ViteException: Unable to locate file in Vite manifest: resources/js/pages/patient/booking/create.tsx
php artisan test PatientBookingCreateTest + PatientShellTest → {"result":"failed","tests":18,"passed":8,"failed":10}
  Expected page title to contain '[Daftar ke dokter]' but found '[Server Error]' …; bottom nav ['Keluarga','Akun'] ≠ ['Daftar','Keluarga','Akun']
```

**Implementasi:** halaman `resources/js/pages/patient/booking/create.tsx`, komponen `components/booking/booking-checklist.tsx`, satu prop opsional `registeredPatientName` di `components/appointments/session-picker.tsx` (halaman publik tidak memakainya; `PublicScheduleFlowTest` hijau tanpa perubahan), item "Daftar" (`CalendarPlus`) di `layouts/patient/patient-bottom-nav.tsx` dan `components/app-sidebar.tsx`, dua helper format di `lib/format-date.ts` (lihat penyimpangan). Kirim memakai `useForm().post(store().url)` Wayfinder dengan `onNetworkError`/`onHttpException` (Inertia 3.11, `node_modules/@inertiajs/core/types/types.d.ts`) yang mengembalikan `false` agar dialog bawaan tidak tampil.

**Hijau terarah:** Vitest 12 file 128/128; Feature 42/42; Browser `PatientBookingCreateTest`, `PatientShellTest`, `PatientSidebarTest`, `PublicScheduleFlowTest` 29/29. Cek visual 390/768/1440 lewat screenshot Pest sementara (file test sementara dihapus): tanpa scroll horizontal, satu h1, tombol menempel tepat di atas bottom nav di <1024px.

**F2 (10 Nov 2026), seluruhnya exit 0** (`storage/logs/mt-t4.2-04/f2-*.log`): `vendor/bin/pint --test` → passed; `vendor/bin/phpstan analyse --memory-limit=1G` → passed, 0 error; `php artisan test --parallel --testsuite=Unit,Feature,Browser` → `{"tool":"pest","result":"passed","tests":1971,"passed":1971,"assertions":12928}`; `php artisan test --testsuite=Concurrency` → 6/6; `npm run check` → 122 file terformat, 115 file tanpa warning; `npm run types:check` → exit 0; `npm run test` → 25 file, 223/223. Service WhatsApp tidak disentuh.

**Penyimpangan:** `lib/format-date.ts` (+ test) tidak tercantum di baris izin microtask; dua helper `formatWeekdayDayMonth` dan `formatPlainTimeRange` (dipakai juga oleh `formatTimeRange`, perilakunya tetap) ditambahkan karena design/07 §3 melarang format tanggal manual di komponen dan ringkasan ponsel §7 butuh "Sel 10 Nov · 08.00–12.00". Dilaporkan ke orchestrator.

**Tertunda (D-118):** tombol "Kembali" di header menunggu `patient/dashboard` (T4.9-01); daftar "Sesi lain yang masih tersedia" + kalimat tanpa alternatif (MT-T4.5-01, DL-42); tautan "Lihat pendaftaran" pada alert duplikat (T4.9-02); sheet sukses (MT-T4.2-05); polling sisa kuota (T5.5).


### MT-T4.2-02 — Booking paralel dan kunci sesi (10 Nov 2026)

**Sumber dan rencana:** PRD BOOK-03/04, NFR-05, TC-17/18; schema §5.1; D-36/110/116. Branch tiket yang sudah ada `feat/t4-2-pendaftaran-online` di-checkout lalu fast-forward ke staging `b1e80d5` sebelum perubahan. Skrip dan test ditulis dahulu mengikuti pola `ParallelMedicalRecordNumberTest`/`ParallelAssistantInviteTest` (DatabaseTruncation, Process::pool, env eksplisit dan pemeriksaan nama DB aktual), merah → kunci baris sesi di awal transaksi → regresi Action/keluarga dan Concurrency → F2 → self-review → commit identitas user dan merge `--no-ff` staging. Tidak membuat subagent, endpoint, halaman, paket atau perintah DB manual. Detail teknis mengikuti pola yang diizinkan dispatch; tidak ada ask atau keputusan D-117 baru.

**Test:** `tests/Support/attempt-booking.php <sessionId> <patientId>` mem-bootstrap Laravel, memeriksa env/driver/nama database konfigurasi dan aktual sebelum menulis, mengambil owner dari relasi pasien dan jam beku dari stdin, memanggil Action yang sama, lalu mengeluarkan JSON `{database, accepted, errors}`; exception selain penolakan validasi booking membuat proses gagal. `tests/Concurrency/ParallelBookingTest.php` mempunyai dua kasus: TC-17 menyiapkan empat booking pada kapasitas lima melalui Action lalu menjalankan **64 proses pasien berbeda** untuk slot terakhir; TC-18 menjalankan **dua proses pasien sama pada kapasitas lima**, sehingga batas kuota tidak menutupi duplikat. Tepat satu proses berhasil, pesan penolakan persis 03 §2.2, jumlah aktif/pending/seluruh appointment/event, versi sesi dan maksimum satu aktif per pasien diperiksa pada DB sesudah semua proses selesai.

**Bukti merah sebelum kode produksi:** run awal 32 proses menghasilkan 2 test, 1 lulus, 1 gagal, 176 assertion (TC-18 menerima dua booking), log `storage/logs/mt-t4-2-02-red.log`. Sesuai microtask, jumlah proses TC-17 dinaikkan karena kebetulan hijau; tanpa sleep, barrier atau hack produksi. Run 64 proses:

```text
php artisan test tests/Concurrency/ParallelBookingTest.php
{"tool":"pest","result":"failed","tests":2,"passed":0,"assertions":202,"duration_ms":4781,"failed":2}
TC-17: Failed asserting that actual size 2 matches expected size 1.
TC-18: Failed asserting that actual size 2 matches expected size 1.
```

Log lengkap `storage/logs/mt-t4-2-02-red-64.log`; kedua kasus gagal karena dua proses diterima, bukan setup. Percobaan sandbox pertama ditolak port/MySQL, kemudian diulang dengan eskalasi dan tidak dihitung sebagai merah fitur. Harapan test tidak diubah; hanya beban 32 → 64 sesuai arahan, serta loop penyiapan fixture diringkas tanpa perubahan data/harapan.

**Implementasi dan verifikasi:** satu query sesi yang sudah ada dipindahkan ke awal transaksi dan diberi `lockForUpdate`, sebelum pembacaan pasien/cabang untuk validasi; urutan validasi ownership → state/waktu → horizon → duplikat → kapasitas tetap. Kontrak diperbarui pada 03 §2.2 dan daftar Concurrency §2.2 di atas. Tidak ada perubahan schema/enum/route atau `[VERIFIKASI]` tertunda. Dua test Feature lama tidak diubah:

```text
php artisan test tests/Feature/Appointments/CreateOnlineAppointmentTest.php tests/Feature/Appointments/FamilyBookingTest.php
{"tool":"pest","result":"passed","tests":29,"passed":29,"assertions":221,"duration_ms":2711}
php artisan test --testsuite=Concurrency
{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":426,"duration_ms":8377}
```

Log hijau `storage/logs/mt-t4-2-02-green-feature.log` dan `mt-t4-2-02-f2-concurrency.log`. Sebelumnya perintah terarah yang menggabungkan Concurrency **sebelum** Feature dalam satu proses menghasilkan 31 test, 5 lulus, 26 gagal karena satu appointment/event committed dari TC-18 terbawa ke fixture Feature (`mt-t4-2-02-green.log`). Penyebab diperiksa di trait Laravel: `DatabaseTruncation` dan `RefreshDatabase` berbagi `RefreshDatabaseState::$migrated`, sehingga Feature sesudah Concurrency tidak membangun ulang database. Koreksi hanya cara menjalankan: dua suite dalam proses terpisah sesuai D-110, tanpa perubahan kode produksi/vendor/test/harapan untuk mengatasi fixture tersebut.

**F2 akhir, semuanya exit 0:**

```text
vendor/bin/pint --test
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}
php artisan test --parallel --testsuite=Unit,Feature,Browser
{"tool":"pest","result":"passed","tests":1939,"passed":1939,"assertions":12426,"duration_ms":71794}
php artisan test --testsuite=Concurrency
{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":426,"duration_ms":8377}
npm run check
pass: All 119 files are correctly formatted
pass: Found no warnings or lint errors in 112 files
npm run types:check
> tsc --noEmit
npm run test
Test Files 24 passed (24)
Tests 213 passed (213)
```

Log lengkap di `storage/logs/mt-t4-2-02-f2-{pint,phpstan,parallel,concurrency,check,types,vitest}.log` (diabaikan git). PHPStan/Pest membutuhkan eskalasi port lokal; container MySQL healthy. Service WhatsApp tidak disentuh sehingga dua pemeriksaannya tidak berlaku. Review F3 sendiri: hanya lima file yang diizinkan, tanpa suppression, paket, perubahan harapan test lama, data dev, push atau perubahan riwayat; `git diff --check` bersih. Usulan tambahan: tidak ada; penyimpangan eksekusi hanya perintah gabungan terarah yang gagal di atas, kemudian dikoreksi. Pekerjaan berikut tetap MT-T4.2-03, tidak dikerjakan pada microtask ini.

### MT-T4.2-01 — Pendaftaran online (10 Nov 2026, D-116)

**Rencana dan sumber harapan:** PRD BOOK-02..04/12..15/19 dan TC-02/03 (ganda)/39/40/46; schema §4.4/§5.1/§5.2; urutan system design §5.1; glossary §5.1; D-97/98/105/113/115/116. Hanya Action `CreateOnlineAppointment`, `lang/id/appointments.php`, dua Feature test dan dokumen kontrak/hasil/keputusan. Langkah: tulis `CreateOnlineAppointmentTest.php` dan `FamilyBookingTest.php` → pastikan merah karena Action belum ada → implementasi transaksi/validasi berurutan/referensi/event/versi → hijau → seluruh F2 (Pest paralel Unit/Feature/Browser, Concurrency serial) → self-review → commit identitas user, merge `--no-ff` staging dan kembali ke staging. Tanpa subagent, dokumen rencana terpisah, lock sesi (MT-T4.2-02), endpoint/controller/halaman/notifikasi atau DB manual.

**Cakupan:** sukses semua kolom/aktor/referensi/event/versi; pasien keenam kuota lima; ganda dan kapasitas seluruh sembilan status (harapan literal dari glossary); sesi mendatang/berjalan/tepat mulai/satu detik sebelum akhir; Closed/Cancelled/tepat akhir/sudah selesai; horizon tanggal lokal inklusif hingga 23:59:59 dan penolakan satu detik berikutnya, WIB/WITA/WIT berbeda UTC, config satu bulan, akhir Januari/29 Februari; multisession; pasien akun lain/offline/model sebelum pindah, sesi model lama setelah state/waktu/kapasitas berubah; prioritas pelanggaran; kegagalan event/versi membatalkan reservasi/appointment/event/versi. TC-39 membuat dua anggota melalui Action M1 lalu mendaftarkan ketiga pasien di sesi yang sama dengan No. RM masing-masing. Tidak menambah endpoint untuk menguji response HTTP sebelum microtask-nya; status 422 dan key/pesan diuji langsung pada ValidationException.

**Bukti TDD:** `php artisan test tests/Feature/Appointments/CreateOnlineAppointmentTest.php tests/Feature/Appointments/FamilyBookingTest.php` sebelum Action dibuat **merah**, exit 2: **29 test, 0 lulus, 27 error, 2 kegagalan, 2 assertion**, `Target class [App\Actions\Appointments\CreateOnlineAppointment] does not exist.`; log `storage/logs/mt-t4-2-01-red.log`. Sesudah Action dan lima template pesan dibuat, perintah yang sama **hijau**, exit 0: **29/29, 221 assertion, 2.678 ms**; log `storage/logs/mt-t4-2-01-green.log`. Sebelum bukti merah tersebut, kesalahan setup relasi `User::patients()` yang tidak tersedia diperbaiki menjadi query `Patient::where(account_user_id, owner.id)` seperti test keluarga M1; tidak ada perubahan harapan/assertion. Hambatan sandbox pada MySQL/port Pest diatasi dengan eskalasi; kegagalan sandbox tidak dihitung sebagai bukti TDD.

**F2:** `vendor/bin/pint --test` → `result: passed`; `vendor/bin/phpstan analyse --memory-limit=1G` → `result: passed, errors: 0`; `php artisan test --parallel --testsuite=Unit,Feature,Browser` → **1.939/1.939, 12.426 assertion, 64.198 ms**, exit 0 (`storage/logs/mt-t4-2-01-f2-parallel.log`); `php artisan test --testsuite=Concurrency` → **4/4, 82 assertion, 3.711 ms**, exit 0 (`storage/logs/mt-t4-2-01-f2-concurrency.log`); `npm run check` → 119 file format dan 112 file lint, tanpa warning/error; `npm run types:check` → exit 0; `npm run test` → **213/213 pada 24 file**, exit 0. Service WhatsApp tidak disentuh, dua pemeriksaannya tidak berlaku. Container `toothfairy-mysql` healthy; tidak ada perintah DB manual. Suite Pest membutuhkan eskalasi akses lokal, tanpa mengubah perintah F2.

**Hasil verifikasi dan review F3 sendiri:** kontrak Action dan lima key/pesan dicatat di 03 §2.2, rumus horizon tanggal lokal yang diselaraskan dengan D-98/D-105 di 03 §5.1, keputusan beserta koreksi orchestrator di D-116; tidak ada perubahan schema/route/enum atau tanda VERIFIKASI baru yang tertunda. Tujuh file sesuai izin, transaksi menyatukan referensi/insert/event/versi dan rollback terbukti; nama dari glossary, enum/scope kuota satu sumber, query agregat SQL, muatan hanya pasien terpilih, tidak ada respons HTTP/global auth/notifikasi/lock sesi/suppression/baseline baru. Tidak membuat subagent atau helper worker; tidak ada usulan atau penyimpangan di luar D-116. Bukti TC-39 pada microtask ini hanya Action/data; tampilan seluruh booking di akun tetap tiket halaman M4, penguncian dan bukti konkurensi booking tetap MT-T4.2-02, adaptor HTTP/Policy tetap MT-T4.2-03.

### MT-T4.1-02 — Event dan nomor referensi pendaftaran (10 Nov 2026, D-115)

- **Rencana dan sumber harapan:** PRD BOOK-06/QUEUE-10/§6.6B, glossary §8, schema §4.5/§4.6/§5.2, code style B4 dan kontrak D-115. Test dahulu pada `tests/Feature/Appointments/RecordAppointmentEventTest.php` dan `GenerateAppointmentReferenceTest.php`, merah → dua Action → hijau → F2 → self-review → commit/merge staging. Tidak ada subagent, endpoint/controller/notifikasi, perubahan schema/enum atau DB manual.
- **Cakupan 13 kasus:** status dan reorder mencatat aktor petugas maupun null/sistem, alasan, waktu UTC, asal/tujuan dan kolom jenis lain null; status awal asal null dan parameter opsional; seluruh atribut appointment/nomor antrean tetap; rollback kedua jenis event. Referensi tanggal sesi berbeda dari hari pembuatan, batas tengah malam WIB/WIT, urut global lintas cabang/sesi, urut terpisah per tanggal, 9999 → 10000, reservasi dan insert pada transaksi pemanggil tanpa transaksi tambahan, rollback insert/reservasi, dan guard tanpa transaksi.
- **Merah sebelum kode:** `php artisan test tests/Feature/Appointments` exit 2, **13 kasus, 0 lulus, 3 assertion, 3 failed + 10 errors**; pesan `Target class [App\Actions\Appointments\GenerateAppointmentReference] does not exist.` dan `Target class [App\Actions\Appointments\RecordAppointmentEvent] does not exist.`. Log lengkap `storage/logs/mt-t4-1-02-red.log`. Percobaan awal sandbox terhalang akses MySQL/port; perintah diulang dengan izin di luar sandbox, dan bukti merah ini berasal dari kelas yang memang belum ada.
- **Hijau:** perintah yang sama exit 0, keluaran `{"tool":"pest","result":"passed","tests":13,"passed":13,"assertions":44,"duration_ms":1843}` di `storage/logs/mt-t4-1-02-green.log`. Saat verifikasi pertama, empat snapshot mendeteksi perbedaan **urutan key array** factory vs hasil baca DB, tanpa perbedaan nilai; fixture di-refresh sebelum mengambil snapshot supaya perbandingan sebelum/sesudah sama-sama dari DB. Harapan nilai dan assertion identik tidak diubah.
- **F2 semuanya exit 0:** `vendor/bin/pint --test` → `passed`; `vendor/bin/phpstan analyse --memory-limit=1G` → `passed`, **0 errors**; `php artisan test --parallel --testsuite=Unit,Feature,Browser` → **1.910/1.910, 12.205 assertion**; `php artisan test --testsuite=Concurrency` → **4/4, 82 assertion**; `npm run check` → **119 files correctly formatted, no warnings or lint errors in 112 files**; `npm run types:check` → `tsc --noEmit` tanpa galat; `npm run test` → **24 file, 213 test lulus**. PHPStan awal terhalang socket lokal sandbox, diulang dengan izin dan lulus. Log lengkap: `storage/logs/mt-t4-1-02-f2-{pint,phpstan,pest,concurrency,check,types,vitest}.log`. WhatsApp tidak disentuh sehingga pemeriksaan service tidak berlaku.
- **Hasil verifikasi:** kontrak Action dicatat di system design §2.2, keputusan di D-115; penomoran memakai `ReserveNextNumber` yang sudah ada dan zona lewat `ClinicClock`. Diff diperiksa sendiri sesuai batas dispatch, tanpa temuan tambahan, usulan atau penyimpangan; microtask lain tidak dikerjakan.


### MT-T3.6-01 bagian A — Pengaturan kuota default backend (OPS-07, SCHED-07, D-108)

- Test baru `tests/Feature/Admin/SystemSettingManagementTest.php` mengikuti §3: **28 kasus** kontrak whitelist GET, perubahan integer termasuk batas 1/65535 dan string form, enum key termasuk key asing yang ada di DB, validasi Indonesia, role lain 403 sebelum validasi, admin berizin eksplisit, Superadmin dicabut izin, gerbang tamu/password/consent, setting hilang 404, audit whitelist tanpa subject, no-op dan rollback ketika audit gagal. Regresi SCHED-07 membaca halaman jadwal/sesi/onboarding sebelum/sesudah PATCH (5 → 12) dan memastikan seluruh atribut jadwal/sesi lama tetap.
- **Merah sebelum kode:** `php artisan test tests/Feature/Admin/SystemSettingManagementTest.php` → exit 1, `{"tool":"pest","result":"failed","tests":28,"passed":1,"assertions":61,"failed":27,"duration_ms":10861}` (`storage/logs/mt-t3-6-01-a-red.log`); endpoint GET/PATCH belum ada, contoh `Expected response status code [200] but received 404`. Satu kasus hilang-setting sudah sesuai 404. Percobaan pertama tertahan sandbox MySQL/socket Pest, kemudian perintah yang sama diulang dengan eskalasi sebelum kode; kegagalan sandbox tidak dihitung sebagai merah fitur.
- **Hijau terarah:** perintah sama → exit 0, `{"tool":"pest","result":"passed","tests":28,"passed":28,"assertions":296,"duration_ms":10634}` (`storage/logs/mt-t3-6-01-a-green.log`). Tidak mengubah harapan test agar cocok dengan implementasi.
- **Temuan PHPStan:** run awal satu `identical.alwaysFalse` pada perbandingan nilai JSON dan int; cast model Laravel 13 diinisialisasi constructor, sedangkan Larastan membaca model tanpa constructor dan mengira kolom string. Cast JSON Larastan juga dipetakan array, tidak mencakup scalar. Izin `msg_2cc3b29d1335` hanya PHPDoc class-level `@property mixed $value` pada SystemSetting untuk JSON scalar/array/null; runtime/cast/schema tetap, tanpa inline override/baseline/ignore. PHPStan sesudah anotasi → exit 0, `{"tool":"phpstan","result":"passed","errors":0}` (`mt-t3-6-01-a-phpstan-green.log`); Pint ulang exit 0. Tidak mengganti strict comparison atau membungkam galat dengan cast.
- **Ulang test terkait setelah izin anotasi model:** `php artisan test tests/Feature/Admin/SystemSettingManagementTest.php` → exit 0, `{"tool":"pest","result":"passed","tests":28,"passed":28,"assertions":296,"duration_ms":11759}` (`storage/logs/mt-t3-6-01-a-final-focus.log`); dijalankan sesudah suite penuh selesai agar database test bersama tidak bentrok.
- **F2 akhir, seluruhnya exit 0:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}` (`storage/logs/mt-t3-6-01-a-pint.log`); `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}` (`mt-t3-6-01-a-phpstan-green.log`); `php artisan test` → `{"tool":"pest","result":"passed","tests":2030,"passed":2030,"assertions":12395,"duration_ms":848972}` (`mt-t3-6-01-a-f2-pest.log`), mencakup Feature/Browser/Concurrency; `npm run check` → 117 file format, 110 file lint tanpa warning/error (`mt-t3-6-01-a-check.log`); `npm run types:check` → exit 0 (`mt-t3-6-01-a-types.log`); `npm run test` → 24 file, 210/210 (`mt-t3-6-01-a-vitest.log`). Semua log di `storage/logs/`, diabaikan git. PHPStan awal terhalang socket sandbox lalu perintah sama diulang dengan eskalasi; satu galat metadata kemudian diperbaiki sesuai izin di atas. Service WhatsApp tidak disentuh sehingga dua pemeriksaannya tidak berlaku. Review dilakukan sendiri sesuai dispatch, `git diff --check` bersih, tanpa test skip/perubahan harapan test lama. Usulan/penyimpangan: tidak ada; koreksi subject audit dan PHPDoc tercakup izin D-108.
- **Verifikasi kontrak:** `03-system-design.md` §2.2 memuat endpoint/nama route, props Resource, body/validasi/toast, transaksi/no-op, rencana serta **Kewajiban MT-T3.6-01 bagian B**. `07-security.md` §7 mendapat baris audit `system-settings`; subject null karena PK string vs subject_id bigint, identitas key tetap di properties sesuai koreksi D-108. Decision log D-108 mencatat seluruh izin/keputusan. Pembaca setting tanpa cache sudah dibuktikan lewat tiga halaman, tanpa perubahan pembaca/model runtime/jadwal lama. Bagian A belum membuat React atau Browser test baru; bagian B wajib melepas withoutVite/component false setelah halaman tersedia, melakukan Browser TDD dan cek 390/768/1440, kontras/fokus serta F2. Tidak ada verifikasi backend yang ditunda ke bagian B.

### MT-T3.6-01 bagian B — Halaman `admin/settings` (OPS-07, SCHED-07, D-109)

- Test baru `tests/Browser/SystemSettingFlowTest.php` (pola `*FlowTest`, §3): **21 kasus** — h1/judul/seksi (label + deskripsi kiri, field kanan, satu tombol Simpan), tata letak dua kolom ≥768px dan bertumpuk 390px, simpan + toast + nilai baru tampil + tersimpan di server, galat (kosong, 0, 65536, 2.5) dengan `aria-invalid`/`aria-describedby`/fokus ke field, galat hilang setelah diperbaiki, keyboard (Tab, Enter, fokus terlihat), 390/768/1440 tanpa scroll horizontal + satu h1 + target sentuh, menu sidebar (urutan, aktif, klik), role lain (pasien, asisten, dokter, admin tanpa izin) tidak melihat menu maupun halaman, admin berizin eksplisit melihatnya. `app-sidebar.test.tsx` +3 kasus (izin `settings.manage`).
- **Merah sebelum kode:** `php artisan test tests/Browser/SystemSettingFlowTest.php` → `{"tool":"pest","result":"failed","tests":21,"passed":4,"assertions":39,"failed":17}` (galat: `Unable to locate file in Vite manifest: resources/js/pages/admin/settings.tsx`; 4 kasus lulus = role lain memang tidak melihat apa pun). `npm run test -- resources/js/components/app-sidebar.test.tsx` → 2 gagal, 20 lulus. `SystemSettingManagementTest` setelah `withoutVite()`/`false` dilepas → `{"tool":"pest","result":"failed","tests":28,"passed":22,"failed":6}` (halaman belum ada).
- **Hijau terarah:** `SystemSettingFlowTest` → `{"tool":"pest","result":"passed","tests":21,"passed":21,"assertions":142}`; `SystemSettingManagementTest` (tanpa `withoutVite`, `component('admin/settings')`) → `passed 28/28, assertions 296`; `app-sidebar.test.tsx` → 22/22. Harapan test tidak diubah agar cocok dengan kode.
- **Penyesuaian test lama (D-109):** pemeriksaan "menu Pengaturan sistem tidak ada" dihapus dari `BranchManagementFlowTest`, `DoctorManagementFlowTest`, `UserManagementFlowTest`, `app-sidebar.test.tsx`; urutan menu admin di `DoctorManagementFlowTest` dan `UserManagementFlowTest` ditambah `nav-admin-settings`.
- **F2 akhir, seluruhnya exit 0:** `vendor/bin/pint --test` → passed; `vendor/bin/phpstan analyse --memory-limit=1G` → `errors:0`; `php artisan test` → `{"tool":"pest","result":"passed","tests":2051,"passed":2051,"assertions":12534,"duration_ms":1108046}`; `npm run check` → 119 file format, 112 file lint tanpa warning/error; `npm run types:check` → exit 0; `npm run test` → 213/213. Service WhatsApp tidak disentuh.
- **Cek UI:** hanya token (kelas `bg-card`, `text-muted-foreground`, `text-danger-foreground`, `border-border`, dst.), tanpa `dark:`; lebar 390/768/1440 tanpa scroll horizontal (ditegaskan di test); fokus terlihat (`box-shadow` ≠ none pada field dan tombol).




**MT-T2.6-02 bagian A — kontrak data toleransi halaman jadwal [D-95] (9 Nov 2026):** `Feature/Schedules/ScheduleLateTolerancePropsTest.php` mengikuti nama §3, memuat **13 test** dari PRD R-03/Q42, TC-13/14 dan ACCESS-07. Cakupan: whitelist per dokter, nilai aktif angka/null tanpa riwayat, nama akun aktor dokter/asisten/Superadmin dan pembaruan nama saat dibaca, causer null/terhapus/bukan User, UTC ISO, urutan created_at kemudian id, filter log/deskripsi/subject, konfirmasi nilai sama, perubahan subaction onboarding serta dokter/cabang luar scope. Bukti tanpa N+1: request satu lalu empat dokter dengan `Model::preventLazyLoading()`, tepat satu query activitylog per request dan jumlah seluruh query sama; query log dan pengaturan lazy loading dipulihkan setelah test.

**Perluasan kontrak test lama yang disetujui D-95:** pada test D-90 “halaman mengirim kontrak whitelist dan kapasitas awal dari pengaturan” di `PracticeScheduleManagementTest.php`, expected `doctors[]` hanya ditambah `late_after_minutes:null` dan `late_tolerance_last_change:null`. Semua assertion lama lainnya tetap. Endpoint PATCH, aturan scope dan perilaku audit D-85 tidak diubah.

**Merah bagian A (sebelum kode produk):** `php artisan test tests/Feature/Schedules/ScheduleLateTolerancePropsTest.php tests/Feature/Schedules/PracticeScheduleManagementTest.php` → exit 1, `{"tool":"pest","result":"failed","tests":68,"passed":54,"assertions":679,"duration_ms":28209,"failed":14}`; 13 test baru dan satu perluasan whitelist gagal karena props baru belum ada (`Property [doctors.0.late_after_minutes] does not exist` / `late_tolerance_last_change` tidak ada; whitelist kehilangan dua field). Log `storage/logs/mt-t2-6-02-a-red.log`. Percobaan sandbox sebelumnya terhalang MySQL/port Pest dan tidak dihitung sebagai merah fitur; perintah yang sama diulang dengan eskalasi sebelum implementasi.

**Hijau fokus bagian A:** perintah yang sama → exit 0, `{"tool":"pest","result":"passed","tests":68,"passed":68,"assertions":744,"duration_ms":27901}` (`storage/logs/mt-t2-6-02-a-green.log`). Tidak mengubah harapan test untuk mencocokkan implementasi.

**F2 bagian A:** `vendor/bin/pint --test` → exit 0, `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → exit 0, `{"tool":"phpstan","result":"passed","errors":0}` (`storage/logs/mt-t2-6-02-a-phpstan.log`); `php artisan test` → exit 0, `{"tool":"pest","result":"passed","tests":1665,"passed":1665,"assertions":9386,"duration_ms":694696}` (`storage/logs/mt-t2-6-02-a-f2-pest.log`), termasuk Feature/Browser/Concurrency; `npm run check` → exit 0, 97 file format dan 90 file lint tanpa warning/error (`mt-t2-6-02-a-check.log`); `npm run types:check` → exit 0 (`mt-t2-6-02-a-types.log`); `npm run test` → exit 0, 120/120 pada 17 file (`mt-t2-6-02-a-vitest.log`). Seluruh log di `storage/logs/`, diabaikan git. PHPStan awal terhalang port lokal EPERM lalu perintah yang sama diulang dengan eskalasi dan lulus; tidak ada suppression/baseline/perubahan perintah. `git diff --check` bersih; pemeriksaan service WhatsApp tidak berlaku karena service tidak disentuh.

**Kontrak/verifikasi bagian A:** `03-system-design.md` §2.2 memuat props D-90/D-95, pemilihan audit terakhir, null aktor, eager loading dan **Kewajiban MT-T2.6-02 bagian B**; keputusan/izin perluasan whitelist dicatat D-95 di decision log. Seluruh kebutuhan verifikasi data bagian A sudah dibuktikan test; tidak ada `[VERIFIKASI]` data yang tertunda. Bagian B tetap harus mengisi tab React dan menulis Browser/Vitest serta cek tampilan standar; bagian A hanya backend, sehingga cek UI baru tidak berlaku. Tidak ada schema/route/enum/permission/paket baru, perintah database manual, atau perubahan service WhatsApp. Review dilakukan sendiri sesuai dispatch tanpa subagent; usulan/penyimpangan: tidak ada.

**MT-T2.6-02 bagian B — tab Toleransi keterlambatan [D-96] (9 Nov 2026):** harapan dari design/06 §4, PRD §16.1 R-03/SCHED-14, kontrak D-85/D-95 dan teks D-96. Ditulis lebih dulu: 11 Browser test baru di `tests/Browser/ScheduleManagementFlowTest.php` (tab ber-URL + Kembali browser + tanpa tombol utama; nilai aktif/"Belum diatur" + nilai awal field; satu blok per dokter; pengubah terakhir dengan nama + zona klinik; nama null; tanpa riwayat → baris tidak tampil; simpan → toast + nilai aktif + pengubah terakhir + tetap di tab; galat 422 di bawah field dengan `aria-describedby` + fokus; keyboard + fokus terlihat; tanpa praktik; 390/768/1440 tanpa scroll horizontal + target sentuh) dan 4 Vitest di `schedule-options.test.tsx` (`scheduleTab`, `lateToleranceChangeText`, `lateToleranceCurrentText`). Satu harapan lama berubah atas izin D-96: test tab pertama kini `assertSeeIn(..., 'Toleransi keterlambatan')` menggantikan `assertDontSeeIn(..., 'Toleransi')` (D-91: disembunyikan hanya sampai microtask ini); harapan Vitest lama "late-tolerance → routine" diganti "→ late-tolerance" karena alasan yang sama.

**Merah MT-T2.6-02 bagian B:** `npm run test -- schedule-options` → `Tests 4 failed | 6 passed (10)` (`lateToleranceChangeText/lateToleranceCurrentText is not a function`, `scheduleTab` belum mengenali tab). `php artisan test tests/Browser/ScheduleManagementFlowTest.php --filter=...` → `{"tool":"pest","result":"failed","tests":14,"passed":1,"failed":13}`: tab/elemen `late-tolerance-*` tidak ditemukan, timeout 5000ms (`storage/logs/mt-t2-6-02-red.log`; satu test lulus karena keterangan "tanpa praktik" memang sudah tampil di tab lain).

**Hijau MT-T2.6-02 bagian B:** setelah `npm run build` (Browser test memakai `public/build`), `php artisan test tests/Browser/ScheduleManagementFlowTest.php` → `{"tool":"pest","result":"passed","tests":39,"passed":39,"assertions":366}` (`storage/logs/mt-t2-6-02-green.log`). Satu koreksi fixture (bukan harapan): `activity()->causedBy(null)` memakai pengguna yang sedang login, jadi pelaku null dikosongkan eksplisit lewat `causer_type/causer_id = null` (pola test D-95). `grep dark:`/hex/piksel mentah pada file baru kosong.

**F2 MT-T2.6-02 bagian B:** `vendor/bin/pint --test` → exit 0; `vendor/bin/phpstan analyse --memory-limit=1G` → exit 0, `errors:0`; `php artisan test` → exit 0, `{"tool":"pest","result":"passed","tests":1679,"passed":1679,"assertions":9494,"duration_ms":866661}` (`storage/logs/mt-t2-6-02-b-f2-pest.log`); `npm run check` → 98 file format bersih, 91 file lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → 17 file / 124 test lulus; `git diff --check` bersih. WhatsApp tidak berlaku. Tidak ada schema/route/enum/paket baru, perintah DB manual, atau perubahan backend.

**MT-T3.1-03 — selesai [D-91] (9 Nov 2026):** halaman `staff/schedules/index` beserta Browser/Vitest UI sudah digabung ke staging **`b4f8546`**; `tests/Browser/ScheduleManagementFlowTest.php` memuat **25 test** (juga terverifikasi hijau pada run Browser D-92: 25/25, 258 assertion). `withoutVite()` dan argumen `false` pada `component('staff/schedules/index', false)` sudah dilepas dari `PracticeScheduleManagementTest.php` serta bagian jadwal `PracticeScopeTest.php`, diverifikasi langsung dari file; `ensure_pages_exist` global tetap. Kewajiban sementara yang tercatat pada hasil backend MT-T3.1-02 di bawah sudah dipenuhi.

**D-93 — pesan jam selesai (9 Nov 2026):** test lebih dulu pada `PracticeScheduleManagementTest.php` (POST/PATCH, selesai sama/lebih awal) dan `AssignmentOnboardingTest.php` (HTTP jadwal baru serta Action onboarding, selesai sama/lebih awal). HTTP rutin memakai key `end_time`, HTTP onboarding `practice_schedules.0.end_time`, Action langsung `end_time`; seluruhnya mengharapkan persis **“Jam selesai harus setelah jam mulai.”** sesuai izin user. Penolakan tidak menyimpan jadwal/audit dan onboarding tetap PendingConfiguration, configured_at/toleransi tetap null; Action membuktikan rollback. Pesan terpusat `schedules.end_time_after_start`, termasuk pesan khusus FormRequest onboarding dengan izin tambahan `msg_f79259549df2`; aturan `after` dan `validation.after` global tidak berubah. Rujukan resmi: [pesan khusus FormRequest Laravel 13](https://laravel.com/docs/13.x/validation#customizing-the-error-messages).

**Merah D-93:** `php artisan test tests/Feature/Schedules/PracticeScheduleManagementTest.php tests/Feature/Assistants/AssignmentOnboardingTest.php --filter=D-93` sebelum implementasi → exit 1, `{"tool":"pest","result":"failed","tests":8,"passed":0,"assertions":46,"duration_ms":3667,"failed":8}` (`storage/logs/d93-red-action.log`); semuanya berbeda teks: expected “Jam selesai harus setelah jam mulai.”, actual “Jam selesai harus berupa tanggal setelah jam mulai.”. Run enam kasus HTTP sebelumnya juga merah (`d93-red.log`, 6 gagal/44 assertion); pembacaan key JSON bertitik pada test onboarding diperbaiki sebelum bukti merah final, tanpa mengubah harapan teks/key. Percobaan sandbox pertama terhalang MySQL/port lokal Pest; bukti merah di atas dari perintah eskalasi sebelum kode produk.

**Hijau fokus D-93:** `php artisan test tests/Feature/Schedules/PracticeScheduleManagementTest.php tests/Feature/Assistants/AssignmentOnboardingTest.php` → exit 0, `{"tool":"pest","result":"passed","tests":110,"passed":110,"assertions":950,"duration_ms":44080}` (`storage/logs/d93-targeted-green.log`); seluruh delapan regresi dan test lama kedua file lulus. Test Browser jadwal tidak memeriksa teks lama sehingga tidak diubah; tambahan file hanya FormRequest onboarding yang sudah mendapat izin.

**F2 dan VERIFIKASI D-93:** `vendor/bin/pint --test` → exit 0, `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → exit 0, `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → exit 0, `{"tool":"pest","result":"passed","tests":1634,"passed":1634,"assertions":8994,"duration_ms":674318}` (termasuk Browser dan Concurrency); `npm run check` → exit 0, 91 file format bersih / 84 file lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → exit 0, 15 file / 109 test lulus. Log lokal `storage/logs/d93-{pint,phpstan,f2-pest,check,types,vitest}.log` diabaikan git; PHPStan sempat terhalang TCP lokal sandbox lalu perintah yang sama dengan eskalasi lulus. MySQL healthy; tidak ada perintah DB manual. Dua pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh. Review sendiri sesuai larangan helper worker: delapan kasus membuktikan teks persis, key galat tetap serta tidak ada simpan/audit saat gagal; tidak ada perubahan global validation.after, schema, route, enum, permission atau UI. Kontrak system design §2.2, status MT-T3.1-03 dan D-93 diperbarui; tidak ada VERIFIKASI tertunda pada perubahan ini. Branch `feat/t3-1-jadwal-praktik` sudah fast-forward ke staging `181c9db` sebelum perubahan; commit dan merge --no-ff ke staging setelah F2 hijau. Usulan/penyimpangan di luar izin: **tidak ada**.

**MT-T2.5-02 — Halaman onboarding [D-94] (9 Nov 2026):** harapan dari design/06 §4 `staff/onboarding/show`, design/03 §8, PRD §11.2/ACCESS-05/TC-13, kontrak D-92 dan teks D-94. Ditulis lebih dulu: `tests/Browser/AssignmentOnboardingFlowTest.php` (18 test: h1/judul/praktik/pengantar, `<ol>` tiga langkah berurutan + status ikon + teks, nilai toleransi/Belum diatur, daftar jadwal pasangan + kosong, sidebar hanya Onboarding + Keluar tanpa Pengaturan akun termasuk menu user, pengalihan otomatis `/dashboard` dan `/settings/profile` ke show (MT-T2.5-02 butir 3), langkah kode tanpa assignment → galat/terima → show + toast D-83, checkbox mengubah status, tidak bisa dilewati (galat accepted + fokus), toleransi kosong dan tanpa jadwal aktif, sheet Tambah/Ubah lokal, selesai → dashboard + toast + assignment Active, galat baris jadwal D-93, keyboard, 390/768/1440); Vitest `components/onboarding/onboarding-options.test.tsx`, `components/user-menu-content.test.tsx`, dua kasus onboarding di `components/app-sidebar.test.tsx` (assertion lama tetap; mock hanya diberi `component`). Feature: `withoutVite()` + argumen `false` dilepas dari AssignmentOnboardingTest dan kasus toast AssistantInviteTest, assertion lain tetap.

**Merah MT-T2.5-02:** `npm run test` → 3 file gagal (`Failed to resolve import "@/components/onboarding/onboarding-options"`, link "Onboarding" tidak ada, "Pengaturan akun" masih tampil), 2 test gagal / 111 lulus. `php artisan test tests/Feature/Assistants/AssignmentOnboardingTest.php tests/Feature/Assistants/AssistantInviteTest.php tests/Browser/AssignmentOnboardingFlowTest.php` → `{"result":"failed","tests":140,"passed":117,"failed":23,"assertions":951}`: Feature `Unable to locate file in Vite manifest: resources/js/pages/staff/onboarding/show.tsx` / `Not a valid Inertia response`, Browser `Server Error` dan elemen tidak ditemukan. Log lokal `storage/logs/mt-t2-5-02-{vitest-red,red,red-summary}.log` (gitignored).

**Hijau MT-T2.5-02:** Browser file baru → `{"result":"passed","tests":18,"passed":18,"assertions":214}`. Selama implementasi tiga selektor test dipertegas tanpa mengubah harapan: `'main'`/`'main header'` bukan selektor CSS bagi plugin (jatuh ke pencarian teks) → `[data-test="content-sheet"] header`; judul langkah diperiksa pada `h2` langkah karena teks "Jadwal praktik" juga ada di kalimat lain; kuota diperiksa sebagai "Kuota default {n}" karena angka tunggal cocok ke dua elemen. Urutan galat pertama per baris di Vitest ditetapkan (urut field sheet) sebelum kode ditulis.

**F2 MT-T2.5-02:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → exit 0, `{"result":"passed","tests":1652,"passed":1652,"assertions":9208,"duration_ms":863375}`; `npm run check` → format bersih / lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → 17 file / 120 test lulus. Log `storage/logs/mt-t2-5-02-{f2-static,pest-full}.log`. WhatsApp tidak disentuh; tidak ada perintah DB manual. Cek UI 390/768/1440: tanpa scroll horizontal, satu h1 terlihat, target sentuh ≥44px ponsel, fokus terlihat (Browser test + tangkapan layar sementara yang sudah dihapus).

**MT-T2.5-01 — Onboarding assignment backend [D-92] (9 Nov 2026):** harapan dari PRD §4.3/ACCESS-05/07, TC-13/36, schema §3.7 dan design/06 `staff/onboarding/show`. Dataset GET/POST berparameter di IdorTest ditulis pertama, lalu `Feature/Assistants/AssignmentOnboardingTest.php`: toleransi wajib meski nilai lama ada, dua konfirmasi accepted wajib, minimal satu jadwal aktif dalam pasangan, jadwal nonaktif/dokter atau cabang lain tidak memenuhi, buat/ubah/aktifkan jadwal, field sisipan diabaikan, batas D-85/D-90, status lama dibaca ulang, tolak penyelesaian ulang Active/Revoked, scope/permission/nonaktif, audit ketiga Action dan rollback di tiap tahap, nilai sama tanpa audit subaction, sesi tetap, whitelist props tiga langkah, langkah kode, banyak Pending, global gate meski ada Active, pengecualian doctor/superadmin dan urutan gerbang password/consent. Resource + middleware tanpa halaman React; `withoutVite()` + `component('staff/onboarding/show', false)` sementara mengikuti kontrak, dihapus MT-T2.5-02.

**Merah MT-T2.5-01:** `php artisan test tests/Feature/Assistants/AssignmentOnboardingTest.php tests/Feature/Access/IdorTest.php` sebelum kode fitur → exit 2, `{"tool":"pest","result":"failed","tests":67,"passed":17,"assertions":70,"duration_ms":24164,"failed":4,"errors":46}`; `Route [staff.onboarding.complete/show/index] not defined` dan `Target class [App\Actions\Assistants\CompleteAssignmentOnboarding] does not exist`. Log lokal `storage/logs/mt-t2-5-01-red.log` (gitignored). Percobaan sandbox pertama gagal koneksi MySQL/port lokal Pest; bukti merah di atas berasal dari perintah yang sama dengan eskalasi sebelum implementasi.

**Hijau fokus MT-T2.5-01:** perintah dua file sama → exit 0, `{"tool":"pest","result":"passed","tests":67,"passed":67,"assertions":414,"duration_ms":27523}`, log `storage/logs/mt-t2-5-01-targeted.log`. Pada putaran implementasi awal, fixture snapshot mentah sebelum refresh berbeda urutan kolom/boolean PHP dengan data setelah dibaca MySQL; baseline fixture diperbaiki dengan refresh sebelum capture, tanpa mengubah harapan tidak ada perubahan. Typo jumlah field Resource diperbaiki dari 10 menjadi **9 field sesuai kontrak D-90**; tidak ada perubahan whitelist kontrak. PHPStan sempat menunjukkan tipe findOrFail dengan input mixed dapat berupa Collection; lookup ID tervalidasi memakai whereKey + firstOrFail agar selalu satu model, tanpa suppression/cast tipe palsu.


**Dampak gerbang MT-T2.5-01 (lanjutan D-92, disetujui orchestrator):** `php artisan test --testsuite=Feature` awal → exit 1, 996 test / 981 lulus / 15 gagal / 6158 assertion / 399693 ms (`mt-t2-5-01-feature.log`). Belum ada assertion lama diubah sebelum ask. Izin file/fixture Active dan koreksi harapan diterima pada `msg_418a3456e3bf`: fixture saja pada tujuh file kasus role assistant (Admin Branch/Doctor/UserManagementTest, Patients FamilyMemberTest, Ui SharedPropsTest, Assistants AssistantInviteTest, Schedules PracticeScheduleManagementTest); fixture Active dokter lain pada kasus Revoked/asisten lain tanpa assignment tersisa (RevokeAssignmentTest, DoctorLateToleranceTest, PracticeScheduleManagementTest). Assertion lama tetap, termasuk hitungan users/doctors/branches/audit; fixture dokter pada DoctorManagementTest dihapus eksplisit setelah request, tidak menghapus dokter yang dibuat endpoint, sehingga hitungan lama tetap bermakna.

**Assertion lama → baru yang disetujui (akibat langsung keputusan USER D-92):** (1) DoctorLateToleranceTest, dataset **pending** pada “asisten di luar scope aktif”: PATCH toleransi **404 → 403**, ditambah assertion Gate `updateLateTolerance` **404** (Gate juga diperiksa untuk dataset scope lain). (2) PracticeScheduleManagementTest, dataset **pending** pada “perubahan scope langsung menutup daftar dan tulis”: PATCH jadwal **404 → 403**, POST jadwal **404 → 403**, GET index Inertia `staff/schedules/index` berisi `practiceSchedules=[]/scheduleExceptions=[]/doctors=[]` **→ redirect staff.onboarding.show assignment pending**; tambah Gate `create/update` **404**. (3) AssistantInviteTest, “menerima kode membuat assignment perlu konfigurasi”: GET dashboard Inertia `hasFlash toast D-83` **→ GET dashboard redirect show, lalu GET show Inertia `component(staff/onboarding/show, false)` dan hasFlash toast yang sama**, dengan withoutVite + SystemSetting fixture. Seluruh assertion nilai/status/audit/teks dan dataset lain tetap. Orchestrator melaporkan koreksi harapan ini ke user; tidak ada perubahan diam-diam.

**Regresi toast MT-T2.5-01:** test baru `D-83/92: toast penerimaan undangan tetap sampai halaman onboarding setelah redirect gerbang` ditulis lebih dulu; `php artisan test tests/Feature/Assistants/AssignmentOnboardingTest.php --filter='toast penerimaan'` → exit 1, `{"tool":"pest","result":"failed","tests":1,"passed":0,"assertions":13,"duration_ms":1494,"failed":1}`, **“Inertia Flash Data is missing key [toast].”** (`mt-t2-5-01-flash-red.log`). Sumber penyebab diperiksa pada Inertia Laravel terpasang: middleware Inertia me-reflash respons redirect, tetapi gerbang berjalan sebelumnya; middleware gerbang kemudian meneruskan flash dengan API Inertia, tanpa mengubah controller/teks undangan. Perintah regresi yang sama sesudah perbaikan → exit 0, `{"tool":"pest","result":"passed","tests":1,"passed":1,"assertions":14,"duration_ms":1487}` (`mt-t2-5-01-flash-green.log`).

**Hijau seluruh file terdampak MT-T2.5-01:** `php artisan test tests/Feature/Assistants/AssignmentOnboardingTest.php tests/Feature/Access/IdorTest.php tests/Feature/Admin/BranchManagementTest.php tests/Feature/Admin/DoctorManagementTest.php tests/Feature/Admin/UserManagementTest.php tests/Feature/Patients/FamilyMemberTest.php tests/Feature/Ui/SharedPropsTest.php tests/Feature/Assistants/AssistantInviteTest.php tests/Feature/Assistants/RevokeAssignmentTest.php tests/Feature/Schedules/DoctorLateToleranceTest.php tests/Feature/Schedules/PracticeScheduleManagementTest.php` → exit 0, `{"tool":"pest","result":"passed","tests":425,"passed":425,"assertions":3302,"duration_ms":169813}`; log lokal `storage/logs/mt-t2-5-01-affected.log`. Semua fixture A/B dan perubahan harapan C/D hanya dalam izin lanjutan D-92.

**VERIFIKASI MT-T2.5-01:** `configured_at` UTC/status Active hanya setelah dua konfirmasi dan minimal satu jadwal aktif pasangan, props whitelist tiga langkah, pembatasan seluruh akun assistant (termasuk Active + Pending), pengecualian doctor/superadmin, urutan password/consent, IDOR 404, permission 403, audit atomik dan penerusan toast terverifikasi melalui 425 test file terdampak di atas. Tidak ada label VERIFIKASI tertunda pada bagian schema yang dirujuk; tidak ada perubahan schema/enum/permission atau paket baru. Kontrak route/props/payload/teks/gerbang/audit dan kewajiban UI dicatat di system design §2.2/§4, keputusan user tentang global gate dan izin test di D-92 beserta lanjutannya. Review dilakukan sendiri sesuai larangan helper worker; UI dan cek 390/768/1440 untuk halaman baru milik MT-T2.5-02, bukan backend ini. Tidak menyentuh WhatsApp atau menjalankan perintah database manual. Usulan/penyimpangan di luar izin: **tidak ada**.

**F2 penuh pertama MT-T2.5-01:** `php artisan test` → exit 1, `{"tool":"pest","result":"failed","tests":1626,"passed":1625,"assertions":8917,"duration_ms":665258,"failed":1}` (`storage/logs/mt-t2-5-01-f2-pest-first.log`, salinan run pertama sebelum log final ditulis ulang). Satu kegagalan: ScheduleManagementFlowTest, “menu Jadwal hanya untuk doctor/assistant dengan izin schedules.manage”, dataset assistant. Fixture hanya role assistant tanpa assignment, sehingga GET dashboard benar dialihkan gerbang D-92 ke langkah kode; fixture itu juga tidak punya SystemSetting sehingga render index melempar ModelNotFoundException. Penyebab bukan kontrak kapasitas yang harus diberi fallback: test menu perlu fixture Active agar mencapai dashboard sesuai cakupannya. Izin file Browser tambahan diminta sebelum mengubah fixture dan diterima melalui `msg_681a7d57d1b0` (lanjutan D-92); hanya assignment Active + configured_at untuk dataset assistant, seluruh assertion menu tetap tanpa perubahan/bypass/fallback.

**Hijau Browser terdampak MT-T2.5-01:** `php artisan test tests/Browser/ScheduleManagementFlowTest.php` setelah fixture yang disetujui → exit 0, `{"tool":"pest","result":"passed","tests":25,"passed":25,"assertions":258,"duration_ms":24001}` (`storage/logs/mt-t2-5-01-browser.log`); assertion menu D-91 tetap, file hanya bertambah tiga baris fixture Active pada dataset assistant.

**F2 akhir MT-T2.5-01 — seluruhnya hijau:** `vendor/bin/pint --test` → exit 0, `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → exit 0, `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` penuh sesudah fixture Browser yang disetujui → exit 0, `{"tool":"pest","result":"passed","tests":1626,"passed":1626,"assertions":8918,"duration_ms":677038}` (Unit, Feature, Concurrency, Browser); `npm run check` → exit 0, 91 file format bersih / 84 file lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → exit 0, 15 file / 109 test lulus. Log lokal `storage/logs/mt-t2-5-01-{pint,phpstan,f2-pest,npm-check,types-check,vitest}.log`; log Pest penuh pertama yang gagal tetap `mt-t2-5-01-f2-pest-first.log`, bukan ditimpa hasil hijau. Dua pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh; `git diff --check` bersih. Review akhir mencocokkan D-92/PRD/kontrak dengan implementasi dan test, tanpa helper worker. Seluruh perubahan file/fixture/harapan yang melampaui daftar awal sudah mendapat izin lanjutan D-92; tidak ada usulan atau penyimpangan di luar izin. Branch `feat/t2-5-onboarding-asisten` dari staging `b4f8546`; commit atas nama user dan merge --no-ff ke staging setelah bukti F2 ini, tanpa push/main/perubahan riwayat/DB manual.

**MT-T3.1-02 — CRUD jadwal rutin dan pengecualian, kontrak halaman [D-90] (9 Nov 2026):** sumber harapan PRD SCHED-03/04/11/13, ACCESS-11, BR-06, schema §4.1/4.2, security §4/7 serta TC-11/15/36/50. `Feature/Schedules/PracticeScheduleManagementTest.php` adalah file TC-15 bagian CRUD (generator tetap `GenerateSessionsTest.php` pada T3.2); test ditulis lebih dulu bersama dataset `route jadwal berparameter` di `IdorTest.php`, bagian jadwal `PracticeScopeTest.php` dan file baru `DoctorWithoutAssistantTest.php`. Mencakup buat/PATCH parsial/nonaktif/aktif kembali tanpa hapus, durasi/kapasitas positif dan batas penyimpanan, ISO 1–7, jam lokal HH:mm dan end > start termasuk PATCH salah satu jam, pengecualian unique scope+tanggal/abaikan diri sendiri, tanggal lampau dan alasan nullable, pasangan/pembuat tetap, whitelist input/props, setting awal kapasitas dari DB, scope pasangan dokter/cabang (empat kombinasi mencegah kebocoran silang), Active/PendingConfiguration/Revoked/perubahan role dan status dokter/cabang/praktik tanpa cache, pemulihan Superadmin berizin/admin tanpa scope, permission wajib pada lima route, login/password/consent, TC-50 tanpa asisten, audit exact before/after/aktor/subject satu transaksi dan rollback, nilai sama tanpa write/audit, model lama membaca nilai terbaru serta scope yang baru dicabut, konflik unique database menjadi 422 Indonesia. Perubahan jadwal tidak mengubah/menerbitkan sesi; tidak ada UI/onboarding/toleransi/DELETE. Kontrak lengkap dan kewajiban UI menghapus `withoutVite()`/`component(..., false)` hanya untuk halaman baru ada di system design §2.2.

**Merah MT-T3.1-02:** `php artisan test tests/Feature/Schedules/PracticeScheduleManagementTest.php tests/Feature/Access/PracticeScopeTest.php tests/Feature/Access/DoctorWithoutAssistantTest.php tests/Feature/Access/IdorTest.php` → exit 2, `{"tool":"pest","result":"failed","tests":80,"passed":29,"assertions":106,"duration_ms":31110,"errors":51}`; lima route jadwal belum terdaftar (`Route [staff.schedules.index/store/update] not defined`, juga `staff.schedule-exceptions.store/update`), dua Action belum ada (`Target class ... does not exist`). Log lokal `storage/logs/mt-t3-1-02-red.log` (gitignored). Percobaan sandbox sempat gagal koneksi MySQL/port Pest; bukti merah ini berasal dari perintah sama dengan eskalasi sebelum kode fitur.

**Hijau MT-T3.1-02:** perintah empat file yang sama → exit 0, `{"tool":"pest","result":"passed","tests":84,"passed":84,"assertions":698,"duration_ms":35620}` (`storage/logs/mt-t3-1-02-green.log`). Putaran pertama 80/80 lulus (686 assertion); review sendiri sesuai larangan helper worker menambah empat kasus. Test duplikat tanggal **di luar scope** sempat merah 422 alih-alih 404; pemeriksaan scope pada create pengecualian diperbaiki agar tetap berjalan ketika unique gagal (selama field pasangan sah), lalu 84/84 hijau. Pada run review juga ditemukan typo harapan terjemahan “sudah digunakan”; diperbaiki menjadi “sudah dipakai” sesuai teks `lang/id/validation.php` yang sudah ada dan kontrak D-90 (bukan mengubah requirement atau terjemahan agar cocok kode); jalur unique kini hijau. Log review `storage/logs/mt-t3-1-02-review-red.log` mencatat 4 kasus, 2 lulus/2 gagal sebelum koreksi. Dataset IDOR hanya bertambah untuk kedua PATCH; seluruh test lama tetap.

**F2 MT-T3.1-02:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → exit 0, `{"tool":"pest","result":"passed","tests":1546,"passed":1546,"assertions":8290,"duration_ms":636572}` (termasuk seluruh Browser dan Concurrency); `npm run check` → 85 file format bersih, 78 file lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → 14 file/95 test lulus, exit 0. Log lokal `storage/logs/mt-t3-1-02-{pint,phpstan,f2-pest,check,types,vitest}.log`, diabaikan git. Pint sempat meminta penataan import satu file test, lalu `pint --dirty` dan `pint --test` lulus; PHPStan/Pest sempat terhalang port/MySQL sandbox lalu perintah sama dengan eskalasi lulus. Tidak memakai suppression/baseline/perubahan konfigurasi, tidak menjalankan perintah DB manual, tidak menyentuh WhatsApp sehingga dua pemeriksaan service tidak berlaku; `git diff --check` bersih. Review dilakukan sendiri sesuai instruksi worker tanpa helper/subagent. Usulan baru atau penyimpangan yang belum disetujui: **tidak ada**; koreksi status scope dan perluasan izin file sudah disetujui D-90.

**VERIFIKASI MT-T3.1-02:** scope/validasi/audit/kontrak GET terverifikasi oleh Feature test di atas. Tidak ada label `[VERIFIKASI]` tertunda dalam bagian schema/security yang dirujuk; tidak ada perubahan schema/enum/permission, hanya lima route dan props baru. Koreksi 403 → 404 di luar scope disetujui orchestrator D-90 berdasarkan code style A6/security §4 butir 2, dicatat di microtask/system design/decision log; orchestrator melaporkan pertentangan ke user. Browser dan lebar 390/768/1440 milik MT-T3.1-03; microtask ini backend tanpa halaman React.

**MT-T3.1-01 — fondasi jadwal dan sesi [D-89] (9 Nov 2026):** sumber harapan adalah schema §1/§4.1–§4.3/§4.11 butir 1, ERD §2, glossary §5.3 dan §2.3 dokumen ini. `Feature/Database/PracticeSchedulesSchemaTest.php`, `ScheduleExceptionsSchemaTest.php`, `AppointmentSessionsSchemaTest.php` memeriksa kolom/null/default/unsigned/timestamp, unique/index/FK restrict, cast boolean/date/datetime/SessionState, factory valid, relasi dua arah dan state waktu/capacity. `current_appointment_id` unsigned bigint nullable tanpa FK sampai T4.1; tidak membuat `kind`, `lock_version`, atau `queue_service_states`. Rencana eksekusi yang disetujui: test merah → tiga migration/model/factory + relasi balik Doctor/Branch → test hijau → seluruh F2 → verifikasi target dev tanpa rahasia → tepat sekali `php artisan migrate:fresh` → tepat sekali `php artisan db:seed` sesuai izin lanjutan user → catat keluaran → commit dan merge staging. Tidak membuat dokumen rencana tambahan.

Kontrak D-89: `PracticeSchedule::doctor()/branch()/appointmentSessions()`, `ScheduleException::doctor()/branch()/createdByUser()`, `AppointmentSession::doctor()/branch()/practiceSchedule()`; `Doctor` dan `Branch` memiliki `practiceSchedules()/scheduleExceptions()/appointmentSessions()`. Relasi `Appointment` ditunda T4.1. Factory jadwal Senin 08:00–10:00 durasi 30 kapasitas 5 aktif; pengecualian besok reason null pembuat dokter pemilik; sesi manual besok 08:00–08:30 UTC kapasitas 5 Open pointer null versi 0. `running()` now−15 sampai now+15 menit, `finished()` now−60 sampai now−30 menit; tetap Open dan dinilai via `ClinicClock`, bukan state baru. `withCapacity(int $capacity)` hanya mengganti capacity; nilai fixture bukan konfigurasi bisnis baru.

**Bukti merah MT-T3.1-01:** `php artisan test tests/Feature/Database/PracticeSchedulesSchemaTest.php tests/Feature/Database/ScheduleExceptionsSchemaTest.php tests/Feature/Database/AppointmentSessionsSchemaTest.php` → exit 2, `result=failed, tests=43, passed=0, assertions=13, failed=13, errors=30`; kolom/index tabel belum ada dan `Class "App\Models\PracticeSchedule" not found` (juga dua model lainnya). Percobaan sandbox awal terhalang MySQL/port lokal; bukti merah ini berasal dari perintah sama dengan eskalasi, sebelum implementasi. Log lokal `storage/logs/mt-t3-1-01-red.log` (diabaikan git).

**Hijau MT-T3.1-01:** perintah tiga file yang sama → exit 0, `{"tool":"pest","result":"passed","tests":43,"passed":43,"assertions":116,"duration_ms":18027}` (`storage/logs/mt-t3-1-01-green.log`). Putaran implementasi pertama 42/43 lulus; satu fixture FK dokter tidak ada berhenti pada lookup pembuat default factory (`ModelNotFoundException`) sebelum insert. Fixture diberi `created_by_user_id` valid tersendiri (pola test undangan yang sudah ada), sehingga penolakan berasal dari constraint DB; harapan `QueryException` dan kontrak tidak diubah. `SessionState` yang sudah ada dipakai tanpa enum baru; `day_of_week` integer ISO sesuai schema. Review dilakukan sendiri sesuai instruksi worker tanpa subagent; kontrak schema tidak berubah dan tidak ada label `[VERIFIKASI]` terkait yang belum diperiksa di §4.1–§4.3/§4.11.

**F2 MT-T3.1-01:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → `{"tool":"pest","result":"passed","tests":1491,"passed":1491,"assertions":7698,"duration_ms":616890}` (termasuk Browser dan Concurrency); `npm run check` → 85 file format bersih, 78 file lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → 95/95 pada 14 file, exit 0. Log lokal `storage/logs/mt-t3-1-01-{phpstan,f2-pest,f2-check,f2-types,f2-vitest}.log` (diabaikan git). WhatsApp tidak disentuh sehingga dua pemeriksaan service tidak berlaku; `git diff --check` bersih. PHPStan/Pest sempat terhalang port/MySQL sandbox lalu perintah sama dijalankan dengan eskalasi sampai lulus, tanpa suppression/baseline/perubahan konfigurasi.

**Bukti DB dev MT-T3.1-01:** setelah seluruh test dan F2 hijau, bootstrap read-only memastikan environment local, driver mysql, database development yang diizinkan tanpa menampilkan rahasia. `php artisan migrate:fresh` dijalankan persis satu kali tanpa `--env`, exit 0, 23 migration DONE; sesudah sukses, `php artisan db:seed` dijalankan persis satu kali tanpa `--env`/`--class` sesuai izin tambahan user, exit 0, akun demo dibuat 9 dan dilewati 0. Keluaran lengkap kedua perintah:

```text
$ php artisan migrate:fresh
Dropping all tables .. 91.37ms DONE

 INFO Preparing database.

 Creating migration table .. 7.41ms DONE

 INFO Running migrations.

 0001_01_01_000000_create_users_table .. 20.06ms DONE
 0001_01_01_000001_create_cache_table .. 12.43ms DONE
 0001_01_01_000002_create_jobs_table .. 22.93ms DONE
 2026_11_07_111409_create_permission_tables .. 68.59ms DONE
 2026_11_07_112110_create_activity_log_table .. 14.64ms DONE
 2026_11_07_112312_create_media_table .. 16.39ms DONE
 2026_11_07_151910_update_users_table .. 49.64ms DONE
 2026_11_07_151911_create_clinics_table .. 5.01ms DONE
 2026_11_07_151912_create_branches_table .. 25.77ms DONE
 2026_11_07_152834_create_number_sequences_table .. 4.76ms DONE
 2026_11_07_152835_create_patients_table .. 41.06ms DONE
 2026_11_07_153652_create_consent_texts_table .. 18.04ms DONE
 2026_11_07_153653_create_consents_table .. 29.20ms DONE
 2026_11_07_153654_create_system_settings_table .. 14.82ms DONE
 2026_11_08_000000_drop_email_from_users_table .. 9.84ms DONE
 2026_11_08_052239_create_doctors_table .. 18.38ms DONE
 2026_11_08_052240_create_doctor_branches_table .. 29.02ms DONE
 2026_11_08_063000_create_doctor_assistant_invites_table .. 43.84ms DONE
 2026_11_08_063001_create_doctor_assistant_assignments_table .. 80.41ms DONE
 2026_11_08_063002_create_medical_edit_delegations_table .. 40.59ms DONE
 2026_11_09_070000_create_practice_schedules_table .. 28.50ms DONE
 2026_11_09_070001_create_schedule_exceptions_table .. 40.61ms DONE
 2026_11_09_070002_create_appointment_sessions_table .. 50.14ms DONE

$ php artisan db:seed
INFO Seeding database.

 Database\Seeders\RoleAndPermissionSeeder .. RUNNING
 Database\Seeders\RoleAndPermissionSeeder .. 359 ms DONE

 Database\Seeders\ClinicSeeder .. RUNNING
 Database\Seeders\ClinicSeeder .. 6 ms DONE

 Database\Seeders\ConsentTextSeeder .. RUNNING
 Database\Seeders\ConsentTextSeeder .. 3 ms DONE

 Database\Seeders\SystemSettingSeeder .. RUNNING
 Database\Seeders\SystemSettingSeeder .. 3 ms DONE

 Database\Seeders\DemoDataSeeder .. RUNNING
Akun demo dibuat: 9; dilewati: 0.
 Database\Seeders\DemoDataSeeder .. 1,832 ms DONE
```

File tambahan sesuai D-89: relasi balik di `app/Models/Doctor.php` dan `Branch.php`; dokumen `10-decision-log.md` (D-89 dan ringkasan status) serta §4 dokumen ini. Tidak ada perubahan kontrak schema/route/enum/permission, paket baru, Action/Controller/route, atau usulan/penyimpangan di luar izin; validasi CRUD tetap MT-T3.1-02 dan FK/relasi Appointment tetap T4.1.

**ACCESS-04/06/07/10, TC-36, MT-T2.7-01 bagian A [D-86] (8 Nov 2026):** dataset DELETE baru `staff.assistant-assignments.destroy` di `tests/Feature/Access/IdorTest.php` ditulis lebih dulu, disusul `tests/Feature/Assistants/RevokeAssignmentTest.php` sebelum implementasi. Test membuktikan Active/PendingConfiguration → Revoked; `revoked_at` UTC, configured_at/FK undangan/created_at tetap; input sisipan diabaikan; redirect index, flash toast dan props status Dicabut; audit access whitelist persis D-86. PATCH toleransi D-85 sukses sebelum cabut lalu 404 pada request berikutnya dengan nilai tetap, serta helper dan Gate pada objek user/dokter sama menolak tanpa refresh/reset cache. Assignment scope dokter/cabang/asisten lain tetap beroperasi. Delegasi Active scope sama (masa depan, tepat sekarang, kedaluwarsa) semuanya dicabut dengan timestamp sama dan audit masing-masing; scope lain/delegasi Revoked tetap; undangan ulang tidak menghidupkan delegasi lama. Kasus lain: dokter/cabang/praktik nonaktif atau praktik hilang tetap boleh dicabut, tanpa role dokter/profil/permission ditolak termasuk Superadmin/admin/asisten berizin, gerbang login/password/persetujuan, CSRF 419, cabut ulang 422 tanpa perubahan/audit baru, model pemanggil lama membaca status terbaru, kegagalan audit assignment/delegasi terakhir rollback seluruh data/audit. IDOR: dokter lain 404, tanpa hak kelola 403, ID hilang 404, tanpa perubahan data/audit. Total baru 25 kasus RevokeAssignment + 2 dataset IDOR; 9 kasus IDOR lama tetap.

**Bukti TDD MT-T2.7-01 bagian A:** `php artisan test tests/Feature/Assistants/RevokeAssignmentTest.php tests/Feature/Access/IdorTest.php` sebelum implementasi → **exit 2**, `{"tool":"pest","result":"failed","tests":36,"passed":9,"assertions":68,"failed":24,"errors":3}` (request pencabutan 404 karena endpoint belum ada, Action RevokeAssignment belum ada, nama route belum terdaftar). Log lokal `storage/logs/mt-t2-7-01-a-red.log`; percobaan sandbox sebelumnya ditolak MySQL/port Pest lalu diulang dengan eskalasi sebelum kode fitur ditulis, tidak dihitung sebagai merah fitur. Sesudah implementasi → **exit 0**, `{"tool":"pest","result":"passed","tests":36,"passed":36,"assertions":275}`; log `storage/logs/mt-t2-7-01-a-green.log`. Tidak mengubah harapan test untuk menyesuaikan kode.

**F2 akhir MT-T2.7-01 bagian A:** `vendor/bin/pint --test` → exit 0, `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → exit 0, `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → exit 0, `{"tool":"pest","result":"passed","tests":1420,"passed":1420,"assertions":7071,"duration_ms":549471}`, termasuk Feature/Browser/Concurrency dan 27 kasus baru; `npm run check` → exit 0, 84 file format dan 77 file lint tanpa warning/error; `npm run types:check` → exit 0; `npm run test` → exit 0, 95/95 pada 14 file. Log lokal `storage/logs/mt-t2-7-01-a-f2-pest.log`, `mt-t2-7-01-a-phpstan.log`, `mt-t2-7-01-a-f2-{pint,check,types,vitest}.log` (diabaikan git). PHPStan awal membutuhkan eskalasi port lokal dan koreksi PHPDoc model yang disetujui; hasil akhir 0 error dengan perintah F2 yang sama, tanpa suppression. MySQL healthy, diff bersih; service WhatsApp tidak disentuh sehingga pemeriksaan service tidak berlaku; UI baru/cek 390–768–1440 merupakan bagian B. Tidak menjalankan artisan database manual, tidak menambah paket, tidak mengubah React/Browser/Resource, tidak ada push atau perubahan riwayat git.

**Kontrak/verifikasi MT-T2.7-01 bagian A:** D-86 mencatat seluruh keputusan koordinator, termasuk dasar cascade PRD ACCESS-06 yang sebelumnya belum tertulis; system design §2.2 mencatat route/binding/Policy/Action/teks/flash/audit serta kontrak bagian B tanpa tambahan props/Resource. Schema §3.7/§4.8.4 dan security §4/§7 diselaraskan tanpa migration/schema/enum/permission baru; `php artisan route:list --name=staff.assistant-assignments --except-vendor` membuktikan tepat satu DELETE `/staff/assistant-assignments/{assignment}`, dan tidak ada [VERIFIKASI] terkait yang tertinggal. PHPStan sempat gagal 3 error hasil cast enum/tanggal MedicalEditDelegation dianggap string; setelah izin koordinator, model hanya ditambah import CarbonImmutable dan PHPDoc status/valid_until/revoked_at sesuai cast yang sudah ada, tanpa suppression/baseline/inline @var atau perubahan perilaku. Batas file tambahan disetujui: FormRequest/Policy/terjemahan/IdorTest/dokumen kontrak serta PHPDoc model delegasi; tidak mengubah React/Browser/Resource/service. Review dilakukan sendiri sesuai instruksi worker tanpa subagent; tombol/dialog/Browser baru tetap bagian B, tidak ada usulan atau penyimpangan di luar izin.

**Bagian B MT-T2.7-01 (tombol Cabut + dialog konfirmasi `staff/assistants/index`, 8 Nov 2026) [D-87]:** 13 test baru di `tests/Browser/AssistantInviteFlowTest.php`: tombol Cabut hanya pada baris Aktif/Perlu Konfigurasi (tidak pada Dicabut, tidak pada tabel undangan; `aria-label` memuat nama; outline merah `#991B1B` di latar putih), dialog menyebut nama asisten + cabang + akibat dan tombol Kembali/Cabut asisten (destructive `#DC2626`, fokus awal di Kembali), Kembali tidak mengubah data dan fokus kembali ke pemicu, konfirmasi → toast server + badge "Dicabut" + tombol hilang + `revoked_at` terisi + baris lain tetap + fokus ke judul seksi (dua dataset: aktif, perlu konfigurasi), permintaan DELETE tunggal ke `/staff/assistant-assignments/{id assignment}`, alur keyboard (Enter buka, fokus terkurung, Esc tutup + fokus kembali; Tab ke Cabut asisten + Enter), galat 422 `assignment` sebagai alert di dalam dialog + baris menyegarkan ke Dicabut, 390/768/1440 tanpa scroll horizontal + target sentuh (44px ponsel, 32px baris desktop, 44/40px tombol dialog) + urutan tombol + dialog ≤480px, dan tombol di dalam baris ponsel. Satu test lama D-84 ("tanpa tombol cabut assignment maupun cabut undangan") diganti menjadi "tabel undangan tidak punya tombol cabut undangan" karena fitur ini memang menambah tombol (D-87 butir 7). Satu tes keyboard sempat salah tulis di test (`keys('[role="dialog"]', ['Tab'])` memfokuskan elemen itu dulu); harapan tidak diubah, hanya titik awal Tab menjadi tombol Kembali. **Bukti merah:** `php artisan test tests/Browser/AssistantInviteFlowTest.php --filter="ACCESS-06|D-84, D-87|D-87"` sebelum implementasi → exit 1, `{"tool":"pest","result":"failed","tests":14,"passed":1,"failed":13}` (tombol/dialog belum ada; yang lulus hanya cek tanpa tombol cabut undangan); log `storage/logs/mt-t2-7-01-b-red.log`. **Hijau:** berkas yang sama → exit 0, `{"tool":"pest","result":"passed","tests":36,"passed":36,"assertions":384}`; log `storage/logs/mt-t2-7-01-b-green2.log` (`green1` = satu kegagalan test keyboard di atas). **F2 akhir bagian B:** `vendor/bin/pint --test` → exit 0; `vendor/bin/phpstan analyse --memory-limit=1G` → exit 0, `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → exit 0, `{"tool":"pest","result":"passed","tests":1433,"passed":1433,"assertions":7211,"duration_ms":649570}`; `npm run check` → exit 0 (85 file terformat, 78 file tanpa lint); `npm run types:check` → exit 0; `npm run test` → exit 0 (Vitest 95/95); `npm run build` → exit 0. Tanpa Vitest baru (komponen tidak punya logika di luar Browser test). Log `storage/logs/mt-t2-7-01-b-*.log`.

**TC-14, SCHED-14, Q42, TC-36, MT-T2.6-01 [D-85] (8 Nov 2026):** `tests/Feature/Schedules/DoctorLateToleranceTest.php` ditulis sebelum implementasi; asisten A pada cabang pertama mengisi 15 lalu asisten B pada cabang kedua mengganti 30, tetap satu baris dokter/satu nilai 30 dan dua audit `doctor-settings` dengan aktor, subject dokter, waktu, description serta properties before/after persis D-85. Cakupan lain: dokter tanpa asisten/cabang, batas 1/65535 dan integer string, required/null/kosong/nol/negatif/pecahan/teks/array/overflow, pesan Indonesia dan JSON 422, whitelist field, nilai sama tanpa write/audit, scope asisten (PendingConfiguration/Revoked/assignment akun lain/role dicabut/praktik hilang atau nonaktif/cabang atau dokter nonaktif), perubahan akses langsung tanpa cache relasi, dokter nonaktif, Superadmin berizin untuk pemulihan, admin berizin tanpa scope, permission dicabut untuk dokter/asisten/Superadmin, tamu serta gerbang password/consent. Action diuji dengan model lama agar before audit berasal dari database terbaru, dan kegagalan audit harus rollback nilai/timestamp. Dataset route PATCH berparameter di `IdorTest.php` ditulis lebih dulu: pergantian ID ke dokter lain oleh pemilik dokter/asisten → 404 tanpa perubahan/audit, tanpa permission → 403, ID hilang → 404. Tidak membuat UI/onboarding (MT-T2.6-02/T2.5 menunggu M3).

**Bukti TDD MT-T2.6-01:** `php artisan test tests/Feature/Schedules/DoctorLateToleranceTest.php tests/Feature/Access/IdorTest.php` sebelum implementasi → **exit 2**, `{"tool":"pest","result":"failed","tests":45,"passed":17,"assertions":86,"duration_ms":17244,"failed":25,"errors":3}`. Penyebab fitur: request TC-14 menerima 404 karena endpoint belum ada (harapan redirect sukses); `Target class [App\Actions\Schedules\UpdateDoctorLateTolerance] does not exist.`; `Route [staff.doctors.late-tolerance.update] not defined.` Sesudah implementasi → **exit 0**, `{"tool":"pest","result":"passed","tests":45,"passed":45,"assertions":267,"duration_ms":20373}`. Log lokal `storage/logs/mt-t2-6-01-{red,green}.log` diabaikan git. Percobaan awal dalam sandbox ditolak akses MySQL/port Pest, lalu perintah yang sama diulang dengan eskalasi sebelum implementasi; hambatan lingkungan tidak dihitung sebagai merah fitur. Koreksi penulisan test sebelum implementasi mengikuti kontrak yang sudah ada: nama route gerbang `consent.edit` dan kapitalisasi `:Attribute` pada pesan validasi Indonesia; tidak mengubah harapan bisnis untuk mencocokkan kode.

**F2 MT-T2.6-01:** `vendor/bin/pint --test` → exit 0, `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → exit 0, `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → exit 0, `{"tool":"pest","result":"passed","tests":1393,"passed":1393,"assertions":6836,"duration_ms":576778}`, mencakup Feature/Browser/Concurrency serta TC-14/36 baru; `npm run check` → exit 0, 84 file format dan 77 file lint tanpa warning/error; `npm run types:check` → exit 0; `npm run test` → exit 0, 95/95 pada 14 file. Log lokal lengkap Pest `storage/logs/mt-t2-6-01-f2-pest.log`, PHPStan `storage/logs/mt-t2-6-01-phpstan.log` (diabaikan git). PHPStan awal terhalang port lokal EPERM dalam sandbox lalu perintah yang sama diulang dengan eskalasi; hasil akhirnya 0 error, tanpa suppression atau perubahan perintah F2. MySQL healthy dan `git diff --check` bersih. Pemeriksaan service WhatsApp tidak berlaku karena service tidak disentuh; tidak ada pekerjaan tampilan, sehingga cek UI baru tidak berlaku.

**Kontrak/verifikasi MT-T2.6-01:** keputusan orchestrator D-85 dan ringkasan status dicatat di decision log §1; endpoint, otorisasi, payload, redirect/flash, audit dan rencana eksekusi untuk konsumen UI MT-T2.6-02 ditulis di system design §2.2. `php artisan route:list --name=staff.doctors.late-tolerance --except-vendor` menampilkan tepat satu PATCH `/staff/doctors/{doctor}/late-tolerance`. Tidak ada perubahan schema/enum/permission/paket, tidak ada `[VERIFIKASI]` terkait yang tersisa, dan tidak menjalankan perintah database manual. File tambahan sesuai izin dispatch/D-85: `app/Policies/DoctorPolicy.php`, `lang/id/doctor-settings.php`, atribut pada `lang/id/validation.php`, `tests/Feature/Access/IdorTest.php`, serta dokumen 03/08/10. Review dilakukan sendiri sesuai instruksi worker tanpa subagent; tidak ada usulan atau penyimpangan lain.

**Audit TC-36, ACCESS-07, NFR-12, MT-T2.3-02 (8 Nov 2026):** inventaris membandingkan Pekerjaan 1–3 microtask dengan code style B6, security §4, system design §4, dan baris TC-36 di bawah. Seluruh butir untuk route yang sudah tersedia telah dipenuhi:

1. **Dataset route berparameter:** `php artisan route:list --except-vendor` menampilkan 22 route; hanya PATCH `/admin/branches/{branch}` dan PATCH `/family-members/{patient}` yang berparameter. `tests/Feature/Access/IdorTest.php:8–28` mencakup cabang tanpa permission (403), ID hilang (404), dan data tidak berubah; `:30–61` mencakup pasien akun lain/offline/ID hilang (404), data tidak berubah, serta akun asal langsung kehilangan akses setelah pasien pindah. Tidak ada route berparameter yang belum masuk dataset.
2. **Kerangka Policy tanpa bypass Superadmin:** `app/Policies/BranchPolicy.php:10–22`, `DoctorPolicy.php:9–16`, dan `UserPolicy.php:9–16` memeriksa permission Spatie sesuai kontrak admin D-76/D-78/D-80; `PatientPolicy.php:11–27` menggabungkan role, permission, dan scope kepemilikan. Pencarian `Gate::before`, `function before`, dan `->before(` pada `app`, `bootstrap`, serta `routes` tidak menemukan bypass global/lokal. Test yang sudah ada menolak Superadmin setelah permission dicabut: `tests/Feature/Admin/BranchManagementTest.php:172–178`, `DoctorManagementTest.php:262–268`, dan `UserManagementTest.php:179–185`. Scope praktik `app/Models/User.php:47–67` dan `tests/Feature/Access/PracticeScopeTest.php` sudah dibuat MT-T2.3-01 [D-82]; belum ada route praktik/medis yang memerlukan penggabungan scope tersebut di Policy.
3. **Policy pasien memakai `ownsPatient`:** `app/Policies/PatientPolicy.php:21–27` memakai helper `app/Models/User.php:42–44` dengan perbandingan ID ketat. Endpoint PATCH keluarga memanggil Policy melalui `app/Http/Requests/Patient/UpdatePatientIdentityRequest.php:14–16`; `tests/Feature/Patients/OwnsPatientTest.php:6–33` dan dataset IDOR keluarga membuktikan kepemilikan, perpindahan akun, dan penolakan akses di luar scope.

**TDD MT-T2.3-02:** atas persetujuan orchestrator sesudah inventaris, microtask diselesaikan sebagai audit, tanpa test merah baru. Tidak menulis/mengubah kode fitur atau test karena seluruh butir sudah dipenuhi MT-T1.9-01, MT-T2.2-01..03, dan MT-T2.3-01; bukti merah → hijau masing-masing tetap dicatat pada microtask pembuat fitur. Tidak membuat test palsu atau mengubah harapan test yang sudah ada. Policy model praktik/medis dibuat oleh microtask tiket masing-masing ketika route/controller terkait dibuat; dataset `IdorTest` untuk route berparameter ditambah lebih dulu dan dijalankan merah sebelum implementasi [TC-36, D-36], lalu kelengkapannya dicek di T9.3. Hanya catatan audit ini yang diperbarui; tidak ada kontrak schema/route/enum/permission yang berubah atau `[VERIFIKASI]` baru yang tertunda.

**F2 MT-T2.3-02:** `vendor/bin/pint --test` → exit 0, `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → exit 0, `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → exit 0, `{"tool":"pest","result":"passed","tests":1261,"passed":1261,"assertions":5699,"duration_ms":519721}`, termasuk `IdorTest`, test Policy/permission/kepemilikan/scope yang disebut di atas, Browser, dan Concurrency. Percobaan Pest awal terhalang port lokal (`PortNotFoundException`) dalam sandbox, lalu perintah yang sama diulang dengan eskalasi; kegagalan lingkungan tersebut bukan bukti merah fitur. Log hasil Pest lokal `storage/logs/mt-t2-3-02-f2-pest.log` diabaikan git. `npm run check` → exit 0, 82 file format dan 75 file lint bersih tanpa warning; `npm run types:check` → exit 0; `npm run test` → exit 0, 88/88 test pada 14 file. `docker compose ps` menunjukkan MySQL healthy; `git diff --check` bersih. Pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh; tidak ada pekerjaan UI baru. Penyimpangan yang disetujui: **microtask diselesaikan sebagai audit, tanpa test merah baru**; usulan lain: tidak ada.

**TC-11 bagian scope, ACCESS-04/05/06/07/11, MT-T2.3-01 [D-82] (8 Nov 2026):** `tests/Feature/Access/PracticeScopeTest.php` ditulis sebelum implementasi `User::canOperatePractice`. Dua dokter dan dua cabang membuktikan dokter hanya mengoperasikan praktiknya, dengan maupun tanpa asisten; asisten hanya pasangan assignment `Active` miliknya dan dapat memiliki beberapa assignment. Fixture asisten mencakup empat pasangan praktik aktif agar penolakan cabang/dokter lain benar-benar menguji batas assignment, serta assignment milik akun lain agar pemeriksaan ID asisten tidak terlewati. Role patient/admin/asisten tanpa assignment dan akun yang bukan lagi asisten ditolak. Relasi praktik/cabang nonaktif, relasi praktik tidak ada, serta perubahan assignment menjadi `PendingConfiguration`/`Revoked` ditolak; perubahan diperiksa dengan objek user/dokter/cabang yang sama dan relasi yang sudah dimuat untuk membuktikan query tanpa cache. Superadmin diterima untuk operasional, termasuk pasangan praktik/cabang nonaktif atau tanpa relasi; akses medis tetap melalui Policy/permission tersendiri sesuai system design §4. Status akun tidak diperiksa ulang di helper sesuai D-82. Tidak menulis bagian jadwal TC-11, TC-50, route atau Policy baru.

**Bukti TDD MT-T2.3-01:** `php artisan test tests/Feature/Access/PracticeScopeTest.php` sebelum implementasi → **exit 2, `{"tool":"pest","result":"failed","tests":18,"passed":0,"assertions":0,"duration_ms":7241,"errors":18}`**, penyebab `Call to undefined method App\Models\User::canOperatePractice()`. Setelah implementasi dan penguatan fixture tanpa mengubah harapan test → **exit 0, `{"tool":"pest","result":"passed","tests":18,"passed":18,"assertions":58,"duration_ms":7938}`**. Log lokal `storage/logs/mt-t2-3-01-{red,green}.log` diabaikan git. Percobaan awal terhalang MySQL/port Pest EPERM dalam sandbox lalu diulang dengan eskalasi sebelum implementasi; kegagalan lingkungan tidak dihitung sebagai bukti merah fitur. Kontrak D-82 dicatat di decision log §1 dan ringkasannya, system design §4 serta security §4; tidak mengubah schema/enum/paket dan tidak menjalankan perintah database manual.


**F2 MT-T2.3-01:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → **exit 0, `{"tool":"pest","result":"passed","tests":1261,"passed":1261,"assertions":5699,"duration_ms":515766}`**, termasuk Browser dan Concurrency; `npm run check` → 82 file format dan 75 file lint bersih tanpa warning; `npm run types:check` → exit 0; `npm run test` → **88/88 pada 14 file**, exit 0. PHPStan awal terhalang port lokal EPERM, lalu perintah yang sama dengan eskalasi lulus tanpa suppression/baseline/perubahan konfigurasi. Log lokal `storage/logs/mt-t2-3-01-f2-{pest,phpstan}.log` diabaikan git. `docker compose ps` menunjukkan MySQL healthy; `git diff --check` bersih. Pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh; pemeriksaan UI baru tidak berlaku karena backend murni. Tidak ada `[VERIFIKASI]` yang tertunda untuk microtask ini; usulan/penyimpangan di luar keputusan D-82: tidak ada.

**ACCESS-08/09, DL-38, MT-T2.2-03 bagian A [D-80] (8 Nov 2026):** `tests/Feature/Admin/UserManagementTest.php` menguji GET/POST `/admin/users`, semua akun lintas role/status urut ID, role chip berlabel dan urut nama, akun tanpa role, HP normalisasi, status/label enum serta login terakhir ISO UTC/null lewat whitelist Resource. Tulis test sebelum kode; validasi field wajib/batas nama 150/tipe/format/variasi HP/unik global termasuk akun nonaktif, tambahan field privilege/status/assignment diabaikan, akun asisten aktif wajib ganti password tanpa assignment/pasien/dokter/consent, toast bernama, dua audit exact properties/aktor/subject, tidak ada kredensial pada respons/audit dan tidak ada penulisan log aplikasi, rollback saat audit auth/access gagal, tamu/permission salah/admin eksplisit/Superadmin tanpa bypass, gerbang password/consent dan login pertama. Tidak ada route berparameter baru, dataset TC-36 tidak bertambah. Test kontrak halaman sementara memakai `withoutVite()` + `component('admin/users', false)`; bagian B wajib menghapus keduanya setelah halaman/aset dibuat.

Bukti TDD bagian A:
- Merah: `php artisan test tests/Feature/Admin/UserManagementTest.php` → **exit 2, `result=failed, tests=31, passed=0, assertions=37, failed=29, errors=2, duration_ms=12276`**; GET menghasilkan `Expected response status code [200] but received 404`, POST 404, Action belum tersedia dan tidak ada akun baru untuk dua assertion `sole()`. Log lokal `storage/logs/mt-t2-2-03-a-red.log` (diabaikan git). Percobaan sandbox sebelumnya terblokir MySQL/socket EPERM sehingga diulang dengan eskalasi sebelum implementasi; kegagalan lingkungan tidak dihitung sebagai merah fitur.
- Hijau akhir terarah: perintah sama → **exit 0, `result=passed, tests=31, passed=31, assertions=229, duration_ms=12982`**, log `storage/logs/mt-t2-2-03-a-green.log`. Review mempertegas assertion kebocoran: setiap nilai diperiksa terpisah (negasi `toContain` variadik Pest hanya membuktikan tidak semua nilai ada); fixture HP alur sukses tidak mengandung substring konstanta, tanpa perubahan harapan bisnis. File lain yang mengikuti pola negasi variadik tidak diubah karena di luar tugas.

**F2 MT-T2.2-03 bagian A:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → **exit 0, `result=passed, tests=1223, passed=1223, assertions=5488, duration_ms=490088`** (termasuk Browser lama dan Concurrency); `npm run check` → 78 file format dan 71 file lint bersih tanpa warning; `npm run types:check` → exit 0; `npm run test` → **81/81 pada 13 file**, exit 0. Log lokal Pest `storage/logs/mt-t2-2-03-a-f2-pest.log`, PHPStan `storage/logs/mt-t2-2-03-a-phpstan.log` (diabaikan git). PHPStan awal terhalang port lokal EPERM; setelah eskalasi menemukan tipe koleksi role dan match belum lengkap, diperbaiki memakai `getRoleNames()` bertipe string serta exception eksplisit bila role di luar glossary ditemukan, tanpa suppression/baseline/perubahan konfigurasi. Pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh. `docker compose ps` menunjukkan MySQL healthy; `php artisan route:list --path=admin/users --json` membuktikan tepat GET/HEAD + POST bernama `admin.users.index/store`, middleware `web` + `auth`; tanpa endpoint ubah/hapus. `git diff --check` bersih; D-80 dan ringkasan decision log diperbarui, kontrak bagian B di system design §2.2, verifikasi hash/gerbang/audit di security §2.1. Bagian A tidak menyentuh `resources/js` atau `tests/Browser`; belum ada pemeriksaan UI baru. Usulan/penyimpangan baru di luar D-80: tidak ada; temuan tertunda D-80: semua akun masih tanpa pagination/cari sampai T8.3, serta pola negasi variadik pada test lama hanya dilaporkan tanpa diperbaiki di luar tugas.

**Bagian B (halaman `admin/users` versi awal, 8 Nov 2026) [D-81]:** `tests/Browser/UserManagementFlowTest.php` (h1/judul, tombol utama, kolom tabel, nomor HP `0…` berkelompok, chip role berlabel + tanpa role "—", badge status, login terakhir terformat/"Belum pernah masuk", urut ID, tanpa cari/filter/nonaktif/reset, sheet tambah + keterangan role Asisten, toast bernama + baris baru dengan chip "Asisten", halaman tidak memuat password sementara, galat di bawah field + `aria-describedby` + fokus, HP sudah dipakai, fokus terkunci/Esc/kembali ke pemicu, keyboard Enter, 390/768/1440 tanpa scroll horizontal + target sentuh, daftar di ponsel, grup Administrasi urut Pengguna → Cabang → Dokter, menu per izin `users.manage`); Vitest `format-phone.test.tsx`, `formatDateTime` di `format-date.test.tsx`, dan blok Administrasi `app-sidebar.test.tsx` (tiga item + izin masing-masing). `withoutVite()` dan argumen `false` pada `component('admin/users', false)` dihapus dari `tests/Feature/Admin/UserManagementTest.php`; assertion lain tetap. Tiga penyesuaian test lama atas persetujuan orchestrator (urutan/isi menu berubah): `BranchManagementFlowTest` dan `DoctorManagementFlowTest` (hapus `assertDontSeeIn 'Pengguna'`; urutan menjadi users, branches, doctors), `app-sidebar.test.tsx`. **Bukti merah:** `php artisan test tests/Feature/Admin/UserManagementTest.php tests/Browser/UserManagementFlowTest.php` → 51 test, 33 lulus, **18 gagal** (contoh: `Unable to locate file in Vite manifest: resources/js/pages/admin/users.tsx`); `npm run test` → **5 gagal** dari 85 pada 3 file (`formatPhone`/`formatDateTime` belum ada, link "Pengguna" tidak ada). Log lokal `storage/logs/mt-t2-2-03-b-red-{pest,vitest}.log`. **Hijau:** 51/51, 384 assertion (`mt-t2-2-03-b-green.log`); Vitest 88/88. Cek visual 390 dan 1440 lewat screenshot sementara (dihapus); nama panjang + tiga chip role di 390 dirapikan dengan batas lebar sel role.

**Bagian B (halaman `staff/assistants/index`, 8 Nov 2026) [D-84]:** `tests/Browser/AssistantInviteFlowTest.php` (h1/judul, h2 seksi, tombol utama, header kolom, state kosong dua tabel, tombol nonaktif + alasan tanpa cabang aktif, tabel asisten + badge `AssignmentStatus` + "Sejak" di zona cabang, tabel undangan + `********` + badge `InviteStatus` + kedaluwarsa dengan singkatan WIB/WITA + status Kedaluwarsa dari server, tanpa tombol cabut, dialog dua tahap: cabang tanpa nilai awal + masa berlaku 7, kode 8 karakter sekali (24px `tabular-nums`) + Salin (stub clipboard karena Chromium headless menolak izin) + dua peringatan + toast + baris baru `********` Menunggu, hash kode = SHA-256 kode di layar, kode tidak ada di HTML/URL/history/localStorage/sessionStorage setelah Tutup dan setelah muat ulang, Esc membuang kode dan fokus kembali ke pemicu, galat 422 di bawah field + `aria-describedby` + fokus ke field pertama, fokus terkunci di dialog, alur papan ketik penuh, kontrak fetch sisi klien (`X-XSRF-TOKEN` = cookie ter-decode, tanpa `X-Inertia`, `cache: no-store`), cookie hilang → tanpa POST, 419 dan 500 → toast error, 390/768/1440 tanpa scroll horizontal + target sentuh + urutan tombol, daftar di ponsel, grup menu Dokter → Asisten aktif + navigasi); Vitest `formatDateTimeWithZone` di `format-date.test.tsx` dan blok grup Dokter di `app-sidebar.test.tsx`. `withoutVite()` dan argumen `false` pada `component('staff/assistants/index', false)` dihapus dari `tests/Feature/Assistants/AssistantInviteTest.php`; assertion lain tidak berubah. **Catatan harness:** server Browser Pest melewati pemeriksaan CSRF bawaan test (mengikat ulang `PreventRequestForgery` tidak berlaku di sana; token salah tetap 422), sehingga penolakan 419 di server hanya dibuktikan Feature test (`AssistantInviteTest`); Browser test membuktikan sisi klien (header dari cookie, penanganan 419/cookie hilang). Pengukuran tinggi elemen di dalam dialog memakai `offsetHeight` karena animasi `zoom-in-95` membuat `getBoundingClientRect` terukur 95%. Test membuka Select tepat setelah dialog terbuka diberi jeda 0,3 dtk (`pickBranch`): pada dua run penuh pertama `php artisan test` satu tes alur buat undangan gagal karena galat `ResizeObserver loop completed with undelivered notifications` (tidak muncul bila berkas/folder Browser dijalankan sendiri); dugaan penyebab (Select popper floating-ui bereaksi saat dialog masih beranimasi) belum terbukti, run penuh ketiga hijau. **Bukti merah:** `AssistantInviteTest` 7 gagal dari 67 (halaman belum ada), `AssistantInviteFlowTest` 19 gagal dari 20, Vitest 4 gagal dari 95. **Hijau:** Feature 67/67, Browser 23/23, Vitest 95/95, `php artisan test` penuh 1355/1355. Log lokal `storage/logs/mt-t2-4-02-*.log`.


**F2 MT-T2.2-03 bagian B:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → **`result=passed, tests=1243, passed=1243, assertions=5641, duration_ms=589180`** (termasuk Browser dan Concurrency); `npm run check` → 82 file format dan 75 file lint bersih (sempat gagal format di `users.tsx`, diperbaiki `check:fix`); `npm run types:check` → exit 0; `npm run test` → **88/88 pada 14 file**; `npm run build` sukses. Log lokal `storage/logs/mt-t2-2-03-b-f2-pest.log`. Pemeriksaan WhatsApp tidak berlaku (service tidak disentuh). Backend tidak diubah.

**SCHED-02, ACCESS-08/09, MT-T2.2-02 bagian A [D-78] (8 Nov 2026):** `tests/Feature/Admin/DoctorManagementTest.php` menguji GET/POST admin dokter, list kosong, whitelist Resource/urutan semua dokter, chip dan pilihan cabang aktif, toleransi null, agregasi SQL jumlah asisten unik `Active` lintas cabang (bukan `PendingConfiguration`/`Revoked`), penambahan beberapa dokter lewat endpoint yang sama, akun + role + profil + beberapa cabang, validasi batas/tipe/duplikat nomor HP normalisasi D-49 termasuk akun nonaktif, penolakan cabang nonaktif/hilang/duplikat, field sisipan diabaikan, toast bernama dokter, tamu/role tanpa izin/admin dengan izin eksplisit/Superadmin tanpa bypass, serta gerbang password dan consent. Audit `auth/create_temporary_account` dan `access/assign_role` diperiksa persis key/nilainya beserta aktor/subject/scope/before/after tanpa nama/HP/kredensial; kegagalan salah satu audit harus membatalkan akun/role/profil/cabang dan seluruh audit. Login pertama akun baru membuktikan hash konstanta dan gerbang ganti password, tanpa pasien/consent otomatis. Tidak ada route berparameter baru, sehingga dataset TC-36 tidak berubah.

**Bukti TDD:** `php artisan test tests/Feature/Admin/DoctorManagementTest.php` sebelum implementasi → **exit 2, `result=failed, tests=42, passed=0, failed=40, errors=2, assertions=46`**; contoh `Expected response status code [200] but received 404`, `Target class [App\Actions\Admin\CreateDoctor] does not exist` dan `No query results for model [App\Models\Doctor]`. Sesudah implementasi → **exit 0, `result=passed, tests=42, passed=42, assertions=359`**. Log lokal `storage/logs/mt-t2-2-02-a-{red,green}.log` diabaikan git. Percobaan awal terhalang socket MySQL/Pest dalam sandbox dan diulang dengan eskalasi; kegagalan sandbox tidak dihitung sebagai bukti merah fitur. Perbaikan test baru: tiga perbandingan objek audit memakai equality tanpa syarat urutan key JSON, karena MySQL mengurutkan ulang key; semua key, nilai, identitas aktor/subject dan hitungan tetap diperiksa, tanpa perubahan kode produksi untuk menyesuaikan urutan JSON.

**Batas bagian A:** halaman `admin/doctors`, sidebar, Browser test dan pemeriksaan UI 390/768/1440 tetap bagian B. Kontrak backend untuk bagian B ada di `03-system-design.md` §2.2; `withoutVite()` dan argumen `false` pada test kontrak GET wajib dihapus setelah halaman/aset dibuat. Tidak mengubah schema/enum/paket, tidak menjalankan perintah DB manual, dan tidak menyentuh `resources/js` atau `tests/Browser`.

**F2 MT-T2.2-02 bagian A:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → **exit 0, `result=passed, tests=1169, passed=1169, assertions=5080, duration_ms=446574`** (termasuk Browser lama dan Concurrency); `npm run check` → 72 file format dan 65 file lint bersih tanpa warning; `npm run types:check` → exit 0; `npm run test` → **67/67 pada 11 file**, exit 0. Log lokal Pest `storage/logs/mt-t2-2-02-a-f2-pest.log`, PHPStan `storage/logs/mt-t2-2-02-a-phpstan-initial.log` (diabaikan git). PHPStan pertama terhalang port lokal EPERM, lalu perintah persis yang sama dijalankan dengan eskalasi dan lulus tanpa suppression/perubahan konfigurasi. Pemeriksaan service WhatsApp tidak berlaku karena tidak disentuh. `php artisan route:list --path=admin/doctors --json` membuktikan tepat GET/HEAD + POST bernama `admin.doctors.index/store`, middleware `web` + `auth`; tanpa route ubah/hapus. `git diff --check` bersih; `[VERIFIKASI]` hash/gerbang/audit diperbarui di security §2.1, D-78 di decision log, kontrak bagian B di system design §2.2; tidak ada verifikasi backend baru yang tertunda atau usulan/penyimpangan tambahan.

**Bagian B (halaman `admin/doctors`, 8 Nov 2026) [D-79]:** `tests/Browser/DoctorManagementFlowTest.php` (h1/judul, tombol utama, kolom tabel, chip cabang, toleransi "Belum diatur"/"{n} menit", jumlah asisten, state kosong, sheet tambah + daftar kotak centang cabang aktif, tanpa cabang aktif, toast bernama dokter + baris baru + chip, respons/halaman tidak memuat password sementara, galat di bawah field + `aria-describedby` + fokus ke field/kotak pertama, HP sudah dipakai, fokus terkunci/Esc/kembali ke pemicu, keyboard Spasi/Enter, 390/768/1440 tanpa scroll horizontal + target sentuh, daftar dua baris di ponsel, grup Administrasi urut Cabang → Dokter per role/izin); Vitest `form-sheet.test.tsx`, `use-is-phone.test.tsx` (komponen/hook bersama hasil ekstraksi) dan tiga kasus tambahan `app-sidebar.test.tsx`. `withoutVite()` dan argumen `false` pada `component('admin/doctors', false)` dihapus dari `tests/Feature/Admin/DoctorManagementTest.php`; assertion lain tetap. Satu penyesuaian `app-sidebar.test.tsx` (disetujui orchestrator, menu Dokter): "Dokter" dikeluarkan dari daftar teks yang harus tidak ada di grup Administrasi dan diganti pemeriksaan link `/admin/doctors` setelah Cabang. **Bukti merah:** `php artisan test tests/Feature/Admin/DoctorManagementTest.php` → 42 test, 36 lulus, **6 gagal** (`Expected response status code [200] but received 500`, file halaman belum ada); `php artisan test tests/Feature/Admin/DoctorManagementTest.php tests/Browser/DoctorManagementFlowTest.php` (dengan `withoutVite()` masih ada) → 65 test, 46 lulus, **19 gagal** (contoh: `Unable to locate file in Vite manifest: resources/js/pages/admin/doctors.tsx`, timeout tombol "Tambah dokter", menu Dokter tidak ada); `npm run test` → 5 gagal dan 2 file gagal impor (`@/components/form-sheet`, `@/hooks/use-is-phone` belum ada; link "Dokter" tidak ada; `focusTrigger is not a function`). Log lokal `storage/logs/mt-t2-2-02-b-red-{feature,browser,vitest}.log`. **Hijau:** Browser dokter 23/23 (179 assertion, `mt-t2-2-02-b-green4.log`); Feature admin + Browser cabang/keluarga/shell 172 test (dua koreksi data test dokter sendiri: nomor HP tersimpan berformat `62…` sesuai D-49, bukan `08…`; selector nama akun dibuat spesifik karena teks "Heidi Mariska" juga ada di "drg. Heidi Mariska"). Ekstraksi `FormSheet`/`SheetActions`/`FocusFirstError`/`focusTrigger`/`errorProps` ke `components/form-sheet.tsx` dan `useIsPhone` ke `hooks/use-is-phone.ts` tanpa mengubah assertion Browser test cabang/keluarga.

**F2 MT-T2.2-02 bagian B (8 Nov 2026):** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → `{"result":"passed","tests":1192,"passed":1192,"assertions":5259,"duration_ms":554584}` (`storage/logs/mt-t2-2-02-b-f2-pest.log`); `npm run check` → 78 file terformat, 71 file lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → **81/81 pada 13 file**; `npm run build` sukses; `git diff --check` bersih. Service WhatsApp tidak disentuh, sehingga dua pemeriksaannya tidak berlaku.

**F2 penutup M1 (8 Nov 2026, D-72):** `vendor/bin/pint --test` lulus; `vendor/bin/phpstan analyse --memory-limit=1G` menghasilkan `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` **930/930, 3.619 assertion** (termasuk Browser dan Concurrency, 385,43 detik); `npm run check` lulus (67 file format, 60 file lint tanpa warning); `npm run types:check` lulus; `npm run test` **55/55 pada 9 file**. WhatsApp tidak disentuh, sehingga dua pemeriksaan service tidak berlaku. Bukti sebelum perbaikan: `vendor/bin/phpstan analyse` gagal (`errors=1`) dengan **“PHPStan process crashed because it reached configured PHP memory limit: 128M”**; setelah memori 1G, analisis menemukan **5 error** di `PatientResource.php` baris 19–24 (`property.nonObject`, `method.nonObject`: enum/tanggal terbaca sebagai string). Penyebabnya return PHPDoc `Patient::casts()` terlalu umum; diperjelas menjadi array shape dengan nilai cast persis, sesuai [cara Larastan membaca return type casts](https://github.com/larastan/larastan/blob/3.x/docs/custom-config-parameters.md#parsemodelcastsmethod), lalu PHPStan **0 error**. Hanya konfigurasi perintah, PHPDoc, dan dokumen yang berubah; tidak ada perubahan perilaku atau test baru/harapan test yang diubah, sehingga tidak ada siklus test fitur merah; bukti pemeriksaan statis gagal lalu lulus tercatat di atas. Batas 1G diselaraskan di `06-code-style.md` §F2 dan `composer.json`, D-42 ditandai diubah oleh D-72; level/aturan/baseline tetap. Percobaan awal dalam sandbox terhalang soket lokal (PHPStan EPERM, Pest PortNotFoundException), lalu perintah sama dijalankan dengan izin eksekusi yang diperlukan sampai lulus. Log lokal diabaikan git: `storage/logs/m1-phpstan-memori-{before,after,f2-pest}.log`; tidak ada usulan atau penyimpangan.

**F2 MT-T1.9-01 (8 Nov 2026):** `vendor/bin/pint --test` lulus; `php artisan test` **913/913, 3.464 assertion** (termasuk Browser/Concurrency yang sudah ada); `npm run check` lulus (65 file format, 58 file lint tanpa warning), `npm run types:check` lulus, `npm run test` **53/53 pada 9 file**. Service WhatsApp tidak disentuh, sehingga dua pemeriksaannya tidak berlaku. **PHPStan belum lulus:** `vendor/bin/phpstan analyse` pertama berhenti dengan `result=failed, errors=1`, pesan **“Child process error: PHPStan process crashed because it reached configured PHP memory limit: 128M … while running parallel worker”**; atas arahan orchestrator perintah sama persis diulang **sekali sesudah Pest selesai, tanpa paralel dengan Pest**, hasilnya kembali `result=failed, errors=1` dengan crash 128M yang sama. Kedua keluaran tersimpan di `storage/logs/mt-t1-9-01-phpstan.log` dan `storage/logs/mt-t1-9-01-phpstan-retry.log` (lokal, diabaikan git). Tidak menaikkan memori atau mengubah perintah F2; **tidak menyatakan F2 seluruhnya hijau**. Orchestrator mengizinkan commit/merge setelah semua pemeriksaan lain hijau, dengan dua crash ini dilaporkan sebagai **temuan tertunda D-42**; tidak ada usulan fitur atau penyimpangan lain.

**AUTH-16, AUTH-18, TC-39 bagian data, MT-T1.9-01 [D-70]:** `Feature/Patients/FamilyMemberTest.php`, `Feature/Patients/OwnsPatientTest.php`, dan dataset route berparameter `Feature/Access/IdorTest.php` membuktikan dua anggota memiliki No. RM masing-masing; daftar hanya pasien akun sesi (termasuk self); identitas opsional, PATCH parsial/pengosongan, whitelist field, validasi Indonesia, hubungan selain self, role + permission, gerbang password/persetujuan, dan 404 pasien akun lain/offline/tidak ditemukan. `ownsPatient` memakai perbandingan ID ketat; perpindahan akun segera menutup daftar/akses ubah akun asal, termasuk Action yang menerima model lama. **Bukti merah:** `php artisan test tests/Feature/Patients/FamilyMemberTest.php tests/Feature/Patients/OwnsPatientTest.php tests/Feature/Access/IdorTest.php` sebelum implementasi: **49 test, 0 lulus, 2 gagal, 47 error, 2 assertion**; route keluarga, Action, dan `ownsPatient` belum ada. Setelah implementasi 45/49 lulus; empat kegagalan fixture snapshot awal dibetulkan dengan `refresh()` sebelum pembanding agar tipe/urutan kolom dari MySQL sama, **tanpa perubahan assertion/harapan** (pola MT-T1.8-01). Hasil berikutnya **49/49, 294 assertion**. Percobaan awal dalam sandbox terhalang socket MySQL/Pest; bukti merah tersebut diambil sesudah izin akses lokal, sehingga gagal karena fitur belum ada. Log lokal diabaikan git: `storage/logs/mt-t1-9-01-{red,green,f2-pest,phpstan}.log`. Halaman, layout, navigasi, dan Browser test keluarga tetap MT-T1.9-02; kontrak `03-system-design.md` §2.2 mewajibkan pelepasan `withoutVite()`/argumen `false` pada test halaman sementara.

**AUTH-16, AUTH-18 halaman, MT-T1.9-02 [D-71]:** `Browser/FamilyMemberFlowTest.php` (h1, tombol utama, baris diri sendiri + state kosong, label hubungan server + tanggal lahir ringkas, sheet tambah/lengkapi identitas beserta label "(opsional)", toast + baris baru + No. RM, galat di bawah field + `aria-describedby` + fokus ke field pertama, fokus terkunci di sheet, Esc menutup dan fokus kembali ke pemicu, keyboard, 390/768/1440 tanpa scroll horizontal) dan asersi bottom nav di `Browser/PatientShellTest.php`; Vitest `patient-bottom-nav.test.tsx` (Keluarga + Akun) dan `format-date.test.tsx` (`formatShortDate`). `Feature/Patients/FamilyMemberTest.php` dan `Feature/Access/IdorTest.php` tidak lagi memakai `withoutVite()`/argumen `false`. **Bukti merah:** Feature 46 test, 5 gagal (`Unable to locate file in Vite manifest` / bukan respons Inertia); Vitest 13 test, 4 gagal; Browser 23 test, 16 gagal (7 lulus: 6 test kerangka auth lama + "bottom nav hilang di 1440"). Log lokal diabaikan git: `storage/logs/mt-t1-9-02-{red-feature,red-browser,browser,f2}.log`.

**AUTH-05, MT-T1.8-01 bagian A [D-66]:** `Feature/Settings/ProfileUpdateTest.php` membuktikan nama saja (batas 150), props tanpa email/kredensial, flash, input sisipan diabaikan, serta data pasien/persetujuan/akun lain utuh; `SecurityUpdateTest.php` membuktikan validasi tiga field, larangan password sementara, hash, invalidasi sesi lain, sesi aktif/akun lain/tamu tetap, audit tanpa kredensial dan rollback saat invalidasi gagal. Bukti **booking tidak terpengaruh** diuji lagi saat tabel `appointments` tersedia di M4; tabel tersebut belum ada pada M1. Halaman dan Browser test baru tetap bagian B. **Bukti TDD:** `php artisan test tests/Feature/Settings/ProfileUpdateTest.php tests/Feature/Settings/SecurityUpdateTest.php` sebelum implementasi: 23 test, 15 lulus, 7 gagal dan 1 error (audit belum ada); kegagalan meliputi flash kit berbahasa Inggris, nama 151 menghasilkan 500, sesi lain belum dihapus dan password sementara diterima. Fixture snapshot dibaca ulang dari MySQL sebelum mengambil pembanding (normalisasi tipe/urutan kolom, tanpa mengubah harapan). Setelah implementasi, `php artisan test tests/Feature/Settings`: **33/33, 209 assertion**. F2 akhir: **Pest 800/800, 2.750 assertion**, Pint lulus, PHPStan 0 error tanpa perubahan batas memori, `npm run check` dan `npm run types:check` lulus, **Vitest 53/53**; pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh. Log lokal di `storage/logs/mt-t1-8-01-a-{red,green,f2-pest}.log` (diabaikan git).

**AUTH-14, MT-T1.8-02 bagian A [D-68]:** `Feature/Settings/PhoneUpdateTest.php` membuktikan tamu ditolak; GET/PATCH memerlukan konfirmasi password kit yang belum kedaluwarsa (JSON 423); password konfirmasi salah tetap menolak, benar kembali ke intended form; nomor dinormalisasi sebelum unique termasuk variasi format nomor akun aktif/nonaktif lain; input invalid memberi pesan Indonesia; nomor sendiri boleh dikirim ulang; akun sesi dan pasien `self` sinkron dalam satu transaksi, keluarga/pasien akun lain/offline serta identitas/persetujuan tetap; audit tanpa nomor/password, rollback keduanya saat audit gagal; login berikutnya menerima nomor baru dan menolak nomor lama. **Bukti merah:** `php artisan test tests/Feature/Settings/PhoneUpdateTest.php` sebelum implementasi menghasilkan **27 test, 0 lulus, 25 gagal, 2 error, 34 assertion**: endpoint 404, `ChangePhone` belum ada, audit belum ada. Setelah implementasi 26/27 lulus; koordinator menyetujui pemisahan satu skenario gabungan menjadi dua test mandiri (password salah dan password benar) karena PATCH penolakan memakai Referer dan menimpa intended URL kit; **harapan redirect tidak diubah**, kit tidak diedit. Setelah koreksi skenario: **28/28, 222 assertion**. **F2 akhir: Pest 843/843, 3.054 assertion; Pint lulus; PHPStan 0 error tanpa perubahan batas memori; `npm run check` dan `npm run types:check` lulus; Vitest 53/53**. WhatsApp tidak disentuh sehingga pemeriksaannya tidak berlaku. Log lokal (diabaikan git): `storage/logs/mt-t1-8-02-a-{red,green,f2-pest,phpstan}.log`. Bagian A tidak menyentuh React maupun Browser test; satu kontrak halaman sementara memakai `withoutVite()` + `component('settings/phone', false)`, **wajib dilepas bagian B** sesudah file/build tersedia (`03-system-design.md` §2.2).

Kolom "Level": U = Unit, F = Feature, C = Concurrency, B = Browser, P = Performa, M = Manual/UAT.

| TC | Skenario (ringkas) | Level | File test (rencana) |
|---|---|---|---|
| TC-01 | Pilih dokter → sesi → konfirmasi ≤ 4 menit | B + M | `Browser/PatientBookingFlowTest.php` (alur), durasi diukur saat UAT |
| TC-02 | Pasien ke-6 ditolak pada kapasitas 5 | F | `Feature/Appointments/CreateOnlineAppointmentTest.php` |
| TC-03 | Ganda ditolak; batal > 1 jam boleh, < 1 jam ditolak | F | `Feature/Appointments/CreateOnlineAppointmentTest.php`, `CancelAppointmentTest.php` |
| TC-04 | Rekap harian otomatis ≤ 5 dtk | F + P | `Feature/Reports/OperationalReportTest.php` (ketepatan angka) |
| TC-05 | HTTPS/TLS, hash password, akses role | F + M | `Feature/Security/PasswordHashingTest.php` (ditulis di T1.5 [D-36]), `Feature/Access/*`; TLS dicek manual saat deployment/T9.3 |
| TC-06 | Registrasi 3 field + login HP | F + B | `Feature/Auth/RegistrationTest.php`, `Feature/Auth/LoginTest.php`, `Browser/RegistrationFlowTest.php` |
| TC-07 | Variasi format HP tidak membuat akun ganda | U + F | `Unit/Support/PhoneNumberTest.php`, `Feature/Auth/RegistrationTest.php` |
| TC-08 | Akun petugas password `12345678`, akses dibatasi | F | `Feature/Auth/TemporaryPasswordGateTest.php` (T1.7: gerbang akses, akun dari factory `temporaryAccount()`); akun dokter/asisten buatan Superadmin di `Feature/Admin/*` (T2.2); `Feature/Patients/CreateTemporaryAccountTest.php` (T4.5, lengkap). Semua memakai konstanta tunggal `App\Support\TemporaryPassword::VALUE` = `12345678` [D-35, D-36] |
| TC-09 | Penyerang tahu HP + password sementara | F | `Feature/Auth/TemporaryPasswordGateTest.php` (menu terkunci, rate limit, audit) |
| TC-10 | Booking pasien tanpa akun | F | `Feature/Appointments/CreateStaffAppointmentTest.php` |
| TC-11 | Banyak dokter & cabang, tidak bocor | F | `Feature/Access/PracticeScopeTest.php` — bagian scope `canOperatePractice` di T2.3, bagian jadwal terpisah per dokter/cabang di T3.1 [D-36] |
| TC-12 | Invite dokter → asisten menerima | F + C | `Feature/Assistants/AssistantInviteTest.php` (masa berlaku 1–30/default7, format/hash/sekali tampil, kedaluwarsa/cabut, assignment ulang, audit, sesi/CSRF [D-23, D-83]); `Concurrency/ParallelAssistantInviteTest.php` (dua asisten satu kode, satu asisten dua kode) |
| TC-13 | Onboarding tanpa toleransi/jadwal ditolak | F | `Feature/Assistants/AssignmentOnboardingTest.php` |
| TC-14 | Asisten A 15 mnt, asisten B ubah ke 30 | F | `Feature/Schedules/DoctorLateToleranceTest.php`, `ScheduleLateTolerancePropsTest.php` (nilai aktif + pengubah terakhir D-95) |
| TC-15 | Jadwal rutin + pengecualian + sesi otomatis + edit manual | U + F | `Feature/Schedules/PracticeScheduleManagementTest.php` (CRUD T3.1), `GenerateSessionsTest.php` (T3.2), `UpdateSessionTest.php` (T3.3) |
| TC-16 | Ubah kapasitas 5 → lain | F | `Feature/Schedules/UpdateSessionTest.php`, `Feature/Schedules/SessionChangedTest.php` |
| TC-17 | Puluhan request paralel ke 1 slot tersisa | C | `Concurrency/ParallelBookingTest.php` |
| TC-18 | Dua request pasien sama | C + F | `Concurrency/ParallelBookingTest.php` |
| TC-19 | Batal tepat 60 mnt & sesudahnya | F | `Feature/Appointments/CancelAppointmentTest.php` (dataset batas waktu) |
| TC-20 | Reschedule saat target hampir penuh | F | `Feature/Appointments/RescheduleAppointmentTest.php` |
| TC-21 | Reorder & nomor dilayani tampil di pasien tanpa reload | F + B | `Feature/Queue/ReorderQueueTest.php`, `Feature/Polling/MyAppointmentStatusTest.php`, `Browser/QueuePollingTest.php` |
| TC-22 | Pasien tidak hadir saat dipanggil, antrean lanjut | F | `Feature/Queue/MarkNoShowTest.php` |
| TC-23 | Pasien terlambat dipulihkan | F | `Feature/Queue/RestoreAppointmentToQueueTest.php` |
| TC-24 | Lewat toleransi → Terlambat + rekomendasi, tanpa auto Tidak Hadir | U + F | `Unit/Support/LateDeadlineTest.php`, `Feature/Queue/MarkLateAppointmentsTest.php` |
| TC-25 | Asisten edit diagnosis tanpa delegasi → request | F | `Feature/MedicalRecords/RequestMedicalRecordChangeTest.php` |
| TC-26 | Dokter approve/reject usulan sekali saja | F | `Feature/MedicalRecords/ReviewMedicalChangeRequestTest.php` |
| TC-27 | Dokter edit langsung, versi & audit | F | `Feature/MedicalRecords/SaveMedicalRecordTest.php` |
| TC-28 | Delegasi diberi & dicabut | F | `Feature/Assistants/MedicalEditDelegationTest.php` (termasuk: tanpa `valid_until` atau waktu lampau ditolak; lewat `valid_until` → delegasi tidak berlaku [D-38]) |
| TC-29 | Upload JPG/PNG/PDF ≤ 10 MB & file tidak valid | F | `Feature/MedicalFiles/UploadMedicalFileTest.php` |
| TC-30 | Pasien minta file/catatan tersembunyi / milik orang lain | F | `Feature/MedicalFiles/DownloadMedicalFileTest.php`, `Feature/Patient/VisitHistoryPrivacyTest.php` (bagian Resource di T6.6, bagian HTTP portal di T6.9 [D-36]); siapa yang boleh mengatur visibilitas (dokter, asisten dengan delegasi `can_manage_visibility`, asisten tanpa izin ditolak; odontogram tersembunyi default dan tampil di portal hanya bila ditandai terlihat [PRD ODONTO-07]) [D-25, D-36] di `Feature/MedicalRecords/UpdateMedicalRecordVisibilityTest.php` |
| TC-31 | Polling 2 dtk, ≤ 3 dtk | F + B + P | `Feature/Polling/SessionSummaryTest.php`, `Browser/QueuePollingTest.php`, `tests/Load/queue-polling.js` (k6) |
| TC-32 | Baileys disconnected | F | `Feature/Otp/SendPasswordResetOtpJobTest.php` (Http::fake error), `Feature/Admin/WhatsappConnectionTest.php` |
| TC-33 | OTP expired, percobaan ke-6, resend terlalu cepat | F | `Feature/Otp/PasswordResetOtpTest.php` |
| TC-34 | Reset manual oleh asisten | F | `Feature/Auth/ManualPasswordResetTest.php` (dokter/asisten/Superadmin mereset pasien; akun dokter/asisten hanya oleh Superadmin; isian "cara verifikasi" + "alasan" wajib dan tercatat di audit; kode reset 8 karakter tersimpan SHA-256 di `manual_password_resets`, berlaku 15 menit, sekali pakai, salah ke-6 ditolak, kode baru membatalkan kode lama; batas 5 percobaan/menit per IP + nomor di `auth/reset-code` [D-37]; pemilik akun memasukkan HP + kode lalu password baru; sesi lain dihapus; notifikasi `ManualPasswordResetIssued` ke pemilik akun; kode tidak ada di log/activitylog) [D-24, D-36] |
| TC-35 | Laporan filter & ekspor konsisten | F | `Feature/Reports/OperationalReportTest.php`, `ReportExportTest.php` |
| TC-36 | Ubah ID di URL di luar scope | F | `Feature/Access/IdorTest.php` (dataset semua route berparameter) — kerangka di T2.3; setiap tiket yang menambah route berparameter menambah datasetnya lebih dulu (TDD); kelengkapan dicek di T9.3 [D-36] |
| TC-37 | **Dihapus (D-26)** — nomor tidak dipakai ulang | — | — |
| TC-38 | Load test 50 pengguna | P | `tests/Load/schedule-page.js` (k6, 50 virtual user) |
| TC-39 | 2 anggota keluarga + pemilik daftar sesi sama | F | Bagian data M1: `Feature/Patients/FamilyMemberTest.php`; booking M4: `Feature/Appointments/FamilyBookingTest.php` |
| TC-40 | Daftar beberapa sesi sekaligus | F | `Feature/Appointments/CreateOnlineAppointmentTest.php` |
| TC-41 | Petugas setujui & tolak | F | `Feature/Appointments/ApproveAppointmentTest.php`, `RejectAppointmentTest.php` — lulus MT-T4.3-01 (D-120) |
| TC-42 | Pending saat sesi mulai → masih bisa setujui; selesai → otomatis batal | F | `Feature/Appointments/CancelUndecidedAppointmentsTest.php` — bagian otomatis batal lulus MT-T4.4-01; `ApproveAppointmentTest.php` — bagian setujui lulus MT-T4.3-01 |
| TC-43 | Disetujui saat sesi berjalan → batas terlambat dari waktu persetujuan | U + F | `Unit/Support/LateDeadlineTest.php`, `Feature/Queue/MarkLateAppointmentsTest.php` |
| TC-44 | Tandai Tidak Hadir sebelum batas toleransi | F | `Feature/Queue/MarkNoShowTest.php` |
| TC-45 | Walk-in kuota penuh → sesi alternatif | F | `Feature/Appointments/CreateStaffAppointmentTest.php` |
| TC-46 | Booking 12 bulan ke depan & lebih | F | `Feature/Schedules/GenerateSessionsTest.php` (penerbitan horizon T3.2, D-98), `Feature/Appointments/CreateOnlineAppointmentTest.php` (booking T4.2) |
| TC-47 | Registrasi tanpa centang persetujuan | F | `Feature/Auth/RegistrationTest.php` |
| TC-48 | Odontogram per gigi/permukaan, kondisi terakhir, tersembunyi default | U + F | `Unit/Support/FdiToothTest.php`, `Feature/Odontogram/SaveOdontogramTest.php`, `LatestOdontogramTest.php` |
| TC-49 | No. RM paralel tanpa ganda, format benar | C + U | `Concurrency/ParallelMedicalRecordNumberTest.php` |
| TC-50 | Dokter tanpa asisten menjalankan semua alur | F | `Feature/Access/DoctorWithoutAssistantTest.php` — bagian jadwal di T3.1, persetujuan lulus MT-T4.3-01 (D-120), antrean di T5.1 [D-36] |
| TC-51 | Dokter membaca riwayat dokter lain, tidak bisa ubah, tercatat | F | `Feature/MedicalRecords/CrossDoctorHistoryTest.php` |
| TC-52 | Pindah anak dari akun ibu | F | `Feature/Patients/MovePatientToAccountTest.php` |
| TC-53 | Superadmin ubah teks persetujuan, persetujuan ulang | F | `Feature/Consents/ConsentTextVersionTest.php` |
| TC-54 | Pendaftaran oleh petugas langsung Terdaftar + nomor | F | `Feature/Appointments/CreateStaffAppointmentTest.php` |

**Bukti TDD MT-T1.7-02 bagian A (8 Nov 2026, TC-53 bagian persetujuan ulang, AUTH-15, D-64):** `php artisan test tests/Feature/Consents/ConsentTextVersionTest.php --compact` sebelum implementasi menghasilkan `result=failed, tests=39, passed=3, failed=36, assertions=62`; contoh kegagalan: dashboard memberi 200 saat seharusnya redirect `/consent`, dan route persetujuan belum ada (404). Setelah implementasi 38/39 lulus; satu assertion test baru buatan worker keliru mengharapkan GET `/` tamu = 200. Orchestrator menyetujui koreksi menjadi redirect login **sesuai D-45**, tanpa perubahan kode produksi dan tanpa perubahan harapan test lama. Pemeriksaan Feature berikutnya meluluskan seluruh 39 kasus persetujuan; dua test password lama terhalang karena fixture belum menerima persetujuan, lalu hanya penyiapan datanya ditambah melalui state eksplisit `withCurrentConsent()` atas izin D-64. Verifikasi akhir **`php artisan test` lulus 764/764, 2.519 assertion** (termasuk 39 kasus persetujuan, alur login pertama ganti password → persetujuan, seluruh Browser test lama, dan Concurrency); Pint lulus, PHPStan **0 error** tanpa menaikkan memori, `npm run check`/`npm run types:check` lulus, Vitest **50/50**. Serialisasi `published_at` memakai `attributesToArray()` Laravel dan pemilihan field eksplisit; kontrak tanggal ISO/null tetap diuji. Tidak ada test di-skip, config global Inertia tidak diubah, dan factory default tidak diberi bukti persetujuan. Bagian A belum membuat halaman React/Browser test persetujuan; bagian B wajib melepas `withoutVite()` dan `component(..., false)` pada test kontrak setelah file dan build tersedia (kontrak `03-system-design.md` §2.2). Publikasi versi oleh Superadmin tetap bagian T8.3.

### Verifikasi perbaikan pasca-M1 — MT-T1.10-01 [DL-57, D-73]

Kontrak sumber test: system design §2.2, security §2, schema §4.12 dan design/07 §6; Feature `Ui/SharedPropsTest`, `Auth/LoginTest`, `Settings/SecurityUpdateTest`, `Patients/FamilyMemberTest`, Unit `ClinicConfigTest`.

- **Merah sebelum implementasi:** `php artisan test tests/Feature/Ui/SharedPropsTest.php tests/Feature/Auth/LoginTest.php tests/Feature/Settings/SecurityUpdateTest.php tests/Feature/Patients/FamilyMemberTest.php tests/Unit/ClinicConfigTest.php` → **119 test, 97 lulus, 22 gagal, 647 assertion**, exit 1; log lokal `storage/logs/mt-t1-10-01-red.log`. Penyebab: prop role/izin/zona waktu belum ada, login salah masih `phone`, limiter settings masih 429/tidak memakai config per user, toast tanpa nama, dan config batas password belum ada. Percobaan sandbox awal terhalang akses MySQL/port; bukti merah ini dari pengulangan dengan akses lokal, bukan kegagalan lingkungan.
- **Hijau terarah:** perintah yang sama → **119/119 lulus, 732 assertion**, exit 0; `storage/logs/mt-t1-10-01-green.log`. Test membuktikan whitelist tanpa atribut tambahan/kredensial, nama role, gabungan izin langsung/role tanpa duplikasi, patient tanpa izin, tamu/akun tanpa role, zona config berbeda, format HP tetap `phone`, kredensial `credentials`, limiter enam request/menit + 43 detik sesudah 17 detik, config dapat diubah, pulih tepat detik ke-60, user sama lintas sesi/IP tetap terkunci, user lain/bucket sementara terpisah, serta hash/sesi/audit tidak berubah ketika terkunci.
- **Penyelarasan assertion lama sesuai D-73 (sebelum implementasi):** `LoginTest` mengganti harapan key kredensial `phone` → `credentials` pada test form netral (akun dikenal/tidak) dan lima request awal pada test batas keenam; memperkuat ketiadaan error field phone pada test form netral. `FamilyMemberTest` mengganti toast POST menjadi `Anggota keluarga Anak Kedua berhasil ditambahkan.` dan PATCH diri sendiri/anggota menjadi `Identitas {nama tersimpan} berhasil diperbarui.`; field nama sisipan tetap tidak diterima. `ClinicConfigTest` menambah dataset dan daftar whitelist key `settings_password_changes_per_minute` bernilai 6 sesuai schema. Tidak ada harapan diubah agar cocok dengan kode.
- **Koreksi fixture test baru:** `SecurityUpdateTest` memakai waktu konfirmasi `now()->timestamp` sesuai waktu beku, meneruskan cookie sesi pada GET lanjutan seperti `LoginTest`, dan mengambil data awal lewat `refresh()->getRawOriginal()` agar perbandingan memakai bentuk database yang sama; seluruh harapan throttle dan invariansi data dipertahankan. Tidak ada perubahan assertion test settings lama.
- **F2 pertama:** `php artisan test` → **947 test, 942 lulus, 5 gagal, 3.783 assertion**, exit 1; 3 assertion Browser masih memakai toast lama, 1 assertion login nomor lama `PhoneUpdateTest` masih memakai `phone`, 1 test limiter lintas IP/sesi memakai jam nyata (sisa 59 bukan 60 detik). Orchestrator menyetujui penyelarasan berikut sebagai bagian D-73: tepat tiga assertion `FamilyMemberFlowTest` menjadi `Anggota keluarga Rina Aminah berhasil ditambahkan.`, `Identitas {$self->name} berhasil diperbarui.`, dan `Anggota keluarga Dodi Aminah berhasil ditambahkan.`; key assertion kredensial `PhoneUpdateTest` menjadi `credentials`; fixture limiter dibekukan, harapan 60 detik tetap. Tidak ada assertion lain di Browser diubah.
- **F2 akhir (8 Nov 2026):** `php artisan test` → **947/947 lulus, 3.811 assertion**, exit 0; `vendor/bin/pint --test` → `passed`; `vendor/bin/phpstan analyse --memory-limit=1G` → `passed`, **0 error**; `npm run check` → 67 file berformat benar, 60 file tanpa warning/lint error; `npm run types:check` → exit 0; `npm run test` → **9 file, 55/55 lulus**; build aset `npm run build` juga exit 0. Bukti lokal: log kegagalan pertama `storage/logs/mt-t1-10-01-f2-pest.log`, hasil hijau `storage/logs/mt-t1-10-01-f2-pest-green.log`, serta `mt-t1-10-01-phpstan.log`/`mt-t1-10-01-build.log`. WhatsApp service tidak disentuh sehingga dua pemeriksaannya tidak berlaku.

### Verifikasi perbaikan pasca-M1 — MT-T1.10-02 [DL-57, D-73]

Test tampilan: Vitest `components/app-sidebar.test.tsx`, `components/password-input.test.tsx`, `components/ui/button.test.tsx`, `lib/format-date.test.tsx`, `layouts/patient-layout.test.tsx`; Browser `PatientSidebarTest`, `PageTitleTest`, `LoginFlowTest`, `SecuritySettingsTest`, `ButtonOutlineTest`, `AcceptConsentFlowTest`.

- **Merah sebelum implementasi (8 Nov 2026):** Vitest → **64 test, 59 lulus, 5 gagal** (grup Pasien belum ada, tombol password masih `tabindex="-1"` dan cincin `ring-[3px]`, `format-date` masih menyimpan literal `Asia/Jakarta`, outline masih `bg-background`). Pest Browser (6 file) → **55 test, 34 lulus, 21 gagal, 219 assertion**: judul tab masih `{h1} - Laravel`, tombol password tidak terjangkau Tab, `#phone-error` belum ada, alert warning throttle belum ada, tanggal persetujuan memakai WIB walau config WITA, sidebar tanpa grup Pasien, outline `#F0F9F8` bukan `#FFFFFF`. Log lokal `storage/logs/mt-t1-10-02-red.log`; bukti merah bersih untuk throttle (fitur dicabut sementara) `storage/logs/mt-t1-10-02-red-security.log` → 4 gagal.
- **Penyelarasan test lama yang dituntut dokumen:** `format-date.test.tsx` memberi zona eksplisit (`formatLongDate` kini mewajibkan `timeZone`, D-73 menghapus literal zona di frontend); `patient-layout.test.tsx` melengkapi fixture user dengan `roles`/`permissions` (kontrak D-73) dan menambah asersi grup Pasien di ≥1024px (design/03 §3); `LoginFlowTest` alur keyboard: setelah Password, Tab pertama kini ke tombol tampil password lalu ke tombol Masuk (DL-57 b1, design/07 §5 Keyboard 2.1.1). Tidak ada harapan lain diubah.
- **Hijau & F2 (8 Nov 2026):** Vitest **64/64**; Browser 6 file **55/55**; `php artisan test` → **971/971 lulus, 3.951 assertion**; `vendor/bin/pint --test` → passed; `vendor/bin/phpstan analyse --memory-limit=1G` → **0 error**; `npm run check` → 69 file berformat benar, 62 file tanpa warning/lint; `npm run types:check` exit 0; `npm run build` exit 0. WhatsApp service tidak disentuh. Log: `storage/logs/mt-t1-10-02-f2-pest.log`.
- **Cek UI:** login dengan galat nomor di 390/768/1440px, alert throttle keamanan di 390/768/1440px, dan outline di 390/768/1440px dibuktikan test (tanpa scroll horizontal, latar `#FFFFFF`); grup Pasien dilihat pada tangkapan layar 1440px (item aktif berlatar card, ikon `--primary`). Tanpa `dark:`, hex, atau ukuran mentah pada kode baru.

### Verifikasi undangan asisten — MT-T2.4-01 [D-83, TC-12/36]

Sumber harapan: ACCESS-03/04/07, PRD TC-12, D-23, DL-37, schema §3.6/§3.7, system design §2.2/§5.5 dan security §7. Test `Feature/Assistants/AssistantInviteTest.php`, tambahan dataset DELETE di `Feature/Access/IdorTest.php` (ditulis paling dulu), `Concurrency/ParallelAssistantInviteTest.php`, skrip `Support/accept-assistant-invite.php` dengan pengaman APP_ENV/driver/nama database testing. Test konkurensi Process::pool membuktikan dua asisten satu kode hanya satu diterima dan satu asisten dua kode hanya satu assignment, masing-masing tepat satu audit/pemakaian berhasil.

- **Merah sebelum implementasi:** `php artisan test tests/Feature/Access/IdorTest.php tests/Feature/Assistants/AssistantInviteTest.php tests/Concurrency/ParallelAssistantInviteTest.php` → exit **2**, **74 test: 5 lulus, 65 gagal, 4 error, 102 assertion**; log lokal `storage/logs/mt-t2-4-01-red.log`. Route undangan belum tersedia (404/route name tidak terdaftar) dan Action belum ada. Dua error berasal dari dataset input array kosong yang belum dibungkus satu elemen; diperbaiki setelahnya tanpa mengubah harapan bisnis. Percobaan sandbox sebelumnya gagal akses MySQL/port dan bukan bukti fitur merah; perintah diulang dengan akses lokal.
- **Hijau terarah:** perintah yang sama → exit **0**, **74/74, 649 assertion**, log `storage/logs/mt-t2-4-01-green.log`. Batas expiry tepat sekarang ditolak dan satu detik sebelumnya diterima; default/rentang config, input sisipan, normalisasi huruf kecil/spasi, whitelist data, seluruh status/masking, cabang aktif milik dokter, permintaan lintas dokter/role/Superadmin, login/password/consent, pemakaian ulang, assignment Revoked kembali ke baris sama tanpa konfigurasi, assignment aktif tidak direset, serta rollback audit dibuktikan.
- **Penguatan penyimpanan sesi:** `php artisan test tests/Feature/Assistants/AssistantInviteTest.php --filter='session database'` → exit **0**, **1/1, 11 assertion**, log `storage/logs/mt-t2-4-01-session.log`. Driver database sungguhan dipakai pada database testing; payload sesi dibaca dan di-decode untuk membuktikan kode baru maupun input yang ditolak tidak tersimpan, tanpa mencetak payload/kode. Test ini menambah jumlah kasus menjadi 75 pada tiga file terarah.
- **Label galat Indonesia, TDD tambahan:** test `--filter='nama atribut galat'` sempat merah **1 gagal, 2 assertion** (exit 1; `Branch id wajib diisi.` berbeda dari harapan `Cabang wajib diisi.`, log `storage/logs/mt-t2-4-01-label-red.log`), lalu `lang/id/validation.php` ditambah atribut `branch_id = cabang` dan `valid_days = masa berlaku` dari istilah dokumen; tidak mengubah aturan/harapan validasi.
- **Hijau terarah pada kode akhir:** tiga file terarah dijalankan ulang setelah penguatan sesi dan label Indonesia → exit **0**, **76/76, 681 assertion**, log `storage/logs/mt-t2-4-01-final-green.log`; semua harapan TDD awal tetap, dua test tambahan memeriksa sesi database dan label atribut.
- Test kode sekali tampil memeriksa SHA-256 di database, nol kode polos dalam tabel/session/log, JSON pembuatan `no-store`, dan GET berulang tidak memuat kode/hash. Middleware CSRF nyata diaktifkan pada satu test dengan meniadakan bypass testing saja: tanpa token 419, cookie XSRF valid diteruskan pada header X-XSRF-TOKEN → 201. Global `dontFlash(['code'])` melindungi seluruh field code (termasuk OTP/2FA bila kelak ada).
- Koreksi mekanisme fixture **disetujui orchestrator**: `refresh()` sebelum snapshot raw karena urutan key model baru berbeda dengan hasil baca database; assertion toast menggunakan API `hasFlash('toast', nilai sama)` Inertia v3 karena flash bukan props; dataset array kosong dibungkus agar satu argumen diterima. Nilai/status/pesan/izin yang diharapkan tidak diubah agar cocok dengan kode. Dua model hanya mendapat PHPDoc tipe enum/tanggal, tanpa suppression/schema/cast/perilaku berubah.
- Kontrak dan hasil verifikasi: D-83, system design §2.2 (termasuk fetch JSON + CSRF bagi MT-T2.4-02) / §5.5, schema §3.6/§3.7, security §7. Backend murni: tidak membuat React halaman/menu, tidak menjalankan DB artisan manual, tidak menambah tahap approve dokter; `withoutVite()` + `component(..., false)` hanya kontrak halaman sementara, wajib dilepas MT-T2.4-02.


- **F2 akhir MT-T2.4-01 (8 Nov 2026):** `vendor/bin/pint --test` → passed; `vendor/bin/phpstan analyse --memory-limit=1G` → passed, **0 error**; `php artisan test` pada kode akhir → **1332/1332 lulus, 6356 assertion**, exit 0, log lokal `storage/logs/mt-t2-4-01-f2-pest-final.log`; `npm run check` → **82 file format, 75 file lint, tanpa warning/error**; `npm run types:check` → exit 0; `npm run test` → **88/88 pada 14 file**, exit 0. Suite penuh sebelumnya juga lulus **1.331/1.331, 6.353 assertion** sebelum test label atribut ditambahkan (`storage/logs/mt-t2-4-01-f2-pest.log`); setelah label diperbaiki seluruh suite diulang pada kode akhir sesuai hasil di atas. Tidak ada skip/suppression/baseline baru; pemeriksaan service WhatsApp tidak berlaku karena tidak disentuh. Backend tidak memerlukan pemeriksaan UI baru; Browser lama tetap ikut suite penuh. Sandbox memerlukan akses MySQL/port untuk Pest/PHPStan serta IPC Orca; tidak ada perintah DB manual, push atau perubahan package.

### Verifikasi data demo — MT-T2.8-01 [D-88, NFR-18]

Sumber harapan: PRD §15.3/NFR-18, schema §6, TRD §7, security §5, testing §2.3 dan keputusan orchestrator D-88. File `Feature/Database/DemoDataSeederTest.php` menguji isi 2 dokter/2 asisten/5 pasien dengan 9 akun sementara aktif, identitas fiktif berpenanda `Demo Fiktif`, penomoran RM resmi, tanpa consent palsu/cabang/assignment/data tambahan; Faker `id_ID` walau locale default berbeda; nomor dummy valid serta login Fortify menuju gerbang ganti password; idempotensi dan bentrok nomor tanpa mengambil alih akun/profil/role/consent; prasyarat masing-masing role dan output jumlah tanpa kredensial. `DatabaseSeederTest.php` diselaraskan **atas persetujuan D-88**, dari `users=0` pada T1.3 menjadi 9 di local/testing karena kontrak T2.8; production tetap 0 akun demo. Global `tests/Pest.php` tidak berubah (hanya role), sehingga RefreshDatabase tidak otomatis menambah data demo. Rencana eksekusi: test merah → seeder/pemanggilan bersyarat → test hijau/F2 → verifikasi konfigurasi dev tanpa rahasia → satu kali perintah bukti persis → commit/merge staging.

- **Merah sebelum implementasi:** `php artisan test tests/Feature/Database/DemoDataSeederTest.php tests/Feature/Database/DatabaseSeederTest.php` → exit **2**, **16 test: 1 lulus, 5 gagal, 10 error, 40 assertion**. Class `Database\Seeders\DemoDataSeeder` belum ada; dua kasus DatabaseSeeder menemukan users=0 saat kontrak baru mengharapkan 9. Log lokal `storage/logs/mt-t2-8-01-red.log`. Percobaan awal sandbox gagal akses MySQL/port, lalu diulang dengan akses lokal; kegagalan sandbox bukan bukti fitur merah.
- **Hijau terarah:** perintah yang sama → exit **0**, **16/16 lulus, 383 assertion**, log `storage/logs/mt-t2-8-01-green.log`. Tidak ada harapan test baru yang diubah setelah implementasi. Di production/staging/preview, pemanggilan langsung `run()` terbukti tanpa query maupun data baru.
- **F2 (8 Nov 2026):** `vendor/bin/pint --test` → passed; `vendor/bin/phpstan analyse --memory-limit=1G` → passed, **0 error**; `php artisan test` → exit **0**, **1.448/1.448 lulus, 7.582 assertion**, durasi 568.615 ms, log lokal `storage/logs/mt-t2-8-01-f2-pest.log`; `npm run check` → **85 file format, 78 file lint tanpa warning/error**; `npm run types:check` → exit **0**; `npm run test` → **95/95 pada 14 file**. Service WhatsApp tidak disentuh; pemeriksaannya tidak berlaku.
- **Percobaan local pertama:** konfigurasi runtime diverifikasi tanpa query: environment `local`, database `toothfairy_poli_gigi`; `php artisan db:seed --class=DemoDataSeeder` exit **1** karena role dasar belum tersedia, sebelum pembuatan akun. Setelah itu user memberi izin tertulis (9 Nov 2026) untuk menjalankan `RoleAndPermissionSeeder` sekali dan mengulang bukti `DemoDataSeeder` sekali; keluaran keduanya dicatat di bawah setelah dijalankan. Tidak ada perintah DB lain.

- **Izin user dan bukti dev (9 Nov 2026):** setelah perintah pertama gagal karena role belum tersedia, user mengizinkan dua perintah berikut masing-masing sekali. Target telah diverifikasi `local` + `toothfairy_poli_gigi`; kedua perintah selesai dengan exit **0** dan urutan role lebih dahulu, demo sesudahnya. Keluaran:
  `php artisan db:seed --class=RoleAndPermissionSeeder`:
  ```text
   INFO Seeding database.

   Database\Seeders\RoleAndPermissionSeeder .. RUNNING
   Database\Seeders\RoleAndPermissionSeeder .. 494 ms DONE
  ```
  `php artisan db:seed --class=DemoDataSeeder`:
  ```text
   INFO Seeding database.

   Database\Seeders\DemoDataSeeder .. RUNNING
  Akun demo dibuat: 9; dilewati: 0.
   Database\Seeders\DemoDataSeeder .. 1,867 ms DONE
  ```
- **Rujukan implementasi resmi:** [Laravel 13 seeding](https://laravel.com/docs/13.x/seeding) untuk `run()`/`call()` dan [helper fake](https://laravel.com/docs/13.x/helpers#method-fake) untuk pemilihan locale. Tidak ada state factory, route, schema, enum, UI, atau paket baru. Catatan M7: nomor fixture tidak boleh dikirimi WhatsApp.


### MT-T4.1-01 — Skema pendaftaran, event dan FK pointer sesi (9 Nov 2026, D-97)

**Rencana dan batas:** hanya microtask ini (D-34), branch `feat/t4-1-tabel-pendaftaran` dari `staging`. (1) Test lebih dulu di `Feature/Database/AppointmentsSchemaTest.php` dan `AppointmentEventsSchemaTest.php`, serta dua perubahan harapan `AppointmentSessionsSchemaTest.php` yang disetujui D-97. Kontrak kolom/null/default/index/unique/FK dari schema §1/§4.4/§4.5/§4.11; sembilan status dan sumber/jenis event dari glossary §5; factory/state §2.3 dan D-97; relasi ERD §2. (2) Jalankan ketiga test sampai merah. (3) Buat tiga migration berurutan `create_appointments_table`, `create_appointment_events_table`, `add_current_appointment_foreign_key_to_appointment_sessions_table`; model/factory `Appointment` dan `AppointmentEvent`, relasi balik yang diizinkan, scope `consumingCapacity()` memakai enum lama. (4) Test terarah hijau, semua F2, periksa dev tanpa menampilkan rahasia, lalu `php artisan migrate:fresh` dan `php artisan db:seed` masing-masing tepat sekali; keluaran dicatat di sini. (5) Review perubahan, commit atas nama user dan merge `--no-ff` ke staging, branch dipertahankan. Tidak ada pekerjaan M4 lain.

**Daftar harapan lama → baru yang disetujui:** test index/FK sesi tanpa pointer → ditambah index `current_appointment_id` dan FK ke `appointments.id` dengan `set null`; test simpan pointer `PHP_INT_MAX` + queue_version 1 berhasil → fixture yang sama ditolak `QueryException`. Assertion sesi lain tetap; ini perubahan schema §4.11 butir 1 → butir 3, bukan penyesuaian test mengikuti kode. Penghapusan untuk membuktikan nullOnDelete/restrict hanya fixture pada database testing.

**Merah sebelum implementasi:** `php artisan test tests/Feature/Database/AppointmentsSchemaTest.php tests/Feature/Database/AppointmentEventsSchemaTest.php tests/Feature/Database/AppointmentSessionsSchemaTest.php` → exit **2**, **78 test: 19 lulus, 6 gagal assertion, 53 error, 63 assertion**, durasi 26.317 ms. Tabel `appointments`/`appointment_events` belum tersedia (metadata kosong), class `App\Models\Appointment`/`AppointmentEvent` belum ada, index/FK pointer belum ada dan pointer tidak valid belum ditolak. Log lokal `storage/logs/mt-t4-1-01-red.log` diabaikan git. Percobaan awal gagal akibat sandbox MySQL/port Pest; diulang dengan akses lokal dan kegagalan sandbox tidak dihitung sebagai bukti merah fitur.


**Hijau terarah:** perintah yang sama → exit **0**, **78/78 lulus, 290 assertion**, durasi 28.038 ms; log `storage/logs/mt-t4-1-01-green.log`. Percobaan implementasi pertama 76/78 lulus: dua kasus registered/late menemukan approver berbeda dari pembuat karena state menyalin objek User factory sebelum ID diselesaikan; diperbaiki memakai closure atribut tertunda sehingga approver mengambil ID pembuat yang sudah tersedia. Harapan test tetap. Metadata MySQL, unique referensi/nomor per sesi (termasuk banyak NULL), FK restrict/nullOnDelete, semua cast enum/waktu, scope sembilan status, relasi dan fixture D-97 teruji.

**Pemeriksaan F2 selain Pest lengkap:** `vendor/bin/pint --test` → passed; `vendor/bin/phpstan analyse --memory-limit=1G` → passed, **0 error**; `npm run check` → **98 file format, 91 file lint tanpa warning/error**; `npm run types:check` → exit **0**; `npm run test` → **124/124 pada 17 file**, exit **0**. Log lokal `storage/logs/mt-t4-1-01-{pint,phpstan,npm-check,types,vitest}.log`. Pemeriksaan service WhatsApp tidak berlaku karena service tidak disentuh. PHPStan memerlukan eskalasi untuk port lokal proses analisis; perintah F2 tidak diubah dan tanpa suppression.

**F2 lengkap:** `php artisan test` → exit **0**, **1.736/1.736 lulus, 9.723 assertion**, durasi 657.709 ms; log `storage/logs/mt-t4-1-01-f2-pest.log`. Semua pemeriksaan F2 lulus; tidak ada test yang di-skip, assertion yang dilonggarkan, atau suppression baru. Review sendiri mengikuti checklist F3 (tanpa subagent sesuai instruksi worker): perubahan sesuai D-97, `git diff --check` bersih; enum lama dipakai, tidak ada paket/route/Action/UI baru atau microtask M4 lain.

**Bukti dev setelah semua F2 hijau:** konfigurasi runtime `local`/MySQL/`toothfairy_poli_gigi` diperiksa tanpa query dan tanpa rahasia. `php artisan migrate:fresh` dijalankan **tepat sekali**, tanpa `--env`, exit **0**; seluruh **26 migration DONE**, termasuk tiga migration microtask ini. Berikut keluaran lengkap:

```text
Dropping all tables .. 105.04ms DONE

 INFO Preparing database.

 Creating migration table .. 7.72ms DONE

 INFO Running migrations.

 0001_01_01_000000_create_users_table .. 20.56ms DONE
 0001_01_01_000001_create_cache_table .. 13.70ms DONE
 0001_01_01_000002_create_jobs_table .. 23.21ms DONE
 2026_11_07_111409_create_permission_tables .. 74.33ms DONE
 2026_11_07_112110_create_activity_log_table .. 15.61ms DONE
 2026_11_07_112312_create_media_table .. 17.76ms DONE
 2026_11_07_151910_update_users_table .. 51.12ms DONE
 2026_11_07_151911_create_clinics_table .. 5.82ms DONE
 2026_11_07_151912_create_branches_table .. 24.84ms DONE
 2026_11_07_152834_create_number_sequences_table .. 4.69ms DONE
 2026_11_07_152835_create_patients_table .. 45.25ms DONE
 2026_11_07_153652_create_consent_texts_table .. 17.43ms DONE
 2026_11_07_153653_create_consents_table .. 30.18ms DONE
 2026_11_07_153654_create_system_settings_table .. 140.05ms DONE
 2026_11_08_000000_drop_email_from_users_table .. 14.26ms DONE
 2026_11_08_052239_create_doctors_table .. 19.79ms DONE
 2026_11_08_052240_create_doctor_branches_table .. 29.55ms DONE
 2026_11_08_063000_create_doctor_assistant_invites_table .. 45.87ms DONE
 2026_11_08_063001_create_doctor_assistant_assignments_table .. 59.36ms DONE
 2026_11_08_063002_create_medical_edit_delegations_table .. 43.53ms DONE
 2026_11_09_070000_create_practice_schedules_table .. 34.72ms DONE
 2026_11_09_070001_create_schedule_exceptions_table .. 42.52ms DONE
 2026_11_09_070002_create_appointment_sessions_table .. 53.70ms DONE
 2026_11_09_080000_create_appointments_table .. 112.35ms DONE
 2026_11_09_080001_create_appointment_events_table .. 30.24ms DONE
 2026_11_09_080002_add_current_appointment_foreign_key_to_appointment_sessions_table  18.14ms DONE
```

Sesudahnya `php artisan db:seed` dijalankan **tepat sekali**, tanpa `--env`/`--class`, exit **0**; role, klinik, consent, setting dan akun demo dipulihkan (9 dibuat, 0 dilewati). Berikut keluaran lengkap:

```text
INFO Seeding database.

 Database\Seeders\RoleAndPermissionSeeder .. RUNNING
 Database\Seeders\RoleAndPermissionSeeder .. 419 ms DONE

 Database\Seeders\ClinicSeeder .. RUNNING
 Database\Seeders\ClinicSeeder .. 6 ms DONE

 Database\Seeders\ConsentTextSeeder .. RUNNING
 Database\Seeders\ConsentTextSeeder .. 3 ms DONE

 Database\Seeders\SystemSettingSeeder .. RUNNING
 Database\Seeders\SystemSettingSeeder .. 3 ms DONE

 Database\Seeders\DemoDataSeeder .. RUNNING
Akun demo dibuat: 9; dilewati: 0.
 Database\Seeders\DemoDataSeeder .. 2,004 ms DONE
```

Tidak menjalankan perintah DB manual lain; tidak ada usulan atau penyimpangan di luar D-97.

Rujukan resmi: [migration dan FK Laravel 13](https://laravel.com/docs/13.x/migrations#foreign-key-constraints), [relasi model](https://laravel.com/docs/13.x/eloquent-relationships), [factory dan atribut relasi](https://laravel.com/docs/13.x/eloquent-factories#defining-relationships-within-factories), [cast enum](https://laravel.com/docs/13.x/eloquent-mutators#enum-casting). Tidak ada penanda `[VERIFIKASI]` tersisa pada bagian schema §4.4/§4.5/§4.11 yang memerlukan perubahan dokumen skema.

### MT-T3.2-01 — Action GenerateSessions (TC-15/46, D-98)

**Rencana yang disetujui:** hanya `app/Actions/Schedules/GenerateSessions.php`, `tests/Feature/Schedules/GenerateSessionsTest.php` dan dokumen 03 §6/08 §4/D-98. Test Feature ditulis pertama: pemotongan durasi dan sisa, kapasitas/default sesi, konversi WIB/WITA/WIT termasuk UTC tanggal sebelumnya, hari ini/horizon lokal cabang, pengecualian tepat scope/tanggal, jadwal/dokter/cabang/praktik nonaktif atau hilang, tanpa filter akun/onboarding tambahan, idempotensi/jumlah insert, seluruh atribut sesi existing dengan sembilan status pendaftar, sesi kosong/manual/lintas cabang/semua state, benturan ID jadwal, horizon 12 bulan inklusif/config/akhir bulan/tahun kabisat. Jalankan test sampai merah karena Action belum ada → implementasi → test hijau → semua F2 → review sendiri F3 → commit dan merge staging. Waktu dibekukan; horizon 0 hanya fixture untuk mengisolasi satu tanggal, kasus TC-46 memakai 12 bulan dan 1 bulan. Opsi hapus/terbit ulang sesi kosong DITUNDA sebagai temuan terbuka untuk user; generator hanya menambah. Tanpa command/scheduler/notifikasi atau DB manual.

**Bukti merah:** sebelum Action dibuat, `php artisan test tests/Feature/Schedules/GenerateSessionsTest.php` → exit **2**, **42 test / 0 lulus / 42 error / 0 assertion**, durasi 15.086 ms; semua error **`Target class [App\Actions\Schedules\GenerateSessions] does not exist.`** (Container.php:1151). Log `storage/logs/mt-t3-2-01-red.log`. Percobaan sandbox lebih dulu tertahan akses MySQL/socket lokal; bukti merah di atas berasal dari perintah yang sama sesudah eskalasi, bukan galat lingkungan.

**Bukti hijau:** perintah yang sama setelah implementasi → exit **0**, keluaran `{"tool":"pest","result":"passed","tests":42,"passed":42,"assertions":204,"duration_ms":19265}`; log `storage/logs/mt-t3-2-01-green.log`. Percobaan pertama setelah implementasi: 30/42 lulus, 12 gagal hanya karena urutan key array atribut factory berbeda dari model hasil SELECT (nilai identik). Fixture baseline appointment/manual kini dibaca ulang melalui `refresh()` sebelum snapshot; seluruh assertion strict dan harapan bisnis tetap. Log percobaan itu `storage/logs/mt-t3-2-01-first-green-attempt.log`.

**Hasil verifikasi:** sesi baru memiliki sumber/cabang/dokter, kapasitas jadwal, Open/pointer null/versi 0 dan timestamps UTC; pemotongan durasi minimal 1 menit, sisa pendek dan akhir tepat sesuai dokumen. Zona WIB/WITA/WIT termasuk 08.00 WIT = 23.00 UTC hari sebelumnya teruji; hari ini tetap mencakup sesi yang lewat. Rentang 9 Nov 2026–9 Nov 2027 menghasilkan 366 tanggal inklusif, tanpa tanggal di luar rentang; horizon lokal WITA/WIT meliputi tanggal yang belum dimulai di WIB. Config 1 bulan dan 29 Feb → 28 Feb menguji `addMonthsNoOverflow`. Semua status pendaftar dan state sesi existing dipertahankan beserta ID/atribut/pointer/timestamps; sesi kosong tidak dihapus. Tidak ada penanda `[VERIFIKASI]` pada kontrak §6 yang masih perlu dibuka; opsi penghapusan tetap keputusan tertunda D-98.

Rujukan resmi: [Laravel 13 insertOrIgnore](https://laravel.com/framework/docs/13.x/queries#insert-statements), [return jumlah insert](https://api.laravel.com/docs/13.x/Illuminate/Database/Query/Builder.html#method_insertOrIgnore), [Carbon penambahan bulan tanpa overflow](https://carbon.nesbot.com/guide/date-time-manipulation/addition-and-subtraction.html). Action memakai eager loading `branch.scheduleExceptions` dan query pasangan aktif yang berkorelasi pada dokter **serta** cabang; tidak ada SELECT relasi per jadwal. Setiap batch satu tanggal ditulis satu `insertOrIgnore` atomik; tidak ada perubahan kuota/antrean atau write lain yang saling bergantung.

**F2 lengkap (9 Nov 2026):** semua perintah exit **0**:

```text
vendor/bin/pint --test
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}
php artisan test
{"tool":"pest","result":"passed","tests":1778,"passed":1778,"assertions":9927,"duration_ms":650902}
npm run check
pass: All 98 files are correctly formatted (594ms, 8 threads)
pass: Found no warnings or lint errors in 91 files (1.0s, 8 threads)
npm run types:check
> tsc --noEmit
npm run test
Test Files  17 passed (17)
Tests  124 passed (124)
Duration  3.19s
```

Log Pest penuh `storage/logs/mt-t3-2-01-f2-pest.log`; seluruh log lokal diabaikan git. Pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh. Review sendiri sesuai F3 (tanpa subagent sesuai tugas): cakupan lima file yang diizinkan, tanpa paket/route/enum/schema/UI baru, tanpa suppression/skip/perubahan harapan test; `git diff --check` bersih. Tidak menjalankan perintah DB manual. Usulan atau penyimpangan baru: **tidak ada**; hanya temuan opsi hapus/terbit ulang sesi kosong yang ditunda sesuai D-98.

### MT-T3.2-02 — Command penerbitan sesi dan scheduler (SCHED-05, D-99)

**Rencana yang disetujui:** `tests/Feature/Schedules/GenerateSessionsCommandTest.php` ditulis pertama untuk Action dipanggil sekali tanpa argumen, ringkasan hasil 7 dan 0 serta exit sukses; scheduler mendaftarkan tepat satu command, cron harian `0 1 * * *`, zona server `app.timezone`, tanpa `withoutOverlapping`/`onOneServer`; waktu dibekukan pada 00:59, 01:00, 01:01 dan 01:00 hari berikutnya. Test `schedule:list` memeriksa ekspresi serta nama command dan melarang pemanggilan Action. Setelah merah: command tipis dan `routes/console.php`, test hijau, seluruh F2, dokumen 02 §6/03 §2.2/08 §4/D-99, review sendiri lalu commit/merge staging. Tidak menjalankan generator ke database development.

**Bukti merah:** sebelum command/jadwal ditulis, `php artisan test tests/Feature/Schedules/GenerateSessionsCommandTest.php` → exit **2**, **4 test / 0 lulus / 2 gagal / 2 error / 10 assertion**, durasi 2.693 ms; keluaran menunjukkan **`The command "app:generate-sessions" does not exist.`**, **`Failed asserting that actual size 0 matches expected size 1.`** dan **`Output does not contain "0 1 * * *".`**. Log lokal `storage/logs/mt-t3-2-02-red.log`. Percobaan sandbox tertahan MySQL/port Pest; bukti merah ini berasal dari perintah sama setelah eskalasi, bukan kegagalan lingkungan.

**Bukti hijau:** perintah sama setelah implementasi → exit **0**, keluaran **`{"tool":"pest","result":"passed","tests":4,"passed":4,"assertions":19,"duration_ms":2479}`** (`storage/logs/mt-t3-2-02-green.log`). Percobaan pertama 3/4 lulus: dua `expectsOutputToContain` pada satu baris di PendingCommand saling memakai satu pemanggilan mock `doWrite`, sehingga pemeriksaan kedua tidak terpenuhi walau teks ada. Cara membaca output dikoreksi ke `Artisan::call` + `Artisan::output` dan **kedua harapan cron/nama command tetap diperiksa**, tanpa perubahan harapan bisnis.

**Hasil verifikasi:** `GenerateSessionsCommand` hanya memanggil Action dan mencetak jumlah insert aktual D-98, tanpa query/aturan bisnis baru. Scheduler tepat satu command pada 01:00 server (UTC), tidak due pada 00:59/01:01 dan kembali due pada 01:00 hari berikutnya; tidak memasang opsi tambahan D-99. `php artisan schedule:list` (exit 0, read-only) menghasilkan:

```text
 0 1 * * * php artisan app:generate-sessions Next Due: 18 jam dari sekarang
```

Rujukan resmi: [console tests](https://laravel.com/docs/13.x/console-tests#expecting-input-output), [mock container](https://laravel.com/docs/13.x/mocking#mocking-objects), [scheduler](https://laravel.com/docs/13.x/scheduling#scheduling-artisan-commands), [Schedule::events](https://api.laravel.com/docs/13.x/Illuminate/Console/Scheduling/Schedule.html#method_events) dan [Event::isDue](https://api.laravel.com/docs/13.x/Illuminate/Console/Scheduling/Event.html#method_isDue). Jadwal dan perintah daftar diverifikasi tanpa menjalankan generator ke DB development; tidak ada penanda `[VERIFIKASI]` baru yang tertunda.

**F2 lengkap (9 Nov 2026):** semua perintah berikut exit **0**:

```text
vendor/bin/pint --test
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}
php artisan test
{"tool":"pest","result":"passed","tests":1782,"passed":1782,"assertions":9946,"duration_ms":743996}
npm run check
pass: All 98 files are correctly formatted (738ms, 8 threads)
pass: Found no warnings or lint errors in 91 files (831ms, 8 threads)
npm run types:check
> tsc --noEmit
npm run test
Test Files  17 passed (17)
Tests  124 passed (124)
Duration  3.06s
```

Log suite penuh `storage/logs/mt-t3-2-02-f2-pest.log`; semua log lokal diabaikan git. Pemeriksaan service WhatsApp tidak berlaku karena service tidak disentuh. Review sendiri F3 selesai: tujuh file dalam cakupan izin, command tanpa logika bisnis/query/catch, jadwal sesuai D-99, tanpa paket/HTTP route/props/schema/enum/UI baru atau suppression/skip; `git diff --check` bersih. Teks ringkasan/description sesuai jawaban orchestrator, seluruh harapan bisnis test dipertahankan. Kontrak dan hasil ditulis di 02 §6, 03 §2.2, 08 §4 serta D-99; tidak ada `[VERIFIKASI]` tertunda, perintah DB manual atau eksekusi generator ke DB dev. Usulan atau penyimpangan: **tidak ada**.

### MT-T3.3-01 — Sesi manual dan perubahan sesi (TC-15/16/36, D-100)

Rencana yang disetujui: `tests/Feature/Access/IdorTest.php` dataset `route sesi berparameter` terlebih dahulu, lalu `tests/Feature/Schedules/UpdateSessionTest.php`, jalankan merah sebelum kode fitur. Harapan dari SCHED-06/07/08/09/10/12, schema §4.3/§5.1/§5.3 dan D-100: create manual null sumber, whitelist/UTC, PATCH parsial dan state, bentrok penuh/sebagian/lintas cabang dan interval bersentuhan, cancelled/unique, kuota semua sembilan status, guard sementara pendaftar, waktu berjalan/selesai, scope D-90/gerbang D-92, Resource/filter hari lokal tanpa pagination, audit atomik/rollback serta urutan kunci dokter → sesi dan versi tepat sekali. Setelah merah: Action bersama SaveSession + dua Action publik, request/Policy/Resource/controller/route/terjemahan → hijau → seluruh F2 → dokumentasi → self-review → commit/merge staging. TC-16 memverifikasi kapasitas aktual, jumlah/sisa dan guard; booking HTTP belum ada dan diuji di M4. Guard SCHED-12 sementara wajib diganti daftar terdampak/notifikasi di MT-T3.4-01.


**Bukti merah:** sebelum route/Action/Policy sesi dibuat, `php artisan test tests/Feature/Access/IdorTest.php tests/Feature/Schedules/UpdateSessionTest.php` → exit **2**, **134 test, 17 lulus, 8 gagal, 109 error, 82 assertion**, durasi **51.774 ms**. Pesan: `Route [staff.sessions.update] not defined.`, `Route [staff.sessions.store] not defined.`, `Target class [App\Actions\Schedules\UpdateSession] does not exist.` dan Policy belum menghasilkan 404. Log `storage/logs/mt-t3-3-01-red.log`; percobaan sandbox awal tertahan MySQL/port Pest, bukti merah diambil setelah eskalasi dengan perintah yang sama.

**Regresi kunci merah:** assertion baru bahwa SELECT pertama di transaksi harus lock dokter, sebelum koreksi urutan baca → `php artisan test tests/Feature/Schedules/UpdateSessionTest.php --filter='kedua Action'` exit **1**, **2 test / 1 lulus / 1 gagal / 7 assertion**; pesan `select * from appointment_sessions ... limit 1` belum memuat `doctors`. Log `storage/logs/mt-t3-3-01-lock-red.log`. Pembacaan identitas dokter immutable dipindah sebelum transaksi, lalu dokter dikunci sebelum reload/lock sesi dan query lain; scope, booking dan overlap memakai data setelah kunci.

**Bukti hijau terarah:** perintah pertama yang sama → exit **0**, `{"tool":"pest","result":"passed","tests":134,"passed":134,"assertions":842,"duration_ms":56366}` di `storage/logs/mt-t3-3-01-green.log`, mencakup regresi kunci. Dari percobaan awal 126/134 lulus, delapan kegagalan hanya urutan key atribut factory vs hydration; sesuai izin `msg_337255b5bfbc`, **setup** `$before` dinormalkan dengan `refresh()`, assertion dan seluruh harapan nilai/akses/pesan tetap. Tidak mengubah test lama untuk mengikuti kode.

**Verifikasi cast:** PHPDoc cast lama `class-string<SessionState>` tidak memberikan nama class literal ke Larastan; percobaan anotasi umum yang disetujui juga kehilangan tipe tanggal karena model direfleksikan tanpa constructor Laravel 13. Izin lanjutan `msg_6403a1c1a16a`: shape tepat `array{starts_at: 'datetime', ends_at: 'datetime', state: SessionState::class}`; **hanya PHPDoc AppointmentSession berubah**, isi casts/runtime/schema/config tetap. Probe tipe terisolasi membuktikan literal yang tepat, file PHP probe sudah dihapus; log `storage/logs/mt-t3-3-01-cast-probe.log` hanya berisi dump tipe yang disengaja dan bukan pemeriksaan F2. PHPStan F2 sesudah koreksi **passed, errors 0**; tanpa suppression/baseline/inline override untuk menutupi temuan.

**Hasil kontrak:** sesi manual/pembaruan tervalidasi, bentrok setengah terbuka lintas cabang ditolak, cancelled diabaikan tetapi unique tetap, kapasitas aktual dan seluruh status pemakai kuota diuji, versi naik sekali/no-op tidak menulis, audit atomik dan rollback, scope/403/404 serta gerbang D-92 lulus. GET Resource/filter harian lokal cabang tanpa pagination, tanggal default jam klinik, state dan pilihan dokter/cabang sesuai 03 §2.2; `withoutVite()` dan component false hanya sementara untuk halaman belum ada, wajib dilepas MT-T3.3-02. Guard sesi berpendaftar sementara wajib diganti MT-T3.4-01, booking HTTP TC-16 dilanjut M4 sesuai D-100. Tidak ada penanda `[VERIFIKASI]` microtask ini yang belum dipenuhi; UI/UAT tidak dikerjakan backend.


**F2 Pest percobaan pertama (belum lulus):** perintah resmi `php artisan test > storage/logs/mt-t3-3-01-f2-pest.log 2>&1` berhenti exit **2** sebelum ringkasan hasil, dengan `Allowed memory size of 134217728 bytes exhausted (tried to allocate 360448 bytes)` pada `vendor/pestphp/pest-plugin-browser/src/Drivers/LaravelHttpServer.php:460` (`rewriteAssetUrl` saat memuat aset) di `AcceptConsentFlowTest`. Tidak menganggapnya hijau. Pemeriksaan read-only `php artisan test --list-suites -d memory_limit=1G` hanya memeriksa penerusan opsi dan daftar (Browser 358, Concurrency 4, Feature 1238, Unit 299 = 1899 test), **bukan menjalankan test**; usulan menjalankan suite dengan opsi memori **belum disetujui**. Koordinator `msg_d2f41bedbdd6` meminta tepat satu pengulangan perintah resmi tanpa perubahan opsi/config/php.ini/vendor, log `storage/logs/mt-t3-3-01-f2-pest-retry.log`; bila memori gagal lagi wajib meminta keputusan user melalui orchestrator sebelum perubahan perintah F2. Semua kode/assertion tetap dan belum commit/merge.


**Pengulangan resmi juga gagal memori:** tepat satu `php artisan test > storage/logs/mt-t3-3-01-f2-pest-retry.log 2>&1` sesuai `msg_d2f41bedbdd6` → exit **2**, kembali `Allowed memory size of 134217728 bytes exhausted (tried to allocate 360448 bytes)` pada **LaravelHttpServer.php:460**, tanpa ringkasan akhir suite. Tidak mengubah kode/config/php.ini/vendor, opsi F2, assertion atau skip. Worker berhenti dan meminta orchestrator meneruskan keputusan memori proses kepada user; **F2 belum hijau, belum commit/merge**.


**Penyelesaian konfigurasi atas keputusan USER D-101:** `msg_03a50f9f965d` mengizinkan tepat satu baris `<ini name="memory_limit" value="1G"/>` pada blok `<php>` phpunit.xml, berikut catatan singkat 06 §F2 dan keputusan D-101. Perintah F2 tetap `php artisan test` tanpa opsi, php.ini global/vendor/assertion/skip tetap; dua kegagalan suite penuh di atas menjadi bukti merah konfigurasi sebelum penambahan baris. Pemeriksaan final dijalankan persis ke `storage/logs/mt-t3-3-01-f2-pest-final.log`.


**F2 final lengkap — seluruhnya exit 0 (9 Nov 2026):** setelah satu baris konfigurasi D-101, perintah Pest tetap persis tanpa opsi tambahan dan seluruh suite selesai:

```text
vendor/bin/pint --test
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}
php artisan test
{"tool":"pest","result":"passed","tests":1899,"passed":1899,"assertions":10714,"duration_ms":806029}
npm run check
pass: All 98 files are correctly formatted (716ms, 8 threads)
pass: Found no warnings or lint errors in 91 files (1.1s, 8 threads)
npm run types:check
> tsc --noEmit
npm run test
Test Files 17 passed (17)
Tests 124 passed (124)
Duration 3.31s
```

Log final suite penuh **storage/logs/mt-t3-3-01-f2-pest-final.log**; lima pemeriksaan lain di **mt-t3-3-01-pint.log / phpstan.log / check.log / types.log / vitest.log** dalam storage/logs. Lima pemeriksaan tersebut sudah lulus pada kode PHP/TS final sebelum perubahan satu baris XML D-101 dan catatan dokumen, tanpa perubahan source terkait sesudahnya; tidak diulang tanpa alasan. Log awal/ulang yang gagal memori dipertahankan sebagai bukti, bukan hasil final. `php artisan route:list --path=staff/sessions` exit 0 menampilkan tepat GET|HEAD staff.sessions.index, POST staff.sessions.store dan PATCH staff.sessions.update.

**Review F3 sendiri:** 22 file dalam izin awal/tambahan D-100/D-101; resource whitelist, scope pasangan, permission, waktu UTC, count SQL/eager load, kunci dokter → sesi, before/after atomik, rollback, versi dan guard sementara diperiksa. `git diff --check` serta staged check bersih; tidak memakai subagent, paket baru, suppression, skip, perubahan harapan test atau perintah DB manual. Isi casts model tetap; satu-satunya perubahan runtime test di phpunit.xml adalah baris memori D-101. Service WhatsApp tidak disentuh sehingga dua pemeriksaannya tidak berlaku. Kontrak di 03 §2.2, catatan F2 di 06 §F2, bukti di 08 §4, keputusan USER overlap D-100 dan memori D-101 di decision log; tidak ada `[VERIFIKASI]` microtask ini yang tertunda. UI MT-T3.3-02, daftar terdampak/notifikasi MT-T3.4-01 dan booking HTTP M4 tetap tiket berikut sesuai D-100. Usulan/penyimpangan di luar izin: **tidak ada**; temuan memori telah diselesaikan oleh keputusan user D-101.


### MT-T3.3-02 — Halaman `staff/sessions/index` (SCHED-06/08/09, D-102)

Test ditulis lebih dulu dari design/06 §4, design/04 §5.2/§7.1/§8.2, design/07 §3/§5, kontrak D-100 dan teks D-102: `tests/Browser/SessionManagementFlowTest.php` (18 test: h1/judul/filter/tombol utama/total/kolom/isi baris; tone badge, terisi rata kanan `tabular-nums`, urut props, zona WITA; tanggal bawaan zona klinik; filter tanggal/dokter/cabang lewat URL; kosong + tanpa praktik; sheet buat + simpan + tetap di tanggal filter; galat jam selesai & bentrok di bawah field + fokus; sheet ubah nilai lokal + teks bantu kuota + kuota < pendaftar; ubah kuota & status; guard sementara pembatalan berpendaftar; fokus terkurung/Esc/kembali ke pemicu; keyboard; 390/768/1440 tanpa scroll horizontal + target sentuh; ponsel daftar; menu Sesi), `resources/js/components/sessions/session-options.test.tsx` (helper baru) dan `app-sidebar.test.tsx` (item Sesi; harapan lama "hanya Jadwal, tanpa Sesi" diganti atas D-102). `withoutVite()` dan `component('staff/sessions/index', false)` di `UpdateSessionTest` dilepas.

**Bukti merah:** `npx vp test run resources/js/components/sessions resources/js/components/app-sidebar.test.tsx` → 2 file gagal, 2 test gagal / 17 lulus (`Failed to resolve import "@/components/sessions/session-options"`, `Unable to find an accessible element with the role "link" and name "Sesi"`); `php artisan test tests/Feature/Schedules/UpdateSessionTest.php --filter="kontrak daftar"` → gagal `Not a valid Inertia response.` (halaman belum ada); `php artisan test tests/Browser/SessionManagementFlowTest.php` → `{"result":"failed","tests":18,"passed":0,"failed":18}`. Log `storage/logs/mt-t3-3-02-red-{vitest,feature,browser}.log`.

**Bukti hijau terarah:** `php artisan test tests/Browser/SessionManagementFlowTest.php tests/Feature/Schedules/UpdateSessionTest.php` → `{"result":"passed","tests":134,"passed":134}`; Vitest dua file 32/32. Cek visual screenshot 390/768/1440 (halaman + sheet Ubah), file screenshot/test sementara dihapus.

**F2 (9 Nov 2026), semua exit 0:**

```text
vendor/bin/pint --test
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}
php artisan test
{"tool":"pest","result":"passed","tests":1917,"passed":1917,"assertions":10935,"duration_ms":880335}
npm run check
pass: All 103 files are correctly formatted
pass: Found no warnings or lint errors in 96 files
npm run types:check
> tsc --noEmit
npm run test
Test Files 18 passed (18)
Tests 137 passed (137)
```

Log suite penuh `storage/logs/mt-t3-3-02-f2-pest.log` (diabaikan git). Pemeriksaan service WhatsApp tidak berlaku. Tanpa paket baru, skip, perubahan backend, atau perintah DB manual. Izin tambahan `practice-fields.tsx` (pelebaran tipe saja) dicatat di D-102; `ScheduleManagementFlowTest` dan Vitest jadwal tetap hijau dalam suite penuh.

### MT-T3.4-01 — Pendaftar sesi terdampak dan SessionChanged (SCHED-09/12, TC-16, D-103)

**Kontrak dan rencana yang disetujui:** ask `msg_77015ab08f6e` dijawab `msg_c5700ffb609e` sebagai D-103; izin PHPDoc model tambahan `msg_1166ff9ef8d2`. Test Feature/schema lebih dulu → merah → generator notifications tanpa migrate dev → SaveSession/notifikasi/Resource daftar → hijau → seluruh F2 → review sendiri → commit user dan merge `--no-ff` staging. Props/pemicu/penerima/payload di system design §2.2/§6/§9; daftar harapan lama → baru yang disetujui ditulis eksplisit di decision log D-103.

**File test:** `tests/Feature/Schedules/SessionChangedTest.php`, `tests/Feature/Database/NotificationsSchemaTest.php`, `tests/Feature/Schedules/UpdateSessionTest.php` dan test Browser penolakan sementara yang terkait. Migration generator `2026_11_09_094120_create_notifications_table.php`; tidak ada route baru, sehingga dataset route IDOR lama tetap dan akses sesi diuji lagi melalui suite penuh.

**Bukti merah awal, sebelum implementasi:**

```text
php artisan test tests/Feature/Database/NotificationsSchemaTest.php tests/Feature/Schedules/SessionChangedTest.php tests/Feature/Schedules/UpdateSessionTest.php --filter='notifications memakai|D-103|guard sementara'
exit 1; tests 10; passed 1; failed 9; assertions 16; duration_ms 4420
```

Log `storage/logs/mt-t3-4-01-red.log`. Kegagalan membuktikan tabel notifications belum ada, guard lama menolak perubahan dengan 422, `sessions.0.affected_appointments` belum ada, serta alur belum sampai pada audit yang sengaja digagalkan. Pada satu dataset Closed, assertion HTTP awal masih mengharapkan 2xx walaupun kontrak D-100 sukses melalui redirect; assertion diperbaiki ke redirect `staff.sessions.index` tanpa galat, bukan mengubah kontrak HTTP produk. Delapan kegagalan lain tetap merupakan bukti fitur belum tersedia. Percobaan awal yang tertahan sandbox MySQL/port Pest tidak dianggap bukti merah fitur; perintah diulang dengan izin akses lokal.

**Peninjauan ulang seluruh perubahan belum-commit:** diagnosis memisahkan assertion pengiriman dari pembanding payload pada test “perubahan waktu”; `storage/logs/mt-t3-4-01-payload-diagnosis.log` → exit 1, satu test gagal, 5 assertion: notifikasi memang terkirim, tetapi harapan `after.ends_at=01:35Z` berbeda dari request yang hanya mengubah awal dan mempertahankan akhir `01:30Z` sesuai PATCH parsial D-100. **Setup** dilengkapi `end_time=08:35`, nilai harapan payload tidak diubah, dan penggantian transaction manager percobaan dihapus; manager bawaan RefreshDatabase dipakai. Test yang sama → exit 0, 1/1, 5 assertion, `duration_ms 1728`, `storage/logs/mt-t3-4-01-payload-verified.log`.

**Regresi hasil review — test lebih dulu:**

```text
php artisan test tests/Feature/Schedules/SessionChangedTest.php
exit 1; tests 28; passed 26; failed 2; assertions 293; duration_ms 10452
```

Log `storage/logs/mt-t3-4-01-review-red.log`; dua kegagalan: model sesi yang dimutasi setelah Action mengubah ID di payload callback tertunda, dan ID booking pada audit sesi asal ikut muncul sebagai dampak sesi tujuan setelah booking berpindah. Kode diperbaiki dengan membuat snapshot notifikasi sebelum callback commit serta menggabungkan ID audit per subject sesi dan mencocokkan sesi booking saat ini. Harapan dua test tetap. Perintah yang sama → exit 0, **28/28, 296 assertion, duration_ms 14825**, log `storage/logs/mt-t3-4-01-review-green.log`.

**Hijau Feature akhir:**

```text
php artisan test tests/Feature/Database/NotificationsSchemaTest.php tests/Feature/Schedules/SessionChangedTest.php tests/Feature/Schedules/UpdateSessionTest.php
{"tool":"pest","result":"passed","tests":149,"passed":149,"assertions":1109,"duration_ms":51114}
```

Log `storage/logs/mt-t3-4-01-green-focused.log`. Cakupan: kuota aktual seluruh sembilan status, pesan jumlah dan tanpa penghapusan/perubahan booking; perubahan jam/tanggal dan enam transisi state berpendaftar; whitelist payload/Resource, nama pasien dan waktu UTC/zona cabang; satu notifikasi database per pasien keluarga serta tanpa fallback offline; pending/completed/no_show tetap terdampak, rejected/cancelled tidak; kuota saja/no-op/sesi kosong tanpa notifikasi; callback menunggu transaksi aplikasi terluar; rollback audit dan rollback luar membuang notifikasi, termasuk tidak terkirim pada commit berikutnya; payload tetap saat sesi diubah dua kali dalam transaksi luar/model hasil Action dimutasi; daftar bertahan GET ulang/filter, gabungan audit tanpa duplikasi, penyingkiran booking yang berpindah/tidak lagi memakai kuota, booking baru tanpa audit belum terdampak; scope dokter dan 404 tulis di luar scope; eager loading pasien satu query untuk beberapa sesi; schema UUID/morph bigint/index/text/read_at/timestamps persis generator.

**Verifikasi afterCommit:** test menambahkan transaksi aplikasi di dalam transaksi wrapper RefreshDatabase, menjalankan Action yang mempunyai transaksi sendiri, membuktikan belum ada notifikasi sesudah Action selesai dan baru ada sesudah transaksi aplikasi luar commit. Pengelola transaksi testing Laravel mengabaikan wrapper test; tidak melakukan physical commit fixture atau perintah database manual. Jalur database nyata juga diperiksa melalui relasi `User::notifications`, bukan hanya Notification::fake. Seluruh test memakai database testing yang diatur phpunit.xml.

**Verifikasi metadata dan schema:** Larastan awal menemukan status Appointment terbaca string; sesuai izin tambahan D-103, hanya PHPDoc cast source/status diganti literal `AppointmentSource::class`/`AppointmentStatus::class`, semua key tanggal dan isi casts tetap. Daftar ID audit dibentuk `array_values` dari ID bertipe int, tanpa memperlebar kontrak list atau suppression. Model User sudah Notifiable dan tidak diubah. Hasil generator notifications sesuai schema §2, sehingga tidak perlu penyesuaian schema bisnis; tidak ada label `[VERIFIKASI]` schema tiket ini yang tertunda. Tidak menjalankan migrate/seed manual, tidak mengubah .env atau konfigurasi memory D-101.

**Pest penuh percobaan awal dihentikan:** review menemukan satu test Browser yang masih memeriksa guard sementara D-100. Run `php artisan test > storage/logs/mt-t3-4-01-f2-pest.log 2>&1` dihentikan agar test itu diperbarui sesuai izin penggantian guard D-103; SIGINT menghasilkan ringkasan parsial `tests=1018, passed=1018, assertions=4857, duration_ms=252450` dan exit 0, tetapi **bukan bukti F2 lengkap**. Daftar lama → baru test Browser dicatat di D-103; kode produk tidak diubah untuk memenuhi test lama. Run Browser terkait dan Pest penuh final dilakukan sesudah penggantian ini.

**Browser terkait hijau setelah penggantian guard sementara:**

```text
php artisan test tests/Browser/SessionManagementFlowTest.php
{"tool":"pest","result":"passed","tests":18,"passed":18,"assertions":223,"duration_ms":21665}
```

Log `storage/logs/mt-t3-4-01-browser.log`; test memeriksa pembatalan sukses/toast/badge, booking utuh dan baris database SessionChanged, serta seluruh alur halaman Sesi yang sudah ada. Tampilan daftar/badge terdampak masih MT-T3.4-02.

**F2 final — semua pemeriksaan yang berlaku exit 0 (9 November 2026):**

```text
vendor/bin/pint --test
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}
php artisan test
{"tool":"pest","result":"passed","tests":1950,"passed":1950,"assertions":11283,"duration_ms":720227}
npm run check
pass: All 103 files are correctly formatted (670ms, 8 threads)
pass: Found no warnings or lint errors in 96 files (1.2s, 8 threads)
npm run types:check
> tsc --noEmit
npm run test
Test Files 18 passed (18)
Tests 137 passed (137)
```

Log lengkap: `storage/logs/mt-t3-4-01-f2-pest-final.log`, `mt-t3-4-01-pint.log`, `mt-t3-4-01-phpstan.log`, `mt-t3-4-01-check.log`, `mt-t3-4-01-types.log`, `mt-t3-4-01-vitest.log` (lima terakhir juga di storage/logs). Perintah Pest persis `php artisan test` tanpa opsi tambahan, memori tetap D-101. Run final selesai secara normal, bukan ringkasan parsial run yang dihentikan di atas. Tidak ada perubahan source/test sesudah run final dimulai; sesudah hijau hanya catatan dokumen yang dilengkapi. Npm diperiksa pada source frontend yang sama dan tidak diulang tanpa perubahan TS/JS; dua pemeriksaan WhatsApp tidak berlaku karena service tidak disentuh.

**Review F3 sendiri:** seluruh 15 file baru/berubah diperiksa lagi terhadap PRD, D-103 dan batas izin, termasuk file dari giliran sebelum pergantian model. Guard kapasitas/jam/bentrok, scope/gerbang D-100 dan kunci dokter → sesi tetap; daftar/audit/version atomik, status pemakai kuota satu sumber, callback menunggu commit terluar, rollback, immutable payload, penerima keluarga/offline serta whitelist tanpa klinis diperiksa lewat test dan kode. Query audit/booking/pasien berkelompok, tanpa N+1; no-op tidak menulis, tidak ada booking yang dipindah/dihapus. Satu-satunya perubahan Appointment adalah PHPDoc yang diizinkan; User/runtime casts/schema bisnis tetap. Tidak ada skip, suppression, paket baru, helper worker, perubahan isi .env, push, perubahan riwayat atau perintah DB manual. Tidak menulis tampilan baru; MT-T3.4-02 memakai kontrak daftar di 03 §2.2, panel notifikasi tetap T5.6, OQ-07 tetap terbuka. `git diff --check` bersih; branch **feat/t3-4-sesi-terdampak** dari staging **1865d6d** dipertahankan untuk alur commit/merge sesuai D-35. Usulan/penyimpangan di luar izin: **tidak ada**.


### MT-T3.4-02 — Tampilan sesi terdampak `staff/sessions/index` (SCHED-12, D-103, D-104)

**Keputusan tampilan:** ask `msg_bcde66344fad` dijawab `msg_ced4aed36514` sebagai D-104 (badge "Terdampak" warning di sel Status; daftar baca-saja "Pendaftar terdampak" di sheet Ubah sesi di atas field; tanpa tautan/aksi, OQ-07).

**Test ditulis lebih dulu:** `tests/Browser/SessionManagementFlowTest.php` +7 test (badge warning hanya pada baris terdampak dan berada di sel Status; daftar nama/nomor referensi/badge status tone design/04 §5.1 urut ID, seksi di atas field, tanpa tautan/tombol/tabindex; tidak tampil pada sesi tanpa terdampak dan "Buat sesi manual"; alur ubah status lewat sheet memunculkan badge + daftar dan bertahan setelah reload; keyboard Enter/Tab terkurung/Esc kembali ke pemicu; 390/768/1440 tanpa scroll horizontal). Vitest `session-options.test.tsx` +3 (`APPOINTMENT_STATUS_TONE`, `appointmentStatusTone`, `isAffected`). Fixture daftar terdampak memakai audit `schedules/update_session` seperti `SessionChangedTest`.

**Bukti merah:**

```text
npx vitest run resources/js/components/sessions/session-options.test.tsx
Tests 3 failed | 13 passed (16)
php artisan test tests/Browser/SessionManagementFlowTest.php --filter='D-104'
{"result":"failed","tests":7,"passed":0,"failed":7}   # @session-N-affected / h3 "Pendaftar terdampak" / @affected-appointment-N tidak ditemukan
```

**Hijau terarah:** Browser file 25/25 (diulang 3 kali, `storage/logs/mt-t3-4-02-session-flow-repeat.log`); Browser suite 383/383 (`storage/logs/mt-t3-4-02-browser.log`). Cek visual screenshot 390/768/1440 (baris + sheet), test/screenshot sementara dihapus.

**Catatan run:** run Pest penuh pertama menggantung >3 jam dan dihentikan atas perintah orchestrator (hanya PID proses test); tidak terulang — Browser suite dan dua run penuh berikutnya selesai normal (±17 menit). Run penuh kedua menemukan satu kegagalan timing di test baru (klik "Buat sesi manual" sebelum sheet sebelumnya selesai tertutup); diperbaiki dengan menunggu `assertMissing('[role="dialog"]')` seperti langkah sebelumnya, tanpa mengubah harapan.

**F2 (9 Nov 2026), semua exit 0:**

```text
vendor/bin/pint --test
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}
php artisan test
{"tool":"pest","result":"passed","tests":1957,"passed":1957,"assertions":11358,"duration_ms":1034034}
npm run check
pass: All 104 files are correctly formatted
pass: Found no warnings or lint errors in 97 files
npm run types:check
> tsc --noEmit
npm run test
Test Files 18 passed (18)
Tests 140 passed (140)
```

Log `storage/logs/mt-t3-4-02-f2-pest.log` (diabaikan git). Service WhatsApp tidak disentuh. Tanpa paket baru, skip, perubahan backend atau perintah DB manual.

### MT-T3.5-01 — Data jadwal publik (BOOK-01/12, Q46, NFR-04, DL-43, D-105)

**Keputusan dan rencana:** ask `msg_21bd5d674cfd` dijawab `msg_2a547cfde64f`, seluruh butir 1–6 disetujui sebagai D-105. Branch **`feat/t3-5-jadwal-publik`** dibuat dari staging **`aa7b790`** sebelum menulis test. Urutan: Feature test kontrak publik terlebih dahulu → merah → FormRequest/controller/empat Resource/route → hijau → F2 penuh → self-review → dokumentasi → commit user dan merge `--no-ff` staging. Tanpa UI, paket, DB manual, subagent atau dokumen rencana terpisah.

**Test terlebih dahulu:** `tests/Feature/Schedules/PublicScheduleTest.php`, **37 kasus** dari BOOK-01/12, Q46 dan D-105: akses tamu dan route bernama, whitelist lengkap, default ID terkecil/hari ini tanpa loncat tanggal; kesembilan status pemakai kuota D-97; penuh/kelebihan kapasitas; Open/Closed/Cancelled/berjalan/selesai dan batas sama dengan starts_at/ends_at; pilihan cabang/dokter/tanggal dan ringkasan strip/sisa tiap dokter; cabang/dokter/pasangan aktif tanpa filter status akun tambahan; kosong; validasi bentuk filter dan 404 pasangan di luar pilihan; galat form; horizon 12 bulan inklusif per zona cabang termasuk tengah malam Jayapura, tahun kabisat, akhir bulan dan perubahan config; privasi meski ada pendaftaran/pointer; lazy-loading guard dan query log sebelum/sesudah penambahan 20 sesi.

**Bukti merah → hijau terarah (9 Nov 2026):**

```text
php artisan test tests/Feature/Schedules/PublicScheduleTest.php
{"tool":"pest","result":"failed","tests":37,"passed":2,"assertions":37,"failed":35,"duration_ms":13478}
Expected response status code [200] but received 404.
php artisan test tests/Feature/Schedules/PublicScheduleTest.php
{"tool":"pest","result":"passed","tests":37,"passed":37,"assertions":680,"duration_ms":13683}
```

Perintah test disimpan ke `storage/logs/mt-t3-5-01-red.log` dan `mt-t3-5-01-green.log` (diabaikan git). Dua kasus 404 ID tidak ada sudah cocok sebelum route dibuat; **35 kasus lain merah karena `/jadwal` belum ada**, bukan karena setup. Percobaan sandbox pertama ditolak akses MySQL/port Pest dan tidak dihitung sebagai bukti merah; diulang dengan izin akses lokal sebelum menulis implementasi. Tidak mengubah harapan test untuk mencocokkan kode. Koreksi PHPStan hanya percabangan null zona waktu yang eksplisit dan pemakaian `PublicScheduleSessionResource::toArray()` bertipe terdokumentasi untuk koleksi internal; tanpa suppression/baseline atau perubahan model/schema.

**Hasil verifikasi kontrak:** `Model::preventLazyLoading()` aktif dan log membuktikan satu SELECT sesi berisi subquery SQL `COUNT(*)` appointments alias `filled_capacity`, tanpa SELECT pasien/baris appointments terpisah, jumlah query tetap saat sesi bertambah. Nama dokter/cabang dari pilihan yang sudah dimuat; Resource tidak memuat relasi pasien/appointments. Sesi dipotong horizon di query UTC, ringkasan tanggal dari hasil count SQL; metadata lokal, ISO UTC, formula sisa, state dan `can_book` sesuai 03 §2.2. Batas performa p95 NFR-04 tetap diukur k6 pada M9; microtask ini membuktikan struktur query. Tidak ada penanda `[VERIFIKASI]` backend microtask ini yang tertunda; halaman/browser/responsivitas milik MT-T3.5-02/03, polling T5.4/T5.5. Test kontrak sementara memakai `withoutVite()` + `component('public/schedule', false)`; **MT-T3.5-03 wajib menghapus keduanya** setelah aset/halaman tersedia.

**F2 MT-T3.5-01 (9 Nov 2026), seluruhnya exit 0:**

```text
vendor/bin/pint --test
{"tool":"pint","result":"passed"}
vendor/bin/phpstan analyse --memory-limit=1G
{"tool":"phpstan","result":"passed","errors":0}
php artisan test
{"tool":"pest","result":"passed","tests":1994,"passed":1994,"assertions":12038,"duration_ms":836751}
npm run check
pass: All 104 files are correctly formatted
pass: Found no warnings or lint errors in 97 files
npm run types:check
> tsc --noEmit
npm run test
Test Files 18 passed (18)
Tests 140 passed (140)
```

Log lokal diabaikan git: `storage/logs/mt-t3-5-01-f2-{pint,pest,check,types,vitest}.log` dan `mt-t3-5-01-phpstan.log`. PHPStan awal ditolak membuka port proses dalam sandbox, lalu dijalankan dengan izin akses lokal; dua masalah tipe diperbaiki sebelum F2 akhir. Service WhatsApp tidak disentuh sehingga dua pemeriksaannya tidak berlaku. Run Pest penuh pertama sesudah implementasi lulus, tanpa pengulangan suite/skip atau perubahan harapan.

**Review F3 sendiri:** 11 file dalam batas izin (controller, request query, empat Resource publik, route, test terkait, 03/08/decision log); tanpa subagent/helper worker. Kontrak whitelist publik terpisah dari staf, formula/status kuota satu sumber D-97, agregasi SQL tanpa relasi pasien, batas horizon UTC/lokal, filter aktif/404, default/kosong, query tetap dan seluruh state diperiksa. `git diff --check` dan `git diff --cached --check` bersih; tidak ada paket, schema/model, suppression/baseline, perubahan `.env`, referensi terlarang, push, perubahan riwayat atau perintah DB manual. Kontrak route/props dan pembagian UI/polling dicatat di 03 §2.2/§7, bukti di 08 §4, keputusan D-105 di decision log. Usulan/penyimpangan di luar izin: **tidak ada**; pekerjaan berikut hanya MT-T3.5-02/03 dan tiket polling yang sudah direncanakan.

### MT-T3.5-02 — Komponen `date-strip` dan `doctor-chip` (BOOK-01, Q46, D-37, D-106)

Harapan dari design/05 §3.1/§3.2/§9, design/07 §3/§5 dan jawaban D-106, bukan dari perilaku kode. Ditulis lebih dulu: `components/booking/date-strip.test.tsx` (24 test: tujuh kartu mulai hari ini, keterangan sisa/Penuh/Tidak ada sesi, `aria-checked` + `bg-primary`, satu penanda `aria-label` "Hari ini", `aria-disabled` + `bg-muted`, klik, kartu Penuh bisa dipilih, kartu tanpa sesi tidak, roving tabindex, panah kiri/kanan termasuk melewati tanggal tanpa sesi dan melintasi tepi jendela, panah geser tujuh hari, batas awal/akhir horizon + teks bantuan `aria-describedby`, pemilih bulan), `components/booking/doctor-chip.test.tsx` (13 test: `radiogroup`/`radio`/`aria-checked` tanpa `aria-pressed`, teks "Cabang · x sisa" termasuk 0, inisial tanpa "drg.", satu dokter otomatis terpilih, roving tabindex, panah berputar) dan 3 test helper baru di `lib/format-date.test.tsx`. Koreksi teks microtask: `aria-pressed` → `aria-checked` (D-106 butir 1).

**Merah (sebelum kode produk):** `npm run test -- date-strip doctor-chip format-date` → `Test Files 3 failed (3)`; `Failed to resolve import "@/components/booking/date-strip"` dan `"@/components/booking/doctor-chip"` (file belum ada) serta `formatWeekdayShort/formatDayOfMonth/formatMonthYear is not a function` (3 test) — `storage/logs/mt-t3-5-02-red.log`.

**Hijau:** perintah yang sama → `Test Files 3 passed (3)`, `Tests 54 passed (54)`. Satu penyesuaian harapan **sebelum** hijau penuh bukan karena perilaku kode: tiga test awal mengasumsikan jendela awal dimulai di hari pertama horizon untuk tanggal terpilih ≤ tujuh hari pertama; kode awal memulai dari tanggal terpilih, lalu **kode** diubah mengikuti jawaban ask ("jendela awal memuat value", mulai dari hari ini), harapan test tidak diubah.

**Cek tampilan (390/768/1440, halaman uji sementara di `storage/logs/`, sudah dihapus):** Playwright Chromium, tanpa scroll horizontal halaman di ketiga lebar; di 390px strip bergulir di dalam wadahnya sendiri (254px terlihat dari 504px) dengan ±3,5 kartu terlihat karena panah ber-target sentuh 44px berada di kiri/kanan strip (design menyebut ±4,5; lihat laporan); fokus keyboard berupa cincin `--ring` jelas pada kartu terpilih; Tab dari strip berlanjut ke "Pekan berikutnya" (roving tabindex). Tidak ada `dark:`, hex atau ukuran piksel mentah selain `ring-[3px]` pola kit.

**F2 MT-T3.5-02 (9 Nov 2026), seluruhnya exit 0:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → `{"tool":"pest","result":"passed","tests":1994,"passed":1994,"assertions":12038,"duration_ms":1013179}` (`storage/logs/mt-t3-5-02-f2-pest.log`); `npm run check` → 108 file terformat, 101 file lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → 180/180. Browser test halaman belum ada (halaman `public/schedule` adalah MT-T3.5-03).

### MT-T3.5-03 — `session-card`, `remaining-capacity`, `session-picker` + halaman `public/schedule` (BOOK-01, DL-43, D-105, D-107)

Harapan dari design/03 §1, design/04 §5.2/§10/§11, design/05 §2/§3.3/§7, design/06 §2 baris `public/schedule` dan jawaban D-107, bukan dari perilaku kode. Ditulis lebih dulu: `components/booking/session-card.test.tsx` (semua state tabel design/05 §3.3: Tersedia, Terpilih, Tinggal 1, Penuh, Ditutup/Dibatalkan, Selesai, Sudah terdaftar, Sedang berjalan, prioritas badge, sisa negatif, mode baca-saja vs radio), `components/appointments/remaining-capacity.test.tsx`, `components/appointments/session-picker.test.tsx` (komposisi, urutan DOM ponsel/desktop, mode baca-saja/pilih, teks kosong), `layouts/public-layout.test.tsx`, Browser `tests/Browser/PublicScheduleFlowTest.php` (nama ikut pola `*FlowTest`: tamu, kerangka publik, h1, tombol "Masuk untuk mendaftar" → `/login`, cabang + strip + chip + kartu tanpa panel kanan, teks kosong, ganti cabang, alur keyboard + fokus terlihat, 390/768/1440 tanpa scroll horizontal + target sentuh); `withoutVite()` dan argumen `false` dilepas dari `Feature/Schedules/PublicScheduleTest.php` (assertion lain tetap).

**Merah (sebelum kode produk):** `npm run test -- session-card appointments public-layout` → `Test Files 4 failed (4)`, `Failed to resolve import "@/components/booking/session-card"` (file belum ada). `php artisan test tests/Feature/Schedules/PublicScheduleTest.php tests/Browser/PublicScheduleFlowTest.php` → 45 test: 10 lulus, 35 gagal (27 Feature `500` karena `Unable to locate file in Vite manifest: resources/js/pages/public/schedule.tsx`; 8 Browser tidak menemukan isi halaman).

**Hijau:** Vitest 24 file/210 test lulus; perintah PHP yang sama → 45/45 lulus. Penyesuaian sebelum hijau yang bukan mengubah harapan: pencarian elemen Vitest memakai atribut `data-test` (konvensi proyek) alih-alih `getByTestId`; test urutan strip/chip diubah dari kelas CSS `order` ke urutan DOM (D-107 rincian, agar urutan fokus sama dengan tampilan); selector top bar `@public-top-bar` (bukan `header`, yang juga cocok dengan header halaman) dan h1 diperiksa dengan `assertScript` seperti `SessionManagementFlowTest`. Perbaikan kode dari test: pemilih cabang dengan nama panjang melebarkan halaman di 390px → kolom grid `grid-cols-1`.

**Cek tampilan (390/768/1440, screenshot sementara sudah dihapus):** tanpa scroll horizontal; 390px tombol utama penuh lebar, chip dokter di atas strip, strip bergulir dalam wadahnya; 768/1440 tombol di kanan h1; kartu Ditutup/Dibatalkan berlatar `--muted` dengan badge; fokus keyboard terlihat (box-shadow ring) pada tombol, pemilih cabang dan kartu tanggal. Hanya token design/02, tanpa `dark:`.

**F2 MT-T3.5-03 (9 Nov 2026), seluruhnya exit 0:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → `{"result":"passed","tests":2002,"passed":2002,"assertions":12099,"duration_ms":1003778}` (`storage/logs/mt-t3-5-03-f2-pest.log`); `npm run check` → 117 file terformat, 110 file lint tanpa warning; `npm run types:check` → exit 0; `npm run test` → 210/210.

### Optimasi test suite (10 Nov 2026) [D-111]

- Perubahan: seed sekali per proses (`b7e7fb3`), pola K1 pada 9 + 12 file Browser (`378fd34`, `fb5f261`), duplikat Feature/Unit dan sisa kit (`8dec3e1`). Tidak ada harapan test yang diubah; nilai yang diperiksa tetap sama.
- Kasus: **2.051 → 1.901** (Browser −72 −28, Feature/Unit −50).
- Waktu: serial 815,7 dtk (evaluasi, `eval/junit.xml`) → 207,4 dtk (1.901 kasus; 1.901/1.901 hijau); paralel 62,3 dtk (1.897 kasus, hijau) + Concurrency serial 3,6 dtk (4 kasus, hijau) [D-110]. Vitest 213 kasus, 3,10 dtk.
- Laporan: `storage/logs/orca/opt/E-1.md`, `E-2.md`, `E-3a.md`, `E-3b.md`, `E-4.md`, `E-5.md` (tidak masuk git).

## 5. Test keamanan wajib (di luar TC) [07-security.md]

**Bukti TDD MT-T1.7-01 bagian A (8 Nov 2026, TC-08/TC-09, D-62):** `php artisan test tests/Feature/Auth/TemporaryPasswordGateTest.php --compact` sebelum implementasi menghasilkan 42 test: 5 lulus, 35 gagal, 2 error (konstanta/Action belum ada, route belum ada, dan dashboard belum terkunci). Test config baru dijalankan merah: 22 test, 20 lulus, 2 gagal karena key belum ada. Tiga test tambahan pembatasan akun tanpa flag juga dijalankan merah (3 gagal: GET belum redirect, POST masih menerima perubahan, Action belum menolak), kemudian diimplementasikan sesuai persetujuan orchestrator. Verifikasi akhir `php artisan test` lulus **715/715**, 2.247 assertion, mencakup 45 kasus `TemporaryPasswordGateTest` dan 22 kasus `ClinicConfigTest`; semua perintah F2 lain juga lulus (Vitest 50 test). Koreksi harapan prop `passwordRules` dari salah tulis `min:8` menjadi `minlength: 8;` disetujui berdasarkan dokumentasi API/source resmi Laravel, sesuai D-62. Hanya test kontrak halaman memakai `withoutVite()` + `component(..., false)` selama file halaman belum ada; **bagian B wajib menghapus keduanya**, membangun aset, dan menambah Browser test halaman (kontrak `03-system-design.md` §2.2). Tidak ada test yang di-skip dan config global Inertia tidak diubah.

| Kontrol | Test |
|---|---|
| `internal_note` tidak pernah di respons pasien | `Feature/Patient/VisitHistoryPrivacyTest.php` — assert JSON/props tidak mengandung key & nilai |
| Pasien tidak melihat identitas pasien lain di antrean | `Feature/Polling/MyAppointmentStatusTest.php` |
| Kode reset manual tidak ada di log/activitylog/DB plaintext; hanya tampil sekali di respons pembuatan [D-36] | `Feature/Auth/ManualPasswordResetTest.php` |
| OTP tidak ada di log/DB plaintext | `Feature/Otp/PasswordResetOtpTest.php` — cek `otp_challenges`, `activity_log`, `whatsapp_delivery_attempts` |
| Respons netral nomor tidak terdaftar | `Feature/Otp/PasswordResetOtpTest.php` |
| Signature HMAC & timestamp di service | Test unit Node (`node --test`) di `whatsapp-service/test/signature.test.ts` |
| File tidak dapat diakses dari URL publik | `Feature/MedicalFiles/DownloadMedicalFileTest.php` |
| Superadmin tidak bisa membaca catatan medis tanpa izin klinis | `Feature/Access/SuperadminMedicalAccessTest.php` (dibuat di tiket T6.6 [D-28]) |
| Assignment dicabut langsung kehilangan akses; delegasi Active scope sama ikut dicabut atomik [D-86] | `Feature/Assistants/RevokeAssignmentTest.php` — 25 kasus, PATCH toleransi nyata sukses → cabut → request berikutnya 404, helper/Gate objek sama tanpa refresh/reset cache, scope lain tetap boleh, audit/rollback; dataset DELETE `Feature/Access/IdorTest.php` (2 kasus baru), bukti merah/hijau/F2 di §4 |
| Tidak bisa menandai notifikasi milik user lain (404) | `Feature/Notifications/MarkNotificationReadTest.php` |
| Permintaan delegasi [D-32, D-36]: asisten hanya ke dokter dengan assignment aktif; `internal_note` tidak boleh diminta/didelegasikan; field boleh kosong hanya bila meminta izin tampilan (`can_manage_visibility`); hanya dokter yang diminta yang memutuskan, sekali saja; disetujui membuat delegasi persis isi permintaan; ditolak tidak membuat delegasi; notifikasi & audit `access` | `Feature/Assistants/MedicalEditDelegationRequestTest.php` |

## 5A. Test tampilan & aksesibilitas wajib (di luar TC) [design/07 §5]

| Kontrol | Test |
|---|---|
| Tidak ada scroll horizontal di 390, 768, 1440px pada halaman utama tiap role (login, Beranda pasien, booking, dashboard petugas, antrean) | `Browser/ResponsiveLayoutTest.php` — atur ukuran layar, assert lebar dokumen ≤ lebar layar. Hasil VERIFIKASI API ukuran layar Pest Browser (MT-T0.9-08, 7 Nov 2026; dokumentasi resmi https://pestphp.com/docs/browser-testing, docs Pest 5.x; dicocokkan dengan kode terpasang `vendor/pestphp/pest-plugin-browser`): `$page->resize(lebar, tinggi)` (bagian "Element Interactions" → `resize`, contoh `$page->resize(1280, 720)`; `Api/Concerns/InteractsWithViewPort.php`) mengatur ukuran layar ke lebar mana pun dan dipakai untuk 390/768/1440; `visit(...)->on()->mobile()` atau perangkat bernama seperti `->on()->iPhone14Pro()` (bagian "Using Other Devices"; `Api/On.php`) memilih viewport perangkat siap pakai; tanpa `on()`, `visit()` memakai viewport desktop. Dibuat di T0.9 (MT-T0.9-06: login, dashboard kosong); **diperluas di microtask tiap halaman** (Beranda pasien T4.9, booking T4.2, antrean T5.1, dashboard petugas T5.7) [D-36] |
| Alur booking bisa diselesaikan dengan keyboard saja; fokus terlihat | `Browser/PatientBookingFlowTest.php` (skenario keyboard) |
| Error validasi tampil di bawah field dan terhubung `aria-describedby` | `Browser/RegistrationFlowTest.php` |
| Polling tidak memindah fokus/scroll | `Browser/QueuePollingTest.php` — fokus pada elemen, tunggu ≥ 2 siklus polling, assert fokus tetap |
| Flash `toast` 4 jenis terkirim lewat `page.flash.toast` (`03-system-design.md` §3) | `Feature/Ui/FlashToastTest.php` |
| Lonceng membuka panel notifikasi **di tempat** (URL tidak berubah), tandai dibaca memperbarui badge, Esc menutup panel dan fokus kembali ke lonceng | `Browser/NotificationPanelTest.php` |
| Tidak ada kelas `dark:` dan hex mentah di komponen | Pemindaian `dark:` di `resources/js` juga otomatis: `Feature/Settings/AppearanceRemovedTest.php` (`it('D-17: tidak ada kelas dark: di resources/js')`, baris 53; file yang sama juga memeriksa `app.css` dan `html.dark`/`prefers-color-scheme`). Hex mentah tetap lewat `grep` di checklist review (`06-code-style.md` F3) |

## 6. Menjalankan test

```bash
docker compose up -d                                          # pastikan MySQL healthy
php artisan test --parallel --testsuite=Unit,Feature,Browser  # Unit + Feature + Browser, paralel (±1 menit) [D-110]
php artisan test --testsuite=Concurrency                      # Concurrency SERIAL, terpisah (berbagi DB testing)
php artisan test                                              # semua serial (±3,5 menit); untuk debug
php artisan test --testsuite=Unit
php artisan test tests/Feature/Appointments
./vendor/bin/pest tests/Browser                               # browser test serial (butuh Playwright); --headed/--debug hanya serial
npm run test                                                  # Vitest komponen React [D-37] (script "test": "vp test", diverifikasi MT-T0.4-03)
npm --prefix whatsapp-service test                            # test Node service
```

Mode paralel membuat database `toothfairy_poli_gigi_testing_test_{1..N}` (N = jumlah inti CPU) dari akun test; izin MySQL `toothfairy\_poli\_gigi\_testing\_test\_%` wajib ada (diberikan user, D-110). Database ini tertinggal dan dipakai ulang di run berikutnya; hapus dengan menambah `--drop-databases` (atau paksa buat ulang dengan `--recreate-databases`). Folder `tests/Concurrency` **tidak boleh** paralel: test-nya mengharuskan nama DB persis `toothfairy_poli_gigi_testing` dan subprosesnya memakai DB itu (`--parallel tests/Concurrency` gagal pada assertion nama DB). `--headed`, `--diff`, `--debug`, `--slow-mo` Browser tidak didukung paralel. Argumen `--todo/--retry/--notes/--issue/--pr/--flaky` membuat Pest kembali ke serial tanpa pemberitahuan. Mesin dengan RAM/inti kecil dapat memakai `--processes=N` (belum diuji di mesin lain). Bukti dan angka: `storage/logs/orca/opt/E-2.md` [D-110].

Nama testsuite `Concurrency` dan `Browser` ditambahkan ke `phpunit.xml` saat tahap M0.

## 7. Kriteria lulus per tiket

- Test baru ditulis lebih dulu dan sempat merah (§0); semua test baru & lama hijau; tidak ada test yang di-skip tanpa alasan tertulis.
- Semua perintah `06-code-style.md` §F2 bersih.
- Untuk fitur dengan TC terkait: TC tersebut sudah ada di suite dan lulus.

## 8. UAT [PRD §14.3]

UAT dilakukan bersama klinik (dokter PIC + asisten) memakai data fiktif. Bukti minimum: skenario, langkah, hasil aktual, tanggal, penguji, perangkat, versi build, bug tersisa, berita acara. Template disusun pada tahap I (`09-implementation-plan.md` M9). Jangan menulis "UAT lulus" sebelum bukti ada.
