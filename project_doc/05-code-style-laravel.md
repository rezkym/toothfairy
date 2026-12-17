# 05 — Gaya kode: Laravel (bagian 3)

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana kode PHP dan Laravel ditulis (route, controller, Action, FormRequest, Policy, model, daftar berpaginasi, enum, resource, konfigurasi, job, waktu). |
| Sumber kebenaran | `app/`, `routes/`, `bootstrap/app.php`, `config/`, `lang/id/`, `pint.json`, `phpstan.neon`, `composer.json` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [05-code-style.md](05-code-style.md), [05-code-style-react.md](05-code-style-react.md), [02-architecture.md](02-architecture.md) §Alur request, [03-data-model.md](03-data-model.md) §Transaksi & locking, [04-security-privacy.md](04-security-privacy.md) §Otorisasi berlapis, [06-testing-konvensi.md](06-testing-konvensi.md), `domains/<NN-nama>/backend.md` |

Berkas tambahan dari [05-code-style.md](05-code-style.md) (pecahan karena batas ukuran); prinsip, penamaan, larangan, alur kerja, dan keputusan & alasan ada di berkas utama. Contoh kode ditulis dengan `path:baris` dan diambil dari repo.

## 3. Laravel

### 3.1 Gaya dasar dan alat

- PHP `^8.3` (`composer.json:12`) dengan fitur modern: constructor property promotion, `readonly`, enum, `match`, named arguments bila memperjelas.
- File PHP proyek tidak memakai `declare(strict_types=1);`: tidak ada satu pun berkas di `app/` yang memuatnya (dicek dengan pencarian di `app/`, `bootstrap/`, `config/`, `database/`, `routes/`, `tests/`, `lang/`). Jangan ditambahkan, agar seragam dengan kit.
- Format otomatis dengan Pint (`vendor/bin/pint`, preset `laravel`); jangan memformat manual berbeda dari Pint.
- Larastan level 7 lulus tanpa baseline baru. Cakupan: `app/`, `bootstrap/app.php`, `config/`, `database/`, `routes/` (`phpstan.neon:6–11`); `tests/` tidak dianalisis. Batas memori 1G (`composer.json:76`).
- Tipe parameter dan return wajib pada semua method yang ditulis sendiri.
- Helper dan facade Laravel yang idiomatis (`now()`, `DB::transaction`, `Str::`, `collect()`), satu gaya per konsep.
- Logika bersama yang bukan milik satu model atau Action ada di `app/Support/` (mis. `ClinicClock`, `ListPagination`, `ListSearch`, `ListSort`, `AssistantCalendarData`, `FdiTooth`); sebelum menulis pembantu baru, cek folder itu. Peta folder dan daftar pembantu per domain: [02-architecture.md](02-architecture.md) §Struktur folder dan `domains/<NN-nama>/backend.md` §8 Path kode.

### 3.2 Konfigurasi default model, tanggal, dan password

Satu tempat: `AppServiceProvider::configureDefaults()` (`app/Providers/AppServiceProvider.php:92–103`):

| Pengaturan | Efek |
|---|---|
| `Date::use(CarbonImmutable::class)` (`:94`) | Semua tanggal tidak dapat diubah (tanpa mutasi tak sengaja) |
| `Model::preventLazyLoading(! app()->isProduction())` (`:96`) | N+1 terdeteksi sejak dini di selain produksi |
| `DB::prohibitDestructiveCommands(app()->isProduction())` (`:98`) | Perintah destruktif database dilarang di produksi |
| `Password::defaults(Password::min(8))` (`:103`) | Sandi minimal 8 karakter tanpa syarat tambahan di semua mode |

### 3.3 Route

Contoh (`routes/staff.php:70`):

```php
Route::post('appointments/{appointment}/approve', [AppointmentApprovalController::class, 'approve'])->name('appointments.approve');
```

