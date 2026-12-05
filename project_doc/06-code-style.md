# 06 — Code Style & Clean Code Guide

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; 24 Nov 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276]; 30 Nov 2026 — §C2: pengecualian `--slot-*` kalender asisten [D-310 butir 10]; 3 Des 2026 — integrasi pre-staging: §F5 branch tetap `pre-staging` [D-380], §C3 pengecualian `setInterval` kalender dan §E asersi kelas Tailwind [D-385 (2), D-389], §B7a rujukan `PAGE_SIZE_OPTIONS` [D-389] |
| Berlaku untuk | Semua kode PHP (Laravel), TypeScript/React, Node.js (`whatsapp-service`), migration, test |
| Tooling wajib | Pint (preset `laravel`), Larastan level 7, `vp check` (lint + format, `denyWarnings`), `tsc --noEmit` [KIT] |
| Sumber | Konvensi resmi Laravel & React, konfigurasi starter kit (`pint.json`, `phpstan.neon`, `vite.config.ts`, `tsconfig.json`), permintaan user: KISS, DRY, YAGNI, readable, maintainable, tanpa dead code / silent bug |

> Dokumen ini wajib dibaca sebelum menulis kode. Bila aturan di sini bertentangan dengan kebiasaan pribadi, **aturan di sini yang dipakai**. Bila bertentangan dengan best practice resmi Laravel/React, laporkan dan catat di decision log — jangan menyimpang diam-diam.

---

## Bagian A — Prinsip umum (semua bahasa)

### A1. Lima prinsip utama

| Prinsip | Artinya dalam proyek ini | Contoh pelanggaran |
|---|---|---|
| **KISS** | Pilih solusi paling sederhana yang benar. Pakai fitur bawaan Laravel/React/kit sebelum menulis sendiri | Membuat event bus sendiri padahal cukup memanggil Action |
| **DRY** | Satu aturan bisnis ditulis di **satu** tempat (enum, Action, `ClinicClock`, config). Duplikasi kecil di view boleh bila menyatukannya justru membuat kode sulit dibaca | Status "memakai kuota" ditulis ulang di 3 query berbeda |
| **YAGNI** | Hanya bangun yang diminta PRD/dokumen ini. Tidak ada "nanti mungkin butuh" | Interface + factory untuk class yang hanya punya satu implementasi |
| **Readable** | Kode dibaca seperti kalimat; nama menjelaskan maksud | `$d = $s->c - $a;` |
| **Maintainable** | Perubahan satu aturan cukup mengubah satu file; ada test yang menjaga | Logika kuota di controller, React, dan command sekaligus |

### A2. Dilarang keras

1. **Dead code**: kode yang dikomentari, function/komponen/route/prop yang tidak dipakai, import tidak terpakai, `console.log`/`dd()`/`dump()`/`ray()` tersisa. Hapus — git menyimpan sejarahnya.
2. **Silent failure**: `catch` kosong, `catch` yang hanya `return null`/`return false` tanpa log & tanpa pemberitahuan, `@` error suppression, `?? ''` untuk menutupi data yang seharusnya ada. Error yang tidak bisa ditangani harus **dilempar ke atas** atau dicatat + ditampilkan ke pengguna dengan jujur.
3. **Magic number/string** untuk aturan bisnis: gunakan enum, konstanta, atau `config('clinic.*')`. (`5`, `60`, `12`, `'pending_approval'` tidak boleh muncul sebagai literal di logika.)
4. **Over-engineering**: Repository pattern, Service generik, interface untuk satu implementasi, abstraksi "BaseAction", design pattern tanpa kebutuhan nyata [DL-03].
5. **Spaghetti**: function > 1 tanggung jawab, nesting `if` > 2 level, controller berisi query & aturan bisnis, komponen React > ~200 baris yang mencampur fetch, logika, dan tampilan.
6. **Fitur yang tidak diminta** atau perubahan perilaku dari PRD tanpa entri decision log.
7. **Menonaktifkan pemeriksaan**: `@phpstan-ignore`, `// @ts-ignore`, `any`, `eslint-disable` — kecuali ada komentar alasan **dan** tidak ada alternatif wajar.
8. Mengedit file hasil generator (`resources/js/routes/**`, `resources/js/actions/**`, `resources/js/wayfinder/**`).

### A3. Penamaan [D-01]

Semua nama dalam **bahasa Inggris**, deskriptif, tanpa singkatan yang tidak umum. Nama boleh panjang asalkan jelas.

| Jenis | Konvensi | Benar | Salah |
|---|---|---|---|
| Variabel | Kata benda, camelCase (PHP & TS) | `$remainingCapacity`, `approvedAppointment` | `$rc`, `$data2`, `$tmp`, `$x`, `$apt` |
| Boolean | Awalan `is/has/can/should` | `$isSessionRunning`, `hasActiveDelegation` | `$flag`, `$status` (untuk boolean), `running` |
| Function/method | Kata kerja + objek | `approveAppointment()`, `calculateLateDeadline()` | `process()`, `handleData()`, `doIt()`, `apprv()` |
| Collection/array | Jamak | `$pendingAppointments` | `$pendingAppointmentList`, `$arr` |
| Class | Kata benda, PascalCase | `AppointmentPolicy`, `PhoneNumber` | `AppointmentHelper`, `Utils`, `Manager` |
| Action class | KataKerja + Objek | `ApproveAppointment` | `AppointmentApprover`, `AppointmentAction` |
| Enum case | PascalCase, nilai snake_case | `case PendingApproval = 'pending_approval';` | `case PENDING = 'p';` |
| Konstanta PHP | SCREAMING_SNAKE_CASE | `MAX_OTP_ATTEMPTS` | `maxOtp` |
| File React | kebab-case | `queue-table.tsx` | `QueueTable.tsx`, `queuetable.tsx` |
| Komponen React | PascalCase | `QueueTable` | `queueTable`, `Table1` |
| Hook | `use` + kata benda/kerja | `usePolling` | `pollingHook`, `useData` |
| Props type | `<Komponen>Props` | `QueueTableProps` | `Props1`, `IProps` |
| Route name | `area.resource.action` | `staff.appointments.approve` | `approveApt`, `staff-approve` |
| Kolom DB | snake_case, satuan di nama | `late_after_minutes`, `session_duration_minutes` | `late`, `dur` |
| Timestamp | `*_at` (datetime), `*_on` (date) | `approved_at`, `due_on` | `approve_time`, `date2` |

Singkatan yang **boleh**: `id`, `url`, `otp`, `fdi`, `nik`, `pdf`, `csv`, `xlsx`, `uuid`, `http`, `api`. Selain itu tulis lengkap. Istilah domain harus sama dengan `11-glossary.md`.

### A4. Fungsi & alur

- Satu function = satu tugas. Target ≤ 20 baris logika; > 40 baris wajib dipecah atau punya alasan jelas.
- **Early return / guard clause** daripada `if` bersarang.
- Maksimal 3–4 parameter; lebih dari itu kirim objek/array tervalidasi atau DTO yang sudah ada (FormRequest `validated()`).
- Tidak mengubah parameter input secara diam-diam (mutasi tersembunyi).
- Hindari flag argument (`sendEmail(true)`); buat dua method yang jelas.

