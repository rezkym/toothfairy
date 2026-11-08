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
- `tests/Pest.php`: `pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Browser');` folder `Concurrency` memakai `DatabaseTruncation`.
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
2. `Process::pool` menjalankan N proses `php tests/Support/attempt-booking.php <sessionId> <patientId>`; skrip ini mem-bootstrap Laravel (env testing) dan memanggil Action yang sama dengan controller.
3. Test menghitung hasil di database: jumlah appointment aktif ≤ kapasitas, tanpa duplikat, nomor unik.
Skrip pendukung hanya ada di `tests/Support/` (tidak ikut kode produksi).

### 2.3 Factory & data

- Setiap model punya factory dengan state bermakna: `AppointmentFactory::pendingApproval()`, `->registered()`, `->late()`; `AppointmentSessionFactory::running()`, `->finished()`, `->withCapacity(1)`; `UserFactory::temporaryAccount()`, `->patientWithSelfProfile()` (dibuat di T1.5), `->doctor()`, `->assistantOf($doctor, $branch)`.
- Data **fiktif** saja (Faker locale `id_ID`).
- Tidak ada ID hardcode; tidak bergantung seeder kecuali `RoleAndPermissionSeeder` dan `ToothConditionSeeder` yang dijalankan di `beforeEach` global.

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

## 4. Pemetaan TC PRD → test

**SCHED-02, ACCESS-08/09, MT-T2.2-02 bagian A [D-78] (8 Nov 2026):** `tests/Feature/Admin/DoctorManagementTest.php` menguji GET/POST admin dokter, list kosong, whitelist Resource/urutan semua dokter, chip dan pilihan cabang aktif, toleransi null, agregasi SQL jumlah asisten unik `Active` lintas cabang (bukan `PendingConfiguration`/`Revoked`), penambahan beberapa dokter lewat endpoint yang sama, akun + role + profil + beberapa cabang, validasi batas/tipe/duplikat nomor HP normalisasi D-49 termasuk akun nonaktif, penolakan cabang nonaktif/hilang/duplikat, field sisipan diabaikan, toast bernama dokter, tamu/role tanpa izin/admin dengan izin eksplisit/Superadmin tanpa bypass, serta gerbang password dan consent. Audit `auth/create_temporary_account` dan `access/assign_role` diperiksa persis key/nilainya beserta aktor/subject/scope/before/after tanpa nama/HP/kredensial; kegagalan salah satu audit harus membatalkan akun/role/profil/cabang dan seluruh audit. Login pertama akun baru membuktikan hash konstanta dan gerbang ganti password, tanpa pasien/consent otomatis. Tidak ada route berparameter baru, sehingga dataset TC-36 tidak berubah.

**Bukti TDD:** `php artisan test tests/Feature/Admin/DoctorManagementTest.php` sebelum implementasi → **exit 2, `result=failed, tests=42, passed=0, failed=40, errors=2, assertions=46`**; contoh `Expected response status code [200] but received 404`, `Target class [App\Actions\Admin\CreateDoctor] does not exist` dan `No query results for model [App\Models\Doctor]`. Sesudah implementasi → **exit 0, `result=passed, tests=42, passed=42, assertions=359`**. Log lokal `storage/logs/mt-t2-2-02-a-{red,green}.log` diabaikan git. Percobaan awal terhalang socket MySQL/Pest dalam sandbox dan diulang dengan eskalasi; kegagalan sandbox tidak dihitung sebagai bukti merah fitur. Perbaikan test baru: tiga perbandingan objek audit memakai equality tanpa syarat urutan key JSON, karena MySQL mengurutkan ulang key; semua key, nilai, identitas aktor/subject dan hitungan tetap diperiksa, tanpa perubahan kode produksi untuk menyesuaikan urutan JSON.

**Batas bagian A:** halaman `admin/doctors`, sidebar, Browser test dan pemeriksaan UI 390/768/1440 tetap bagian B. Kontrak backend untuk bagian B ada di `03-system-design.md` §2.2; `withoutVite()` dan argumen `false` pada test kontrak GET wajib dihapus setelah halaman/aset dibuat. Tidak mengubah schema/enum/paket, tidak menjalankan perintah DB manual, dan tidak menyentuh `resources/js` atau `tests/Browser`.