- Route model binding, bukan `findOrFail($id)` manual di controller. Pengecualian notifikasi (parameter UUID string): [domains/09-notifications/backend.md](domains/09-notifications/backend.md) §1 Route.
- Satu route satu method controller; nama route wajib. Controller resource standar dipakai bila cocok; aksi non-CRUD memakai method berkata kerja (`approve`, `reject`, `checkIn`).
- Tanpa closure route untuk logika; closure hanya untuk pengelompokan (`Route::middleware([...])->group(function () {...})`, mis. `routes/settings.php:9`).
- Tiga gerbang akun tidak ditulis per route: `EnsurePasswordIsChanged`, `EnsureConsentIsCurrent`, dan `EnsureAssignmentOnboardingIsComplete` dipasang global di grup `web` (`bootstrap/app.php:27–31`) dan ditetapkan berurutan setelah autentikasi. Gerbang pertama wajib ganti sandi, kemudian persetujuan data dan onboarding asisten (`bootstrap/app.php:35–37`). Aturan tiap gerbang milik [domains/01-auth-account/backend.md](domains/01-auth-account/backend.md) §4 dan [domains/02-access-organization/backend.md](domains/02-access-organization/backend.md) §4 Policy & otorisasi.
- Daftar route per domain: `domains/<NN-nama>/backend.md` §1.
- Route polling memakai middleware `KeepFlashDataOnPolling` dan `throttle:polling` (`routes/polling.php:11`) agar permintaan polling tidak menghabiskan data flash; arsitektur polling: [02-architecture.md](02-architecture.md) §Polling.

### 3.4 Controller tipis

Controller menerima request tervalidasi, memanggil Action, dan mengembalikan response. Tanpa `if` aturan bisnis, tanpa transaksi atau kunci. Untuk halaman baca, controller boleh menyusun query (scope model, filter, subquery, eager loading) lalu mengembalikan Resource.

Contoh berikut menerima Request, menjalankan Action, mengirim flash toast dengan teks dari `lang/id`, lalu memanggil `back()`. Sumbernya `app/Http/Controllers/Staff/AppointmentApprovalController.php:80–88`.

```php
public function approve(ApproveAppointmentRequest $request, Appointment $appointment, ApproveAppointment $approveAppointment): RedirectResponse
{
    $approved = $approveAppointment->handle($appointment, $request->user());
    Inertia::flash('toast', ['type' => 'success', 'message' => trans('appointments.approved', [
        'name' => $approved->patient->name, 'number' => $approved->queue_number,
    ])]);

    return back();
}
```

Alur request standar: middleware global, FormRequest (validasi dan `authorize()`), Policy, Action (transaksi), Resource whitelist, lalu respons redirect atau `Inertia::render`; diagram dan tanggung jawab tiap lapisan: [02-architecture.md](02-architecture.md) §Alur request.

Contoh baca: `AppointmentApprovalController.php:31–57` (query disusun di controller, `Inertia::render` dengan Resource). Bentuk flash: `Inertia::flash('toast', ['type' => ..., 'message' => ...])`, dibaca di `page.flash.toast`; jenis dan perilaku toast: [design/04-components/05-overlays-feedback.md](design/04-components/05-overlays-feedback.md).

### 3.5 Action

Contoh `ApproveAppointment::handle()` membungkus penulisan dalam transaksi (`app/Actions/Appointments/ApproveAppointment.php:25–34`), mengunci sesi (`:39–45`), membaca ulang model (`:47–50`), lalu mencatat perubahan status (`:74`). Pengiriman notifikasi dijadwalkan setelah commit sebagaimana potongan kode pada `:84–90` (kutipan persis, termasuk komentar aslinya).

```php
$currentAppointment->load('patient.accountUser');
$accountUser = $currentAppointment->patient->accountUser;
if ($accountUser !== null) {
    $notification = new AppointmentApproved($currentAppointment);
    // D-103/120: pengiriman menunggu commit transaksi aplikasi terluar.
    DB::afterCommit(fn () => $accountUser->notify($notification));
}
```

Pola transaksi juga berlaku pada pindah jadwal. Lihat [domains/04-booking/backend.md](domains/04-booking/backend.md) §3 Action.

Aturan:

- Satu class, satu method publik `handle()`; nama class kata kerja + objek.
- Menerima model, nilai tervalidasi, dan aktor. Tidak memanggil `request()`, `auth()`, atau `session()`. Satu pengecualian adalah adaptor kontrak framework Fortify: `CreateNewUser::create()` (`app/Actions/Fortify/CreateNewUser.php:25`) menyediakan `create()` sesuai kontrak Fortify dan meneruskan `request()->ip()` (`:43`) ke Action bisnis.
- Semua tulis yang saling bergantung dalam satu `DB::transaction`; aturan kunci dan urutan kunci: [03-data-model.md](03-data-model.md) §Transaksi & locking.
- Setelah mengunci, baca ulang model dari database dan jangan memakai instance lama dari request (`ApproveAppointment.php:49–51`).
- Efek ke luar (notifikasi, dispatch job) dijadwalkan dengan `DB::afterCommit` (`:88–89`).
- Pencatatan `appointment_events` selalu lewat `RecordAppointmentEvent`, tidak menulis tabel itu langsung. Kelas ini adalah pembantu pencatat dengan dua method publik `statusChanged()` dan `reordered()` (`app/Actions/Appointments/RecordAppointmentEvent.php:13` dan `:31`), bukan pola Action umum dan tidak punya `handle()`; jangan disalin sebagai pola Action dan jangan menamai ulang method kontrak framework. Tabel kejadian: [domains/04-booking/data.md](domains/04-booking/data.md) dan [domains/04-booking/backend.md](domains/04-booking/backend.md) §3 Action.
- Tidak mengembalikan response HTTP.
- Tidak ada method `static` di Action.
- Contoh pemeriksaan ulang otorisasi setelah kunci dan pembacaan ulang model ada di `ApproveAppointment.php:45–52`.

Pola yang dipakai lebih dari satu tempat dipusatkan satu konstanta, relasi, atau method, bukan disalin. Contoh: status yang boleh dipindah petugas = `RescheduleAppointment::STAFF_MOVABLE_STATUSES` (`app/Actions/Appointments/RescheduleAppointment.php:21`, dipakai `:128`); pengganti yang menunggu persetujuan = `Appointment::pendingReplacement()` (`app/Models/Appointment.php:75`); syarat menyetujui sesi = `AppointmentSession::isOpenForApproval()` (`app/Models/AppointmentSession.php:158`, dipakai `ApproveAppointment.php:55`). Aturan bisnis pindah jadwal dan persetujuan: [domains/04-booking/backend.md](domains/04-booking/backend.md) §3 Action.

### 3.6 FormRequest

Contoh bentuk bool (`app/Http/Requests/Staff/ApproveAppointmentRequest.php:10–13`) dan bentuk Response (`app/Http/Requests/Admin/UpdateUserAccessRequest.php:15–18`):

```php
public function authorize(): bool
{
    return Gate::authorize('approve', $this->route('appointment'))->allowed();
}

public function authorize(): Response
{
    return Gate::inspect('updateAccess', $this->route('user'));
}
```

- Satu FormRequest per aksi tulis; `rules()` berupa array (bukan string `'required|integer'`) agar mudah ditambah objek `Rule`.
- Susun pesan dari terjemahan standar dan gunakan kunci terjemahan untuk pengecualian. Lihat [05-code-style.md](05-code-style.md) §2.4.
- `authorize()` memanggil Policy lewat Gate dan tidak menulis logika izin sendiri. Tipe return `bool` atau `Illuminate\Auth\Access\Response`; pakai `Gate::inspect` bila respons otorisasi (403 atau 404) harus dipertahankan. Tidak ada patokan jumlah request: aturan tipe berlaku untuk semua `authorize()`.
- Aturan bisnis yang butuh kunci database (kuota, duplikat) tidak di FormRequest, tetapi di Action.

**Pengecualian: operasi pada akun sendiri (ubah profil, ubah sandi).** FormRequest operasi ini boleh tidak mendefinisikan `authorize()`, dengan syarat:

1. route hanya berada di grup login (`routes/settings.php:9`, `:12–13`, `:26–28`);
2. controller selalu mengubah akun sesi (`$request->user()`) dan tidak membaca ID pengguna target dari request (`app/Http/Controllers/Settings/ProfileController.php:27`; `SecurityController.php:30–34`);
3. untuk sandi, request mewajibkan sandi lama (`app/Http/Requests/Settings/PasswordUpdateRequest.php:21`, aturan `current_password` di `app/Concerns/PasswordValidationRules.php:25–28`).