```php
// SALAH — bersarang, magic string, makna tidak jelas
public function cancel($a, $u)
{
    if ($a->status != 'cancelled') {
        if ($u->hasRole('patient')) {
            if (now()->diffInMinutes($a->session->starts_at, false) >= 60) {
                $a->status = 'cancelled';
                $a->save();
            }
        }
    }
}

// BENAR — guard clause, enum, config, nama jelas
public function handle(Appointment $appointment, User $actor, ?string $reason): Appointment
{
    $this->ensureCancellable($appointment, $actor);

    return DB::transaction(function () use ($appointment, $actor, $reason) {
        // ... lihat contoh Action lengkap di B4
    });
}
```

### A5. Komentar

- Kode yang baik menjelaskan **apa**; komentar hanya menjelaskan **mengapa** (alasan bisnis, rujukan PRD, jebakan teknis).
- Rujuk ID PRD bila aturan tidak jelas dari kode: `// Q50: pendaftaran menunggu persetujuan tetap memakai kuota.`
- Tidak ada komentar yang mengulang kode (`// increment counter`), tidak ada TODO tanpa pemilik & tiket.
- PHPDoc hanya untuk informasi yang tidak bisa diungkapkan tipe native (mis. `@return Collection<int, Appointment>`, `@param array{...}`).

### A6. Penanganan error

| Situasi | Cara |
|---|---|
| Input/aturan bisnis yang bisa diperbaiki pengguna | `ValidationException::withMessages(['field' => 'Pesan bahasa Indonesia'])` [DL-35] |
| Tidak berizin | Policy → 403 otomatis |
| Data tidak ditemukan / di luar scope | `findOrFail` / route model binding scoped → 404 |
| Gagal integrasi (WhatsApp) | Lempar exception spesifik (`WhatsappServiceUnavailable`), job menangani retry; UI menampilkan status jujur |
| Bug/kondisi mustahil | Biarkan exception muncul (jangan ditangkap) agar terlihat di log |

Pesan error untuk pengguna: bahasa Indonesia, sopan, menyebut apa yang bisa dilakukan (mis. "Kuota sesi ini sudah penuh. Silakan pilih sesi lain."). Pesan tidak membocorkan data pribadi [PRD §10.4].

---

## Bagian B — Laravel (PHP)

### B1. Gaya dasar

- PHP 8.3+ fitur modern: constructor property promotion, `readonly`, enum, `match`, named arguments bila memperjelas, first-class callable.
- `declare(strict_types=1);` mengikuti kebiasaan file kit: bila file PHP kit tidak memakainya, jangan ditambahkan, agar seragam. Hasil VERIFIKASI (MT-T0.8-01, 7 Nov 2026): tidak satu pun dari 56 file PHP kit di commit awal (`git ls-tree` commit scaffold, di luar `vendor/`) memuat `declare(strict_types=1);`, dan `grep -rl strict_types app bootstrap config database routes tests lang` kosong. Jadi file PHP proyek **tidak** memakai `declare(strict_types=1);`.
- Format otomatis `vendor/bin/pint` (preset `laravel`); jangan memformat manual berbeda dari Pint.
- Larastan level 7 harus lulus tanpa baseline baru.
- Tipe parameter & return **wajib** di semua method yang ditulis sendiri.
- Gunakan helper/facade Laravel yang idiomatis (`now()`, `DB::transaction`, `Str::`, `collect()`), konsisten satu gaya per konsep.

### B2. Route

```php
// routes/staff.php
Route::middleware(['auth'])
    ->prefix('staff')
    ->name('staff.')
    ->group(function () {
        Route::post('appointments/{appointment}/approve', [AppointmentApprovalController::class, 'approve'])
            ->name('appointments.approve');
    });
```

Gerbang `EnsurePasswordIsChanged`, `EnsureConsentIsCurrent`, dan `EnsureAssignmentOnboardingIsComplete` tidak ditulis per route: ketiganya dipasang global di grup `web` (`bootstrap/app.php`, urutan password → persetujuan → onboarding) [D-92; `03-system-design.md` §1].

- Route model binding, bukan `findOrFail($id)` manual di controller. Pengecualian notifikasi [D-159, MT-T10.0-01]: parameter UUID tetap string dan lookup melalui relasi user di `MarkNotificationAsRead`, agar UUID asing/hilang/morph lain tetap 404 serta gerbang global mendahuluinya.
- Satu route = satu method controller; nama route wajib.
- Controller resource standar (`index, create, store, show, edit, update, destroy`) dipakai bila cocok; aksi non-CRUD memakai method bernama kata kerja (`approve`, `reject`, `checkIn`).
- Tidak ada closure route selain halaman statis.

### B3. Controller — tipis

```php
class AppointmentApprovalController extends Controller
{
    public function approve(
        ApproveAppointmentRequest $request,
        Appointment $appointment,
        ApproveAppointment $approveAppointment,
    ): RedirectResponse {
        $approveAppointment->handle($appointment, $request->user());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Pendaftaran disetujui.',
        ]); // bentuk flash: Inertia::flash, dibaca di page.flash.toast (03-system-design.md §3 butir 4, [DL-48])

        return back();
    }
}
```

Controller hanya: terima request tervalidasi → panggil Action → kembalikan response. Tidak ada `if` aturan bisnis dan tidak ada transaksi/kunci di controller. Untuk halaman baca, controller boleh menyusun query (scope model, filter, subquery, eager loading) lalu mengembalikan Resource; penulisan, transaksi, dan kunci ada di Action. MT-T10.0-01: transaksi walk-in dan panggil berikutnya berada di `CreateWalkInAppointment` dan `CallNextAppointment`; controller mempertahankan penanganan galat dan respons.

### B4. Action

```php
namespace App\Actions\Appointments;

class ApproveAppointment
{
    public function __construct(
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
    ) {}

    public function handle(Appointment $appointment, User $approver): Appointment
    {
        return DB::transaction(function () use ($appointment, $approver) {
            $session = AppointmentSession::query()
                ->lockForUpdate()
                ->findOrFail($appointment->appointment_session_id);

            $appointment->refresh();
            $appointment->status->ensureCanTransitionTo(AppointmentStatus::Registered);

            $nextQueueNumber = (int) $session->appointments()->max('queue_number') + 1;

            $appointment->update([
                'status' => AppointmentStatus::Registered,
                'approved_by_user_id' => $approver->id,
                'approved_at' => now(),
                'queue_number' => $nextQueueNumber,
                'sort_order' => $nextQueueNumber,
            ]);

            $this->recordAppointmentEvent->statusChanged(
                $appointment,
                from: AppointmentStatus::PendingApproval,
                actor: $approver,
            );
            $session->increment('queue_version');

            // Notifikasi lewat DB::afterCommit: terkirim hanya bila transaksi terluar commit [D-103, D-120].
            $accountUser = $appointment->patient->accountUser;
            if ($accountUser !== null) {
                DB::afterCommit(fn () => $accountUser->notify(new AppointmentApproved($appointment)));
            }

            return $appointment;
        });
    }
}
```