**F2 MT-T2.2-02 bagian A:** `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`; `vendor/bin/phpstan analyse --memory-limit=1G` → `{"tool":"phpstan","result":"passed","errors":0}`; `php artisan test` → **exit 0, `result=passed, tests=1169, passed=1169, assertions=5080, duration_ms=446574`** (termasuk Browser lama dan Concurrency); `npm run check` → 72 file format dan 65 file lint bersih tanpa warning; `npm run types:check` → exit 0; `npm run test` → **67/67 pada 11 file**, exit 0. Log lokal Pest `storage/logs/mt-t2-2-02-a-f2-pest.log`, PHPStan `storage/logs/mt-t2-2-02-a-phpstan-initial.log` (diabaikan git). PHPStan pertama terhalang port lokal EPERM, lalu perintah persis yang sama dijalankan dengan eskalasi dan lulus tanpa suppression/perubahan konfigurasi. Pemeriksaan service WhatsApp tidak berlaku karena tidak disentuh. `php artisan route:list --path=admin/doctors --json` membuktikan tepat GET/HEAD + POST bernama `admin.doctors.index/store`, middleware `web` + `auth`; tanpa route ubah/hapus. `git diff --check` bersih; `[VERIFIKASI]` hash/gerbang/audit diperbarui di security §2.1, D-78 di decision log, kontrak bagian B di system design §2.2; tidak ada verifikasi backend baru yang tertunda atau usulan/penyimpangan tambahan.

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
| TC-12 | Invite dokter → asisten menerima | F | `Feature/Assistants/AssistantInviteTest.php` (termasuk: masa berlaku pilihan dokter 1–30 hari, bawaan 7, di luar rentang ditolak; kode sekali pakai — pemakaian kedua ditolak [D-23]) |
| TC-13 | Onboarding tanpa toleransi/jadwal ditolak | F | `Feature/Assistants/AssignmentOnboardingTest.php` |
| TC-14 | Asisten A 15 mnt, asisten B ubah ke 30 | F | `Feature/Schedules/DoctorLateToleranceTest.php` |
| TC-15 | Jadwal rutin + pengecualian + sesi otomatis + edit manual | U + F | `Feature/Schedules/GenerateSessionsTest.php`, `UpdateSessionTest.php` |
| TC-16 | Ubah kapasitas 5 → lain | F | `Feature/Schedules/UpdateSessionTest.php` |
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
| TC-41 | Petugas setujui & tolak | F | `Feature/Appointments/ApproveAppointmentTest.php`, `RejectAppointmentTest.php` |
| TC-42 | Pending saat sesi mulai → masih bisa setujui; selesai → otomatis batal | F | `Feature/Appointments/CancelUndecidedAppointmentsTest.php`, `ApproveAppointmentTest.php` |
| TC-43 | Disetujui saat sesi berjalan → batas terlambat dari waktu persetujuan | U + F | `Unit/Support/LateDeadlineTest.php`, `Feature/Queue/MarkLateAppointmentsTest.php` |
| TC-44 | Tandai Tidak Hadir sebelum batas toleransi | F | `Feature/Queue/MarkNoShowTest.php` |
| TC-45 | Walk-in kuota penuh → sesi alternatif | F | `Feature/Appointments/CreateStaffAppointmentTest.php` |
| TC-46 | Booking 12 bulan ke depan & lebih | F | `Feature/Appointments/CreateOnlineAppointmentTest.php` |
| TC-47 | Registrasi tanpa centang persetujuan | F | `Feature/Auth/RegistrationTest.php` |
| TC-48 | Odontogram per gigi/permukaan, kondisi terakhir, tersembunyi default | U + F | `Unit/Support/FdiToothTest.php`, `Feature/Odontogram/SaveOdontogramTest.php`, `LatestOdontogramTest.php` |
| TC-49 | No. RM paralel tanpa ganda, format benar | C + U | `Concurrency/ParallelMedicalRecordNumberTest.php` |
| TC-50 | Dokter tanpa asisten menjalankan semua alur | F | `Feature/Access/DoctorWithoutAssistantTest.php` — bagian jadwal di T3.1, persetujuan di T4.3, antrean di T5.1 [D-36] |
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
| Assignment dicabut langsung kehilangan akses | `Feature/Assistants/RevokeAssignmentTest.php` |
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
| Tidak ada kelas `dark:` dan hex mentah di komponen | Pemeriksaan `grep` di checklist review (`06-code-style.md` F3), bukan test otomatis |

## 6. Menjalankan test

```bash
docker compose up -d                       # pastikan MySQL healthy
php artisan test                           # semua test Pest (Unit + Feature + Concurrency)
php artisan test --testsuite=Unit
php artisan test tests/Feature/Appointments
php artisan test --parallel                # TIDAK untuk folder Concurrency (berbagi DB)
./vendor/bin/pest tests/Browser            # browser test (butuh Playwright)
npm run test                               # Vitest komponen React [D-37] (script "test": "vp test", diverifikasi MT-T0.4-03)
npm --prefix whatsapp-service test         # test Node service
```

Nama testsuite `Concurrency` dan `Browser` ditambahkan ke `phpunit.xml` saat tahap M0.

## 7. Kriteria lulus per tiket

- Test baru ditulis lebih dulu dan sempat merah (§0); semua test baru & lama hijau; tidak ada test yang di-skip tanpa alasan tertulis.
- Semua perintah `06-code-style.md` §F2 bersih.
- Untuk fitur dengan TC terkait: TC tersebut sudah ada di suite dan lulus.

## 8. UAT [PRD §14.3]

UAT dilakukan bersama klinik (dokter PIC + asisten) memakai data fiktif. Bukti minimum: skenario, langkah, hasil aktual, tanggal, penguji, perangkat, versi build, bug tersisa, berita acara. Template disusun pada tahap I (`09-implementation-plan.md` M9). Jangan menulis "UAT lulus" sebelum bukti ada.