Contoh: `ProfileUpdateRequest.php:9–22` dan `PasswordUpdateRequest.php:9–25` (hanya `rules()`). Perubahan nomor HP lebih ketat: `PhoneUpdateRequest::authorize()` hanya memeriksa pengguna login (`PhoneUpdateRequest.php:12–15`) dan route memakai `RequirePassword` (`routes/settings.php:16`, `:19`). Request yang menerima pengguna target selain akun sesi wajib memakai Policy. Aturan keamanan induk: [04-security-privacy.md](04-security-privacy.md) §Otorisasi berlapis.

### 3.7 Policy

- Satu Policy per model; method mengikuti aksi (`view`, `create`, `approve`, `checkIn`, ...). Policy mengembalikan `bool` atau `Response`.
- Policy menggabungkan permission Spatie dengan scope (`canOperatePractice`, `ownsPatient`).
- Aturan umum **403 dan 404**: tanpa izin atau peran menghasilkan 403 (`Response::deny()`); di luar lingkup (data yang pemanggil tidak berhak tahu keberadaannya) menghasilkan 404 (`Response::denyAsNotFound()`). Pola ini dipakai di Policy yang ada (`app/Policies/`).

Contoh nyata (`app/Policies/AppointmentPolicy.php:44–52`): tanpa permission → 403; permission ada tetapi praktik di luar lingkup pemanggil → 404.

```php
public function createForStaff(User $user, AppointmentSession $session): Response
{
    if (! $user->can('appointments.manage')) {
        return Response::deny();
    }

    return ($user->hasRole('superadmin') || $session->doctor->is_active) && $user->canOperatePractice($session->doctor, $session->branch)
        ? Response::allow() : Response::denyAsNotFound();
}
```

- Superadmin tidak di-bypass global lewat `Gate::before`, karena akses medis Superadmin harus tetap ditolak. `Gate::before` yang didaftarkan aplikasi memblokir Admin tanpa cabang: mengembalikan `false` atau `null`, tidak pernah `true` (`app/Providers/AppServiceProvider.php:76–87`).
- Aturan keamanan (apa yang 403 dan apa yang 404) milik [04-security-privacy.md](04-security-privacy.md) §Otorisasi berlapis; pola test milik [06-testing-konvensi.md](06-testing-konvensi.md) §Status HTTP penolakan: 403 dan 404; matriks akses milik [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md).

### 3.8 Model Eloquent

Contoh: `app/Models/Appointment.php`.

- Kolom yang boleh diisi massal ditulis eksplisit lewat atribut `#[Fillable([...])]` di atas class (`Appointment.php:16`), bukan `$fillable` dan bukan `$guarded`; tidak ada `Model::unguard()` di `app/`.
- Cast semua enum, tanggal, boolean, json lewat `casts()` (`Appointment.php:23–32`).
- Tipe return relasi wajib, dengan PHPDoc generik (`/** @return BelongsTo<AppointmentSession, $this> */`, `Appointment.php:34–36`).
- Query yang dipakai ulang menjadi local scope (`scopeConsumingCapacity`, `Appointment.php:80–84`), bukan disalin.
- Eager loading wajib untuk relasi yang ditampilkan di daftar (`with([...])`, `AppointmentApprovalController.php:48–50`); `preventLazyLoading` menjaganya (§3.2).
- Accessor hanya untuk turunan murni yang murah; logika berat ke Action.

### 3.9 Daftar berpaginasi, pencarian, dan urut

Semua daftar petugas, admin, dan pasien yang berpaginasi dan bisa dicari memakai satu cara. Cermin di frontend: [design/04-components/04-data-table.md](design/04-components/04-data-table.md); halaman pemilik menautkan pola ini.

**Jumlah baris per halaman.** Hanya dari `App\Support\ListPagination` (`app/Support/ListPagination.php`):

| Konstanta / method | Nilai | Baris |
|---|---|---|
| `PER_PAGE_OPTIONS` | `[10, 20, 25, 30, 40, 50]` (cermin `PAGE_SIZE_OPTIONS` di `resources/js/components/data-table/data-table-per-page.tsx:41`; keduanya harus sama) | `:17` |
| `PER_PAGE` (bawaan) | 10 | `:20` |
| `MAX_PER_PAGE` | 50; juga batas satu halaman terbesar untuk aksi massal | `:23` |
| `rules($key)` | `nullable`, `integer` | `:28–31` |
| `perPage($validated, $key)` | nilai di `PER_PAGE_OPTIONS` dipakai; selain itu bawaan 10 tanpa galat; hanya nilai bukan bilangan bulat (`?per_page=abc`) ditolak validasi | `:34–39` |