Contoh ini disederhanakan; `ApproveAppointment` juga menerima `RescheduleAppointment` untuk menyelesaikan perpindahan jadwal [D-131].

Aturan Action:
- Satu class, satu method publik `handle()`; nama class = kata kerja + objek.
- Menerima model / nilai tervalidasi / aktor — **tidak** memanggil `request()`, `auth()`, `session()`.
- Semua tulis yang saling bergantung di dalam `DB::transaction`. Kunci sesi sesuai `05-backend-schema.md` §5.1.
- Setelah mengunci, baca ulang model yang akan diubah dari database (`Model::query()->findOrFail($id)` atau `lockForUpdate()->findOrFail($id)`) dan jangan memakai instance lama dari request; `refresh()` boleh bila instance memang sudah diambil setelah kunci.
- Efek samping ke luar (notifikasi, dispatch job) dijadwalkan dengan `DB::afterCommit` agar hanya jalan setelah transaksi terluar commit [D-103, D-120].
- Pencatatan `appointment_events` selalu lewat Action `RecordAppointmentEvent` (method `statusChanged()`, `reordered()`), tidak menulis tabel itu langsung.
- Tidak mengembalikan response HTTP.
- Tidak ada `static` method untuk logika bisnis (sulit di-test/inject).

### B5. FormRequest

```php
class StoreOnlineAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [Appointment::class, $this->patient()]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'appointment_session_id' => ['required', 'integer', 'exists:appointment_sessions,id'],
        ];
    }
}
```

- Satu FormRequest per aksi tulis; array rule (bukan string `'required|integer'`) agar konsisten dan mudah ditambah objek `Rule`.
- Pesan validasi bahasa Indonesia lewat file `lang/id/validation.php` (atribut di `attributes`), bukan ditulis ulang per request.
- `authorize()` memanggil Policy, tidak menulis logika izin sendiri. `authorize()` boleh mengembalikan `bool` atau `Illuminate\Auth\Access\Response`; gunakan `Gate::inspect` bila respons otorisasi perlu dipertahankan. Pemeriksaan `app/Http/Requests` per 24 Nov 2026 menemukan 91 metode `authorize()`: 76 bertipe `: bool` dan 15 bertipe `: Response`.
- Aturan bisnis yang butuh kunci DB (kuota, duplikat) **tidak** di FormRequest — di Action.

### B6. Policy

- Satu Policy per model; method mengikuti aksi (`view`, `create`, `approve`, `checkIn`, …).
- Gabungkan permission Spatie + scope (`canOperatePractice`, `ownsPatient`) — lihat `03-system-design.md` §4.
- Superadmin **tidak** di-bypass global lewat `Gate::before` karena akses medis superadmin harus tetap ditolak [PRD §4.2].

### B7. Model Eloquent

```php
#[Fillable([ /* daftar eksplisit */ ])]
class Appointment extends Model
{
    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'source' => AppointmentSource::class,
            'approved_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AppointmentSession::class, 'appointment_session_id');
    }

    /** @param Builder<Appointment> $query */
    public function scopeConsumingCapacity(Builder $query): void
    {
        $query->whereIn('status', AppointmentStatus::capacityConsumingValues());
    }
}
```

- Daftar kolom yang boleh diisi massal ditulis eksplisit lewat atribut `#[Fillable([...])]` di atas class (bukan `$fillable`; tidak memakai `$guarded`) [D-197, pola FollowUp].
- Cast semua enum, tanggal, boolean, json.
- Tipe return relasi wajib (`BelongsTo`, `HasMany`, …).
- Query yang dipakai ulang → local scope (`scopeConsumingCapacity`), bukan disalin.
- **Eager loading** wajib untuk relasi yang ditampilkan di list (`with([...])`); aktifkan `Model::preventLazyLoading(! app()->isProduction())` di `AppServiceProvider` untuk mendeteksi N+1 [DL-40].
- Accessor hanya untuk turunan murni yang murah; logika berat → Action.
- Tidak ada `Model::unguard()`.

### B7a. Daftar berpaginasi dan pencarian [D-255, D-286, D-287, D-289]

Semua daftar petugas/admin/pasien yang berpaginasi dan bisa dicari memakai satu cara; jangan menyalin ulang.

- **Jumlah baris per halaman** hanya dari `App\Support\ListPagination` [D-286]; ~~`PER_PAGE` = 20 satu nilai tetap (D-213 g)~~ **[diganti D-286]**:
  - `PER_PAGE = 10` (bawaan), `PER_PAGE_OPTIONS = [10, 20, 25, 30, 40, 50]` (cermin `PAGE_SIZE_OPTIONS` di `components/data-table/data-table-per-page.tsx` [D-389, RF-W4; ~~`data-table-pagination.tsx`~~ sejak D-331 "Baris per halaman" dan konstanta ini pindah ke `DataTablePerPage`]; keduanya harus sama), `MAX_PER_PAGE = 50` (pilihan terbesar; juga batas `ids` aksi massal `SelectedAppointmentsRequest`, D-271);
  - `ListPagination::rules(string $key = 'per_page')` = `nullable|integer`; `ListPagination::perPage(array $validated, string $key = 'per_page')` memakai nilai bila ada di `PER_PAGE_OPTIONS`, selain itu bawaan 10 **tanpa galat**; hanya nilai bukan bilangan bulat (`?per_page=abc`) ditolak validasi (302 + `errors.per_page` untuk GET browser/Inertia, 422 untuk JSON);
  - satu daftar: `->paginate($request->perPage())->withQueryString()`; halaman multi-daftar: `$request->perPage('<daftar>_per_page')` dan `...ListPagination::rules('<daftar>_per_page')` ditambahkan di `rules()` request-nya (kunci per halaman: `03-system-design.md` §2.2 "Jumlah baris per halaman `per_page`");
  - `SearchListRequest::rules()` sudah memuat `ListPagination::rules()` dan `perPage()`; subkelas yang menimpa `rules()` memanggil `parent::rules()`. `IndexAuditLogRequest` (bukan keluarga `SearchListRequest`) menambah aturannya langsung dan `ListAuditLogs` memakai `ListPagination::perPage($validated)`;
  - Action daftar menerima `int $perPage = ListPagination::PER_PAGE` (`ListUsers`, `ListDoctors`, `ListBranches`, `ListConsentTexts`, `ListWhatsappDeliveries`); Resource daftar menerima jumlah baris sebagai argumen terakhir: `paginatedFor(..., int $perPage)` (`StaffVisitHistoryResource`, `StaffMedicalFileResource`, `StaffFollowUpResource`, `PatientFollowUpResource`).

  Tidak ada konstanta `PER_PAGE` atau angka 10/20 lokal di controller/Action/Resource.
- **Pola `LIKE`** hanya dari `App\Support\ListSearch`: `pattern($term)` ("mengandung kata cari"; `\`, `%`, `_` dianggap teks) dan `apply($query, $term, $relationColumns, $ownColumns)` untuk mencocokkan kolom model sendiri dan kolom relasi (relasi bertitik boleh). Dilarang menulis `addcslashes(...)`/`'%'.$x.'%'` sendiri atau rantai `whereHas ... like` yang sama berulang.
- **Kata cari `q`** divalidasi oleh keluarga request, bukan rule `q` inline: `App\Http\Requests\SearchListRequest` (`q` boleh kosong = daftar penuh, maks 100, `term()`), `PatientSearchListRequest` (2–150, untuk pasien/riwayat/kontrol), `Admin\PagedSearchListRequest` (menambah `page`). Subkelas menimpa konstanta `MIN_LENGTH`, `MAX_LENGTH`, `REQUIRED` dan menambah `authorize()` atau pembantu khusus halamannya. Batas yang sama di frontend hanya dari `resources/js/components/list-search.ts` (`LIST_SEARCH_MAX_LENGTH`, `PATIENT_LIST_SEARCH_MAX_LENGTH`, `PATIENT_LIST_SEARCH_MIN_LENGTH`, `LIST_SEARCH_DEBOUNCE_MS`).
- **Cari otomatis di frontend [D-287]:** kata cari dikirim 300 ms setelah berhenti mengetik (`LIST_SEARCH_DEBOUNCE_MS`), Enter mengirim langsung; **tidak ada tombol "Cari"**. Kunjungan memakai `preserveState`, `preserveScroll`, dan **`replace: true`** (tombol Kembali tidak melewati tiap pencarian). Halaman pasien, riwayat, dan kontrol **tidak mengirim kata cari tidak kosong yang lebih pendek dari 2 huruf** (`PATIENT_LIST_SEARCH_MIN_LENGTH = 2`, cermin `PatientSearchListRequest::MIN_LENGTH`). Logika jeda hanya di `resources/js/hooks/use-debounced-search.ts` (`useDebouncedSearch`), dipakai `SearchField` (lewat `DataTableToolbar`) dan filter "Pengguna" audit log [D-287 (3)]. Pengecualian: pencarian pasien di halaman walk-in (pemilih pasien, bukan daftar) tetap memakai tombol "Cari" [D-287 (5), D-129].
- **Bentuk props:** daftar = paginator Resource `{data, links, meta}` (`Resource::collection($paginator)`) dengan `filters: {q}`; halaman dengan lebih dari satu daftar memakai nama halaman paginator berbeda per daftar (mis. `delegations_page`, `requests_page`) dan kunci jumlah baris per daftar (`delegations_per_page`, `requests_per_page`; tabel di `03-system-design.md` §2.2). ~~Pengecualian yang sudah ada: `admin/users` mengirim `pagination` + `links` (03 §2.2)~~ **[dicabut D-289 (4): `admin/users` kini `users: {data, links, meta}` + `filters: {q, role}`, tanpa `pagination`/`links` tingkat atas; tidak ada lagi pengecualian bentuk props]**; `admin/audit-log` sudah `Paginated<T>` (`logs` = `{data, meta, links}`) [D-265, D-267 c].
- **Urutan** ditulis di SQL dan deterministik (penutup `id`); tidak mengurutkan di PHP/klien.
- **Urut kolom oleh pengguna [D-265]:** hanya lewat `App\Support\ListSort`: whitelist `id kolom frontend => nama kolom atau closure` (kolom relasi = subquery di `orderBy`, bukan join atau `with`), `defaultOrder` = urutan halaman sekarang (selalu menjadi kunci terakhir), `rules()` ke FormRequest (`[...parent::rules(), ...$this->listSort()->rules()]`; kolom di luar whitelist = **galat validasi**: 302 + `errors.sort` untuk GET browser/Inertia, 422 untuk permintaan JSON), `apply($query, $request->validated())` di controller. Whitelist dipegang FormRequest (`listSort()`) sehingga validasi dan query memakai satu sumber; daftar kedua pada satu halaman memberi `sortKey`/`directionKey` sendiri. Dilarang menulis `orderBy($request->input('sort'))`. **Kolom data klinis atau di luar hak baca petugas tidak boleh masuk whitelist** (mis. "Kunjungan terakhir" di `staff/patients`, D-128/D-132; `07-security.md` §5); lingkup pemirsa dan filter diterapkan sebelum `apply()`.
- **Tanpa N+1:** eager loading atau subquery; bukti test = jumlah query halaman kecil sama dengan halaman penuh (`08-testing.md` §3a).

### B8. Enum

```php
enum AppointmentStatus: string
{
    case PendingApproval = 'pending_approval';
    case Registered = 'registered';
    // ...

    public function label(): string
    {
        return match ($this) {
            self::PendingApproval => 'Menunggu Persetujuan',
            self::Registered => 'Terdaftar',
            // ...
        };
    }

    public function consumesCapacity(): bool { /* ... */ }

    /** @return list<string> */
    public static function capacityConsumingValues(): array { /* ... */ }
}
```

Label UI, aturan kuota, dan transisi status ada di enum (satu sumber). `ensureCanTransitionTo(self $target): void` melempar `ValidationException` bila transisi tidak ada di `allowedTransitions()`. Frontend menerima `status` dan `status_label` dari Resource — React tidak menyimpan daftar label sendiri.

### B9. API Resource [DL-32]

- Setiap data ke frontend (Inertia props & JSON polling) melalui `JsonResource`.
- Resource berbeda per audiens bila isinya berbeda: `PatientVisitResource` (tanpa `internal_note`, hanya field visible) vs `StaffMedicalRecordResource`.
- Tanggal dikirim ISO-8601 UTC; frontend memformat ke zona cabang yang ikut dikirim (`branch_timezone`).

### B10. Database & migration

- Ikuti `05-backend-schema.md` persis.
- Migration tidak boleh diedit setelah dijalankan di lingkungan bersama; buat migration baru.
- `down()` ditulis bila bisa dibalik dengan aman.
- Query agregat di SQL (`withCount`, `groupBy`, `selectRaw` dengan binding) — bukan menarik semua baris lalu menghitung di PHP.
- Tidak ada raw SQL dengan interpolasi string; selalu binding.

### B11. Konfigurasi

- `env()` **hanya** di file `config/*.php`. Kode aplikasi memakai `config('clinic.booking_horizon_months')`.
- Aturan bisnis tetap di `config/clinic.php`; nilai yang diubah lewat UI di `system_settings` (lihat schema §4.12).

### B12. Job, command, notifikasi

- Job menerima ID/model yang di-serialize, idempoten, `tries` & `backoff` eksplisit.
- Command tipis: memanggil Action, mencetak ringkasan hasil.
- Notifikasi: channel `database`, method `toArray()` hanya berisi data non-klinis + nama pasien.

### B13. Waktu

- Simpan & bandingkan dalam UTC; gunakan `CarbonImmutable` (set `Date::use(CarbonImmutable::class)`) agar tidak ada mutasi tanpa sengaja [DL-40].
- Konversi zona & "sesi berjalan/selesai" hanya lewat `App\Support\ClinicClock`.
- Di test, waktu dibekukan dengan `$this->travelTo(...)`, bukan `sleep`.

---

## Bagian C — React + TypeScript

### C1. Gaya dasar [KIT]

- TypeScript `strict`; **tanpa `any`**. Data dari server diberi tipe sesuai Resource: tipe props halaman didefinisikan di berkas halaman (`resources/js/pages/**`); tipe yang dipakai banyak halaman ada di `resources/js/types/` (`auth.ts`, `navigation.ts`, `ui.ts`). Tidak ada `models.ts`.
- Format & lint: `npm run check` (`vp check`), `npm run types:check` — harus bersih (warning = gagal karena `denyWarnings`).
- Format kit: lebar 80, indent 4 spasi, single quote, titik koma.
- Hanya function component + hooks. Tidak ada class component.
- Import alias `@/` (mis. `@/components/ui/button`), bukan path relatif panjang `../../..`.
- React Compiler aktif di kit [KIT] → **jangan** menambah `useMemo`/`useCallback`/`memo` kecuali ada masalah performa yang terbukti.

### C2. Struktur komponen

```tsx
// Contoh struktur (berkas ini belum ada; contoh nyata yang mirip: resources/js/components/follow-ups/follow-up-status-badge.tsx)
import { Badge, type BadgeTone } from '@/components/ui/badge';
import type { AppointmentStatus } from '@/types/models'; // (contoh: tipe didefinisikan lokal atau di `@/types/*` yang ada)

type AppointmentStatusBadgeProps = {
    status: AppointmentStatus;
    label: string;
};

export function AppointmentStatusBadge({ status, label }: AppointmentStatusBadgeProps) {
    return <Badge tone={badgeToneByStatus[status]}>{label}</Badge>;
}

// Tone per status = design/04-components.md §5.1 (satu sumber).
const badgeToneByStatus: Record<AppointmentStatus, BadgeTone> = {
    pending_approval: 'warning',
    // ... semua status wajib ada (dicek TypeScript lewat Record)
};
```

- Satu komponen utama per file; nama file kebab-case = nama komponen.
- Props didestrukturisasi dengan tipe eksplisit.
- Halaman (`pages/`) = komposisi layout + komponen + data dari props Inertia. Logika yang dipakai ulang → hook atau komponen domain.
- Komponen > ~150–200 baris atau punya > 1 tanggung jawab → pecah.
- Kondisional render sederhana (`&&`, ternary satu level). Ternary bersarang dilarang.
- Teks UI bahasa Indonesia; label status dari server (`status_label`), bukan dari peta label di frontend.
- Tidak ada inline style; gunakan kelas Tailwind. Pengecualian hanya untuk nilai yang baru diketahui saat berjalan:
  - [D-228] warna kondisi gigi dari data klinik lewat variabel `--condition-color` (kelas `bg-(--condition-color)`);
  - [D-261 butir 2, diperluas D-278 butir 4] odontogram: variabel `--odo-*` hasil hitung geometri/urutan animasi (`--odo-mm`, `--odo-line-k`, `--odo-band-at`, `--odo-region-opacity`, `--odo-delay`, `--odo-i`, `--odo-line-room`, `--odo-detail-mm`, dan lebar/jarak turunan darinya), **dan** properti langsung yang nilainya hasil hitungan atau ukuran terukur atau warna dari data: `fill` (warna kondisi dari data, `tooth-art-body.tsx`), `opacity` (hasil hitungan jarak ke gigi aktif, `tooth-scale.tsx`), `height` (tinggi terukur, `animated-height.tsx`), dan `strokeWidth` (hasil hitungan, `tooth-detail-scale.tsx`). Nilai tetapnya tetap token di `resources/css/odontogram.css` atau konstanta bernama (`arch-layout.ts`, `MIN_OPACITY`, `OPACITY_STEP`, `EDGE_PAD_PX`, `HALO_PX`); `style` tidak boleh memuat warna atau ukuran mentah yang ditulis langsung.
  - [D-310 butir 10] **kalender sesi asisten** (`components/assistant-calendar/*`): variabel CSS hasil hitung **`--slot-top`** dan **`--slot-height`** (menit × **`--slot-hour-height`** ÷ 60; `--slot-hour-height` sendiri = skala tinggi jam tampilan dari `--calendar-hour-height`, D-312 U6, `design/02` §7.4) untuk posisi dan tinggi blok sesi, blok Tidak tersedia, blok Cuti, dan garis waktu sekarang, dipakai lewat kelas `top-(--slot-top)` dan `h-(--slot-height)`. Hanya variabel bernama itu (dan `--slot-*` lain **bila benar-benar perlu** dan terdaftar di `design/02` §7.4) yang boleh lewat `style`; nilai tetapnya (tinggi jam, warna, radius, jarak) tetap token/kelas, tanpa hex, piksel, atau bayangan mentah, dan `style` tidak memuat properti langsung (`top`, `height`, `transform`).
  - [D-314, D-316 (d); kalender asisten v2] **Skala tetap:** sejak D-314 `--slot-hour-height` bukan lagi hasil hitung sesi terpendek (D-312 U6 dicabut); `--slot-top`/`--slot-height` = menit × `--calendar-hour-height` (80px) ÷ 60. **Satu pengecualian properti langsung:** nilai `transform` dan `transition` yang **dihasilkan `@dnd-kit`** selama drag (`useDraggable`, `useSortable` lewat `CSS.Transform`/`CSS.Translate` dari `@dnd-kit/utilities`, dan gaya internal `DragOverlay`) boleh lewat `style` di `components/assistant-calendar/*`; tidak ada nilai lain yang ditulis tangan di `style` (durasi dan kurva animasi tetap token `--motion-*`).
  Gabungkan class kondisional dengan `cn()` dari `@/lib/utils` [KIT].
- **Komponen kit dipakai, bukan ditulis ulang** [D-252, D-255]: kartu = `Card`, label isian = `Label`, tombol/pemicu ikon = `Button`, tabel dasar = `ui/table` (satu varian responsif dan satu sumber gaya bingkai bergaris [D-273]; jangan menyalin konstanta `CELL`/`HEAD`/`ROW`; keadaan kosong = `TableEmpty` di `TableBody`, bukan teks pengganti tabel), ~~paginasi = `ui/pagination`, delapan tabel D-265 = `components/data-table`~~ **[diganti D-285, D-294]** **tabel daftar = `components/data-table`** (semua tabel daftar, bukan hanya delapan D-265; pengecualian `staff/reports` dan `patient/family-members`, D-285 (4)): `useDataTable`, `DataTable`, kolom lewat `createDataTableColumnHelper`; urut, paginasi, dan jumlah baris di server, `design/04` §7.1a; daftar admin Dokter, Cabang, Teks persetujuan, dan WhatsApp lewat pembungkus `components/admin/admin-list-section.tsx`. Bagian bar atas dan bawah juga dari kit itu [D-291, D-292, D-294]: bar atas = `DataTableToolbar` (kolom cari `components/search-field.tsx`, filter pilihan `DataTableFilterSelect`, pemilih tanggal `DateRangeFilter`/`DatePickerFilter` dari `components/date-*-filter.tsx`, "Reset"), baris atas = `DataTableTopRow` ("Urutkan menurut" ponsel, "Baris per halaman" `DataTablePerPage`, kolom cari yang dipinjamkan toolbar, ringkasan pilihan; `components/data-table/data-table.tsx`; D-331: tabel dibungkus sebagai children `DataTableToolbar`), baris bawah = `DataTablePagination` (rentang, "Halaman x dari y", `« ‹ › »`; ~~"Baris per halaman" di baris bawah~~ diganti D-331; ~~bar info `DataTableInfoBar` dan paginasi bernomor~~ diganti D-304). `components/ui/pagination.tsx` adalah **primitif shadcn** yang hanya dipakai `DataTablePagination` (hanya `Pagination` sebagai elemen `<nav>`, tombol memakai `Button`; bagian primitif lain, mis. `PaginationLink`, berupa `<button>` bukan tautan dan tetap tersedia); halaman tidak memakainya langsung. Sel panjang = `components/expandable-text.tsx` (butuh stub `ResizeObserver` di test, `08-testing.md` §3). Tabel yang memang harus bergulir (laporan, D-210 a) tidak memasang pembungkus `overflow-x-auto` sendiri: bingkai `ui/table` (`data-slot="table-frame"`) sudah `overflow-x-auto` [D-273]; tabel laporan memakai baris kosong `TableRow variant="empty"` sendiri (bukan `TableEmpty`) agar tetap ber-layout tabel di ponsel (`components/reports/report-table.tsx`). Penjaga otomatis: `resources/js/lib/kit-adoption-jalur-a.test.tsx` dan `kit-adoption-jalur-f2a.test.tsx` memindai berkasnya (tanpa `<label>`/`<button>`/`<table>` native di luar pengecualian, tanpa kartu manual, tanpa warna mentah/`rounded-xl`); jalur yang menambah halaman baru menambah penjaganya sendiri. Penjaga D-265 **[diperluas D-285, D-294]**: `resources/js/lib/data-table-adoption.test.tsx` memastikan halaman dan komponen **semua tabel daftar** (bukan lagi hanya delapan halaman) memakai `DataTable` (tanpa `<Table*>`/`<table>`, tanpa impor `ui/table`, tanpa `SearchField` langsung: kolom cari lewat `DataTableToolbar`), dan bahwa `ui/pagination` hanya diimpor `components/data-table/data-table-pagination.tsx` (~~"`ui/pagination` hanya di `pages/staff/approvals/index.tsx`"~~ diganti D-294); halaman yang memegang dua tabel dengan satu paginator (`pages/staff/approvals/index.tsx`) memasang `DataTableTopRow` dan `DataTablePagination` sendiri, bukan `ui/pagination`. Penjaga token bar atas **[diperluas D-303]**: `components/data-table/data-table-source.test.tsx` memindai juga berkas bar atas bersama di luar folder `data-table` (`components/search-field.tsx`, `date-range-filter.tsx`, `date-picker-filter.tsx`, `date-filter-popover.tsx`, `ui/calendar.tsx`, `ui/popover.tsx`): tanpa hex/`rgb(`, tanpa kelas varian gelap, tanpa nilai arbitrer `[…px]`/`[calc(…)]`/`[…vw]` (properti arbitrer bernilai skala spacing seperti `[--cell-size:--spacing(11)]` boleh); berkas bar atas baru ditambahkan ke daftar `SHARED_FILES` penjaga itu.
- **Pengecualian kontrol native odontogram [D-261 butir 4, diperluas D-278 butir 4]:** pil jenis gigi, pengalih rahang, tombol gigi di grafik, **kartu kondisi gigi, pemilih permukaan, dan kontrol probing** tetap `<label>` + `<input type="radio">` atau `type="checkbox"` atau `<button>` native, karena kit tidak punya `radio-group` dan paket baru (`@radix-ui/react-radio-group`) tidak diizinkan tanpa persetujuan; perilaku panah bawaan radio dipertahankan. [Hasil VERIFIKASI 24 Nov 2026, dikonfirmasi user lewat D-278 butir 4: kartu kondisi gigi (`tooth-condition-cards.tsx:54,62`), pemilih permukaan (`tooth-surface-picker.tsx:47,58,108,126`), dan kontrol probing (`probing-entry-controls.tsx:52,63`) memakai `<label>` + `<input type="radio">` atau `type="checkbox"` native; `@radix-ui/react-radio-group` tidak ada di `package.json`.]

### C3. Data, form, navigasi

| Kebutuhan | Gunakan | Jangan |
|---|---|---|
| Data halaman | Props Inertia (`usePage` / props page) | `useEffect` + fetch untuk data awal |
| Form | `useForm` Inertia atau `<Form>` + Wayfinder action | State form manual + `fetch` |
| URL/route | Fungsi Wayfinder (`import { approve } from '@/actions/...'`) | String URL hardcode `'/staff/appointments/' + id` |
| Data periodik | `usePolling` (`03-system-design.md` §7) | `setInterval` di dalam komponen |
| Error validasi | `form.errors.field` + komponen `InputError` kit | `alert()` |
| Notifikasi hasil aksi | Flash `toast` 4 jenis → `sonner` (kit) sesuai `design/04` §9 [DL-48] | State toast buatan sendiri, paket toast lain, toast untuk error validasi field |
| Konfirmasi aksi kritis | `Dialog` shadcn | `window.confirm` |

**Pengecualian [D-83, D-204, D-205]:** gunakan `lib/json-post.ts` untuk alur JSON yang telah diputuskan, seperti kode undangan asisten dan kode reset password manual yang hanya ditampilkan sekali; form biasa tetap memakai Inertia.

**Pengecualian `setInterval` [D-389, RF-P3]:** baris "Data periodik → `usePolling`; jangan `setInterval` di dalam komponen" punya satu pengecualian tercatat: hook reload kalender asisten `components/assistant-calendar/use-calendar-reload.ts` (`setInterval` di `useEffect`, `use-calendar-reload.ts:65`) memuat ulang halaman lewat reload parsial Inertia tiap `POLLING_INTERVAL_SLOW_MS` dan bisa dijeda (`paused`), sesuai `03-system-design.md` §2.2 "Polling" dan "Polling dijeda selama menyimpan". `usePolling` memuat JSON dari URL dan tidak punya kendali jeda untuk reload Inertia, sehingga tidak cocok untuk kalender. Pengecualian ini hanya untuk hook itu; halaman dan komponen lain tetap memakai `usePolling`.

### C4. State

- State lokal (`useState`) untuk UI saja. Tidak ada state global/library state management (Redux/Zustand) — YAGNI.
- Tidak menyalin props ke state kecuali untuk form yang memang bisa diedit.
- Nilai turunan dihitung saat render, bukan disimpan di state.

### C5. Aksesibilitas [PRD §11.5]

- Setiap input punya `Label`; error dekat field; tombol dengan teks atau `aria-label`.
- Status selalu teks + (opsional) warna.
- Dapat dioperasikan keyboard; fokus tidak meloncat saat polling memperbarui data.
- Checklist lengkap WCAG 2.1 AA: `design/07-ux-writing-accessibility.md` §5.

### C6. Tampilan & design token [DL-47]

- Setiap halaman/komponen mengikuti `DESIGN.md` dan `project_doc/design/` (kebutuhan halaman di `design/06-screens.md`).
- **Tidak ada nilai mentah** di komponen: warna hex/rgb, ukuran piksel arbitrer (`text-[13px]`, `p-[7px]`), bayangan sendiri. Gunakan kelas dari token (`bg-primary`, `text-muted-foreground`, `bg-info-soft`) yang didefinisikan sekali di `resources/css/app.css` sesuai `design/02-design-tokens.md`; token khusus odontogram (`--odo-*`) ada di `resources/css/odontogram.css` (di-import `app.css`) dan dipakai dengan pola `text-(length:--odo-…)`, `grid-cols-(--odo-…)`, `h-(--odo-chip-slot)`. Nilai yang berpasangan antara TypeScript dan CSS dikunci test kesamaan (`arch-layout.test.tsx`, `08-testing.md` §3a).
- Tidak ada kelas `dark:` [D-17: hanya mode terang]. **Gradasi, kaca, dan bayangan boleh, tetapi hanya lewat token/utilitas yang ditetapkan** [D-252, menggantikan larangan DL-47]: `bg-app` (latar halaman), `bg-primary-gradient` (tombol utama), `bg-tab-strip` (pita tab), efek kaca = token `bg-glass`/`border-glass-border`/`shadow-glass` bersama `backdrop-blur-*` Tailwind (dipakai pada lonceng, tombol menu sidebar, bottom nav pasien, dan header layar detail gigi), bayangan `shadow-sheet`, `shadow-soft`, `shadow-tab`, `shadow-primary`, radius `rounded-sheet`/`rounded-tab-strip`. Dilarang menulis gradien atau bayangan sendiri di komponen (`bg-gradient-*`, `shadow-[…]` mentah, warna di dalam `backdrop-*`).
- Warna aksi utama adalah oranye `--primary`; teks di atas warna solid memakai `--primary-foreground` (bukan `text-white`). Nilai token pasti: `design/02-design-tokens.md` dan `resources/css/app.css`.
- Varian shadcn ditambah lewat `cva` di komponen `ui/*` yang ada (mis. `tone` pada `Badge`), bukan membuat komponen kembar. **Setiap varian/tone baru wajib ikut terbaca sebagai tanda jenis** [D-404]: `Button` dan `Alert` merender `data-variant`, `Badge` merender `data-tone` (bila `tone` dipakai) atau `data-variant`, nilainya persis nama di `cva` termasuk bawaan (`null` = tanpa tanda; tanda adalah variant/tone kit, bukan warna akhir bila `className` pemakai menimpa); komponen kit yang memakai `buttonVariants` langsung (mis. `PaginationLink`) menambah `data-variant` sendiri. Test membaca tanda itu, bukan kelas warna (`08-testing.md` §3).
- Teks UI mengikuti kata baku `design/07` §2; format tanggal hanya lewat `lib/format-date.ts`.

---

## Bagian D — Node.js (`whatsapp-service`)

- TypeScript strict, ESM, hanya sintaks erasable (tanpa `enum`/`namespace`) [DL-22]; gunakan union string (`type ConnectionState = 'connected' | 'disconnected' | 'needs_pairing'`).
- File kecil per tanggung jawab (lihat `03-system-design.md` §8). Tanpa framework.
- `async/await`; setiap `catch` mencatat error terklasifikasi dan mengembalikan respons yang jelas — tidak ada promise yang dibiarkan tanpa penanganan.
- Konfigurasi dari environment, divalidasi saat start; service menolak start bila secret kosong.
- Log tanpa isi OTP & nomor lengkap.

---

## Bagian E — Test (ringkas; detail di `08-testing.md`)

- Pest, gaya `it('menolak booking ketika kuota penuh', function () { ... })` — deskripsi test bahasa Indonesia, kode bahasa Inggris.
- Pola Arrange–Act–Assert, satu perilaku per test.
- Factory untuk data; tidak ada ID hardcode.
- Test mengikuti nama requirement: tambahkan ID di deskripsi bila relevan (`it('BOOK-07: ...')`).
- Komponen/hook React diuji dengan Vitest + React Testing Library (`*.test.tsx` di samping komponen) [D-37]: uji perilaku yang terlihat pengguna (teks, peran ARIA, interaksi), bukan detail implementasi.
- **TDD wajib** [D-36]: test ditulis dan dijalankan merah sebelum kode fitur; harapan test diambil dari PRD/dokumen, bukan dari perilaku kode; dilarang mengubah harapan test agar cocok dengan kode (`08-testing.md` §0).
- **Asersi kelas Tailwind [D-385 (2)]:** butir Vitest di atas ("bukan detail implementasi") punya pengecualian sah untuk asersi pada string kelas yang **tertulis** sebagai harapan di `08-testing.md` §3c–§3h dan untuk penjaga token/kit (`08-testing.md` §3a butir 4, 5, 10). Asersi kelas di luar itu tidak otomatis sah; rincian dan saran pembersihannya di `08-testing.md` §3 "Asersi kelas Tailwind" dan OQ-110 (RT-S1). Jenis `Button`/`Badge`/`Alert` bukan lagi alasan membaca kelas: diuji lewat `data-variant`/`data-tone` [D-404].

---

## Bagian F — Alur kerja & review

### F1. Sebelum menulis kode
1. Baca requirement (PRD ID) dan dokumen terkait (`03`, `05`, `11`).
2. Cek apakah sudah ada Action/komponen/hook yang bisa dipakai ulang.
3. Jika ada yang tidak jelas → **tanya user**; jangan mengarang. Jika ingin improve → tulis usulan di decision log dan beri tahu user.

### F2. Sebelum menyatakan selesai (wajib semua lulus)

**Dibagi dua tempat [D-401, keputusan user 5 Des 2026]:** Mac (8 GB) menjadi panas bila menjalankan suite penuh, jadi **di Mac hanya pemeriksaan ringan yang berkaitan dengan perubahan**; **suite penuh hanya di GitHub Actions**. Data terukur dan alasan: `10-decision-log.md` D-401, `08-testing.md` §6.

**1. Di Mac (lokal ringan) — wajib hijau sebelum push:**

```bash
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G
npm run check
npm run types:check

# Pest: hanya test yang berkaitan, serial atau paling banyak --processes=2 [D-401]
php artisan test tests/Feature/Appointments                          # berkas/folder test yang ditambah atau diubah + modul terkait
php artisan test --filter="BOOK-04"                                  # atau lewat --filter
php artisan test --parallel --processes=2 tests/Browser/NamaHalamanTest.php   # Browser: hanya berkas halaman yang disentuh
php artisan test --testsuite=Concurrency                             # hanya bila menyentuh kuota/penomoran; serial, tidak boleh --parallel (D-110)

# Vitest: hanya berkas terkait [D-401]
npm run test -- resources/js/components/ui/button.test.tsx           # [VERIFIKASI] meneruskan path lewat `npm run test --` belum dicoba di tiket D-401 (tidak ada test dijalankan di Mac)

npm --prefix whatsapp-service run typecheck   # bila menyentuh service
npm --prefix whatsapp-service test            # bila menyentuh service
```

Larangan di Mac [D-401]: **tidak** menjalankan suite penuh (`php artisan test` tanpa path/filter, `--parallel` tanpa path, `npm run test` tanpa berkas bila perubahannya kecil), tidak melebihi `--processes=2`, dan tidak membebani CPU dengan beban buatan (mis. `yes > /dev/null`). Test yang gagal hanya di GitHub dicari akarnya (log run, artifact junit dan tangkapan layar, D-400), bukan diperlonggar.

**2. Di GitHub Actions (suite penuh) — wajib hijau sebelum orchestrator merge ke `staging`:** workflow `.github/workflows/tests.yml` menjalankan semua pemeriksaan di atas ditambah suite penuh: Pint, PHPStan, build, `npm run check`, `types:check`, Vitest, typecheck + test WhatsApp (job `cek`); Unit + Feature paralel dan Concurrency serial (job `php`); Browser dibagi tiga shard (job `browser`, D-403); dan satu job penutup `ci`. Struktur dan nama artifact: `02-trd.md` §4 "CI GitHub Actions". Perintah suite penuh yang dijalankan CI (jangan dijalankan di Mac):

```bash
php artisan test --parallel --processes=4 --testsuite=Unit,Feature
php artisan test --testsuite=Concurrency
vendor/bin/pest --parallel --processes=4 --testsuite=Browser --shard=i/3   # Pest langsung, bukan artisan: artisan menyisipkan --runner paratest yang ditolak proses --list-tests milik --shard [D-403]
```

Memori proses test diatur **1G** melalui `<ini name="memory_limit" value="1G"/>` di blok `<php>` pada `phpunit.xml` [D-101, keputusan user 9 Nov 2026], setelah suite penuh dua kali kehabisan batas 128 MB saat memuat aset Browser. Perintah Pest suite penuh **dua** [D-110, keputusan user 10 Nov 2026; menggantikan kalimat D-101 "tetap `php artisan test` tanpa opsi tambahan"]: suite paralel, lalu Concurrency serial terpisah (test-nya memakai database `toothfairy_poli_gigi_testing` persis). Paralel butuh izin MySQL `toothfairy\_poli\_gigi\_testing\_test\_%` dan membuat database `..._test_{1..N}` (cara pakai dan batasan: `08-testing.md` §6). Tidak mengubah `php.ini` global atau kode vendor.

### F3. Checklist review

- [ ] Nama jelas sesuai A3 & glossary; tidak ada singkatan aneh.
- [ ] Tidak ada dead code, debug output, komentar kode lama, import tak terpakai.
- [ ] Tidak ada `catch` kosong / error ditelan.
- [ ] Aturan bisnis hanya di satu tempat; tidak ada magic number.
- [ ] Otorisasi diperiksa di server (Policy) termasuk scope.
- [ ] Data ke frontend lewat Resource; tidak ada field sensitif bocor.
- [ ] Query tanpa N+1; agregasi di SQL.
- [ ] Transaksi + kunci untuk operasi kuota/antrean/penomoran.
- [ ] Test untuk jalur sukses, gagal, dan otorisasi.
- [ ] UI: hanya token (tanpa hex/ukuran mentah), komponen kit dipakai (`Card`, `Label`, `Button`, `ui/table`; tabel daftar = `components/data-table` dengan "Baris per halaman" `DataTablePerPage` di baris atas (`DataTableTopRow`) dan baris bawah paginasi `DataTablePagination`, `ui/pagination` hanya primitifnya [D-285, D-294, D-304, D-331]; §C2), satu tombol utama per layar, status berupa teks, state memuat/kosong/galat ada (`design/04` §10).
- [ ] Daftar berpaginasi/cari memakai `ListPagination`, `ListSearch`, dan keluarga `SearchListRequest` (§B7a); jumlah query tidak tumbuh seiring jumlah baris.
- [ ] UI: dicek di lebar 390/768/1440px tanpa scroll horizontal; fokus keyboard terlihat; label & error terhubung (`design/07` §5).
- [ ] Dokumen proyek diperbarui bila kontrak berubah.

### F4. Commit message

Format: `<tipe>(<modul>): <ringkasan bahasa Indonesia, kalimat perintah>` — tipe `feat`, `fix`, `refactor`, `test`, `docs`, `chore`. Contoh: `feat(booking): tolak pendaftaran ketika kuota sesi penuh`. Satu commit = satu perubahan logis. Commit hanya atas nama user, tanpa `Co-Authored-By` Claude/AI [D-22]. Nama branch: §F5.

### F5. Nama branch [D-35]

Membuat branch boleh; **push branch kerja boleh** [D-401]; push dan merge ke `main` hanya atas izin user.

- Format: `<tipe>/<id-tiket>-<ringkasan-kebab-case>` — tipe sama dengan §F4 (`feat`, `fix`, `refactor`, `test`, `docs`, `chore`).
- Titik pada ID tiket diganti tanda hubung, huruf kecil. Contoh: `feat/t1-5-registrasi-hp` (tiket T1.5). Praktik per 16 Nov 2026: 87 branch T0–T8.4 mengikuti aturan ini; 18 branch T8.6 dan T9.1 memakai titik (mis. `docs/t8.6-seeder-sesi-uji`). Git menerima keduanya dan branch lama tidak diganti nama (riwayat tidak diubah); aturan tanda hubung tetap untuk branch baru.
- Branch tetap: `main`, `staging`, dan `pre-staging` [D-380]. `staging` dibuat dari `main` setelah commit awal T0.2. `pre-staging` 1:1 dengan `staging` (dibuat dari `staging` `452a856`, 3 Des 2026): tempat menggabungkan **beberapa workspace/worktree sekaligus** beserta penyelesaian konfliknya sebelum masuk `staging`, dengan merge `--no-ff` berurutan dan gerbang pemeriksaan per langkah.
- Satu branch per tiket, dibuat dari `staging`.
- Merge branch tiket ke `staging` **boleh langsung**, tanpa izin [D-35]. D-380 hanya mengatur penggabungan beberapa workspace sekaligus; tiket biasa tidak wajib lewat `pre-staging`.
- Alur penggabungan beberapa workspace sekaligus [D-380]: branch fitur/experimental → `pre-staging` (merge `--no-ff` berurutan, gerbang per langkah) → `staging` (`--no-ff`, **hanya atas izin user**) → `main` (hanya atas izin user).
- Alur satu branch kerja menuju `staging` [D-401]: branch kerja di-push → PR ke `staging` → CI GitHub hijau (run dipantau) → orchestrator merge `--no-ff` ke `staging` lalu push `staging`.
- Tetap perlu izin user: push dan merge ke `main`, mengubah riwayat (rebase, force, amend commit yang sudah ada), dan merge `pre-staging` ke `staging`.