- Satu daftar memakai `->paginate($request->perPage())->withQueryString()` (`AppointmentApprovalController.php:53`). Halaman dengan banyak daftar memberi kunci per daftar (`$request->perPage('<daftar>_per_page')`, dan `...ListPagination::rules('<daftar>_per_page')` di `rules()`).
- Action daftar menerima `int $perPage = ListPagination::PER_PAGE` (contoh `app/Actions/Admin/ListUsers.php:25`). Tidak ada konstanta `PER_PAGE` atau angka 10/20 lokal di controller, Action, atau Resource.
- Kunci per halaman dan peta kunci: `domains/<NN-nama>/backend.md` §2 FormRequest dan §5 Resource & props Inertia (daftar pasien dan riwayat: [domains/01-auth-account/backend.md](domains/01-auth-account/backend.md) dan [domains/06-clinical-records/backend.md](domains/06-clinical-records/backend.md); data periodontal dan odontogram: [domains/07-odontogram/backend.md](domains/07-odontogram/backend.md)).

**Pencarian `LIKE`.** Hanya lewat `App\Support\ListSearch` (`app/Support/ListSearch.php`): `pattern($term)` (`:11–14`, karakter `\`, `%`, `_` dicari apa adanya) dan `apply($query, $term, $relationColumns, $ownColumns)` (`:25`; relasi bertitik boleh). Dilarang menulis `addcslashes(...)` atau `'%'.$x.'%'` sendiri. Data uji test pencarian: [06-testing-konvensi.md](06-testing-konvensi.md#nilai-tetap-pada-test-pencarian). Contoh pakai: `AppointmentApprovalController.php:44`. Kata cari hanya dicocokkan ke kolom yang tampil dan tidak mencari data klinis atau yang disamarkan: [04-security-privacy.md](04-security-privacy.md) §Privasi.

**Kata cari `q`.** Divalidasi oleh keluarga request, bukan rule `q` inline: `SearchListRequest` (`q` boleh kosong, maksimal 100; `MIN_LENGTH`, `MAX_LENGTH`, `REQUIRED` dapat ditimpa subkelas, `app/Http/Requests/SearchListRequest.php:16–21`), `PatientSearchListRequest` (2–150, untuk pasien, riwayat, dan kontrol), `Admin\PagedSearchListRequest`. Subkelas yang menimpa `rules()` memanggil `parent::rules()`. Batas yang sama di frontend hanya dari `resources/js/components/list-search.ts` (`LIST_SEARCH_MAX_LENGTH`, `PATIENT_LIST_SEARCH_MAX_LENGTH`, `PATIENT_LIST_SEARCH_MIN_LENGTH`, `LIST_SEARCH_DEBOUNCE_MS`, `list-search.ts:2–11`).

**Bentuk props.** Daftar = paginator Resource `{data, links, meta}` (`Resource::collection($paginator)`) dengan `filters: {q}` (`AppointmentApprovalController.php:52–56`). Halaman dengan lebih dari satu daftar memakai nama halaman paginator dan kunci jumlah baris berbeda per daftar.

**Urutan.** Ditulis di SQL, deterministik (penutup `id`); tidak mengurutkan di PHP atau klien.

**Urut kolom oleh pengguna.** Terapkan scope dan filter terlebih dahulu, lalu urutkan sebelum paginasi (`app/Http/Controllers/Staff/AppointmentApprovalController.php:34–54`). Untuk urutan pilihan pengguna, pakai `App\Support\ListSort` (`app/Support/ListSort.php`): whitelist `id kolom frontend => nama kolom atau closure`, `defaultOrder` (selalu kunci terakhir), `rules()` ke FormRequest (kolom di luar whitelist = galat validasi: 302 dengan `errors.sort` untuk Inertia, 422 untuk JSON), dan `apply()` di controller. Kolom relasi memakai subquery di `orderBy`, bukan join atau `with`. Dilarang `orderBy($request->input('sort'))`. Kolom data klinis atau di luar hak baca petugas tidak boleh masuk whitelist (urutan tidak boleh membocorkan data klinis: [04-security-privacy.md](04-security-privacy.md) §Privasi).

Contoh (`app/Http/Requests/Staff/AppointmentApprovalIndexRequest.php:39–56`; dipakai di `AppointmentApprovalController.php:47`):

```php
public function listSort(): ListSort
{
    return new ListSort(
        columns: [
            'patient' => function (Builder $query, string $direction): void {
                $query->orderBy(
                    Patient::query()->select('name')->whereColumn('patients.id', 'appointments.patient_id'),
                    $direction,
                );
            },
            'session' => 'session_starts_at',
            'submitted' => 'created_at',
        ],
        defaultOrder: function (Builder $query): void {
            $query->orderBy('session_starts_at')->orderBy('created_at')->orderBy('id');
        },
    );
}
```

Closure `ListSort` ditulis dengan tipe return `: void` (kontrak meminta `void`; arrow function yang mengembalikan `Builder` melanggar kontrak itu, dan test tidak membuktikannya karena PHPStan tidak memindai `tests/`).

**Tanpa N+1.** Eager loading atau subquery; buktinya test bahwa jumlah query halaman kecil sama dengan halaman penuh ([06-testing-konvensi.md](06-testing-konvensi.md) §Bukti tanpa N+1).

### 3.10 Enum

Contoh: `app/Enums/AppointmentStatus.php` (nilai enum dan label tampilan: [domains/04-booking/spec.md](domains/04-booking/spec.md) §6).

- Enum backend memegang label UI (`label()`, `:19`), aturan kuota (`consumesCapacity()`; `capacityConsumingValues()`), definisi pendaftaran aktif satu sesi (`occupiesSameSession()`; `sameSessionActiveValues()`), status disetujui (`approvedValues()`) dan transisi (`allowedTransitions()`, `:131`; `ensureCanTransitionTo()`, `:147–161` melempar `ValidationException` bila transisi tidak diizinkan).
- Frontend menerima `status` dan `status_label` dari Resource (`app/Http/Resources/AppointmentApprovalResource.php:18`). Ambil label dari Resource.

**Tidak Hadir dan kuota (diterapkan PK-35, D-639, D-640).** Pasien Tidak Hadir melepas kuota: `consumesCapacity()` mengecualikan Ditolak, Dibatalkan, dan Tidak Hadir. Aturan satu pasien satu sesi (BOOK-03) memakai predikat terpisah `occupiesSameSession()` (semua status kecuali Ditolak dan Dibatalkan), dan kartu dashboard serta laporan memakai `approvedValues()`; tiga predikat itu tidak boleh disamakan dan masing-masing punya docblock yang menyebut pemakainya. Petugas tetap boleh memulihkan pasien Tidak Hadir ke antrean melebihi kuota setelah peringatan dan konfirmasi (`confirm_full_session`). Aturan booking dan antrean milik [domains/04-booking/spec.md](domains/04-booking/spec.md) dan [domains/05-queue/spec.md](domains/05-queue/spec.md).

### 3.11 API Resource

- Setiap data ke frontend (props Inertia dan JSON polling) melalui `JsonResource`; Resource berbeda per audiens bila isinya berbeda, dan selalu whitelist.
- Contoh (`app/Http/Resources/PatientVisitResource.php:14–41`): kunjungan untuk pasien, tanpa `internal_note`, hanya kolom dan odontogram yang terlihat.
- Tanggal dikirim ISO-8601 UTC; frontend memformat ke zona cabang yang ikut dikirim (`branch_timezone`, `PatientVisitResource.php:37–38`).
- Struktur whitelist output dan privasi: [04-security-privacy.md](04-security-privacy.md) §Privasi. Untuk PDF ringkasan kunjungan, controller membentuk data dari `StaffVisitSummaryResource` dan mengirim header privat (`app/Http/Controllers/Staff/VisitSummaryPdfController.php:19–26`). Route memakai Policy baca (`routes/staff.php:40`) dan Action mencatat audit dalam transaksi (`app/Actions/MedicalRecords/PrintVisitSummary.php:27–33`). Kontrak PDF ada di [domains/06-clinical-records/backend.md](domains/06-clinical-records/backend.md) §3 Action dan §5 Resource & props Inertia.

### 3.12 Database dan migration

Aturan tabel, kolom, kunci, dan penghapusan: [03-data-model.md](03-data-model.md) §Aturan DB umum dan `domains/<NN-nama>/data.md`. Aturan kode:

- Ikuti skema di dokumen persis.
- Migration yang sudah dijalankan di lingkungan bersama tidak diedit; buat migration baru. `down()` ditulis bila bisa dibalik dengan aman.
- Query agregat di SQL (`withCount`, `groupBy`, `selectRaw` dengan binding), bukan menarik semua baris lalu menghitung di PHP.
- Tanpa raw SQL dengan interpolasi string; selalu binding.

### 3.13 Konfigurasi

- `env()` hanya di berkas `config/*.php`; di `app/`, `routes/`, `database/`, dan `bootstrap/` tidak ada pemakaian `env()` (dicek dengan pencarian). Kode aplikasi memakai `config('clinic.booking_horizon_months')`.
- Aturan bisnis tetap ada di `config/clinic.php` (mis. `self_cancellation_cutoff_minutes`, `otp_valid_minutes`, `login_attempts_per_minute`, `config/clinic.php:20–34`); nilai yang diubah lewat UI ada di `system_settings` (masa simpan catatan aktivitas, Kontak bantuan) dan `branch_session_quotas` (kuota per cabang): [domains/11-admin-settings/spec.md](domains/11-admin-settings/spec.md). Batas percobaan login dipusatkan di config (`config/clinic.php:32`; kunci `AUTH-13`).
- Daftar variabel `.env` (nama saja): [07-environments.md](07-environments.md) §.env.

### 3.14 Job, command, notifikasi

- Job menerima ID atau model yang diserialisasi, idempoten, dengan `tries` dan `backoff` eksplisit. Contoh: `app/Jobs/SendPasswordResetOtp.php:31`, `:34`, `:45–54`.
- Command tipis memanggil Action dan mencetak ringkasan hasil (`app/Console/Commands/GenerateSessionsCommand.php:14–21`).
- Notifikasi memakai channel `database`; `toArray()` hanya berisi data non-klinis dan nama pasien (`app/Notifications/AppointmentApproved.php:31–39`). Notifikasi dan lonceng: [domains/09-notifications/spec.md](domains/09-notifications/spec.md). Antrean dan jadwal: [02-architecture.md](02-architecture.md) §Queue dan §Scheduler.

### 3.15 Waktu

- Simpan dan bandingkan dalam UTC dengan `CarbonImmutable` (§3.2). Konfigurasi zona aplikasi langsung menetapkan UTC (`config/app.php:68`). Jam sesi memakai zona cabang. Generator memakai UTC dan pembersihan memakai zona klinik (`routes/console.php:14,18`). Cadangan zona kalender dan kontrak waktu lintas domain dirujuk dari [02-architecture.md](02-architecture.md) §Scheduler dan [domains/03-schedule-sessions/backend.md](domains/03-schedule-sessions/backend.md) §8 Path kode.
- Pakai `app/Support/ClinicClock.php` untuk konversi zona dan pemeriksaan apakah sesi berjalan atau selesai. Method yang tersedia ialah `toBranchTimezone()` (`:9`), `toUtc()` (`:14`), `isSessionRunning()` (`:19`), `isSessionFinished()` (`:27`), serta `sessionDate()` (`:45`) dan `sessionTimeRange()` (`:51`) untuk tanggal dan jam sesi di zona cabang pada teks petugas.
- Di test, waktu dibekukan dengan `$this->travelTo(...)`, bukan `sleep` ([06-testing.md](06-testing.md) §Strategi).

### 3.16 Pelanggaran aturan bisnis menjadi 422

Pelanggaran aturan bisnis dipetakan ke `ValidationException` (status 422 untuk JSON, 302 dengan `errors` untuk Inertia), sehingga galat tampil di dekat isian tanpa penanganan khusus (`ApproveAppointment.php:55–57`, `app/Enums/AppointmentStatus.php:153–160`). Kode galat dan pesan per domain: `domains/<NN-nama>/backend.md` §7.

