# Arsitektur

| Kunci | Isi |
|---|---|
| Tujuan | Menjelaskan bagaimana sistem tersusun dan berjalan: stack, struktur folder, lapisan request, polling, scheduler, queue, dan aturan lintas bagian. |
| Sumber kebenaran | `bootstrap/app.php`, `routes/*.php`, `routes/console.php`, `config/`, `app/Providers/`, `app/Http/Middleware/`, `app/Jobs/`, `app/Integrations/`, `resources/js/hooks/use-polling.ts`, `docker-compose.staging.yml`, `whatsapp-service/src/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Model data](03-data-model.md), [Keamanan dan privasi](04-security-privacy.md), [Gaya kode](05-code-style.md), [Lingkungan](07-environments.md), [WhatsApp service](domains/12-whatsapp-service/backend.md), [Hal terbuka](09-open-items.md#oq) |

Berkas ini tidak menyalin isi domain. Kontrak endpoint, tabel, dan aturan bisnis ada di `domains/*`; di sini hanya susunan teknis yang dipakai bersama.

## 1. Konteks sistem

### Stack

#### Aktor dan sistem luar

```mermaid
flowchart TB
    Pengguna["Pasien / Asisten / Dokter / Admin / Superadmin (browser)"]
    Perantara["Perantara di depan server (mis. Cloudflare)"]
    subgraph Laravel["Aplikasi Laravel 13 (satu aplikasi di akar repo)"]
        Inertia["Inertia 3 + React 19 (halaman)"]
        Polling["GET /polling/* (JSON)"]
        Http["Controller, FormRequest, Policy, Action"]
        Queue["Queue worker (driver database)"]
        Scheduler["Scheduler"]
    end
    MySQL[("MySQL 8.4: database aplikasi")]
    Disk[("Disk privat storage/app/private/medical")]
    WA["whatsapp-service (Node 24 + Baileys)"]
    WhatsApp(("WhatsApp"))

    Pengguna --> Perantara --> Inertia --> Http
    Perantara --> Polling --> Http
    Http --> MySQL
    Http --> Disk
    Http -->|"dispatch job OTP"| Queue
    Queue -->|"HTTP + HMAC"| WA --> WhatsApp
    Http -->|"cek status, QR, reset (HTTP + HMAC)"| WA
    Scheduler --> Http
```

- Pengguna memakai browser. Tidak ada aplikasi seluler dan tidak ada SPA terpisah: semua halaman dirender lewat Inertia dari aplikasi Laravel yang sama, dan tidak ada route `api/*`.
- Perantara di depan server (mis. Cloudflare) boleh ada. Aturan alamat asli pengunjung di belakang perantara ada di [keamanan §Alamat asli pengunjung](04-security-privacy.md#alamat-asli-pengunjung); rincian server pengembangan tidak dicatat. Konfigurasi `nginx` di repo (`docker/staging/nginx.conf`) belum memuat pengaturan alamat asli.
- `whatsapp-service/` adalah proses Node terpisah. Aplikasi memanggilnya lewat HTTP dengan tanda tangan HMAC. Service tidak menyimpan rekam medis. Menurut aturan yang diputuskan, isi pesan hanya disimpan selama antre lalu dikosongkan saat terkirim atau gagal final ([12-whatsapp-service/spec](domains/12-whatsapp-service/spec.md)). Kontrak endpoint: [12-whatsapp-service/backend](domains/12-whatsapp-service/backend.md).
- Tidak ada WebSocket (tanpa Reverb/Pusher). Pembaruan data langsung memakai polling HTTP ([Polling](#polling)).

#### Tabel pilihan

Versi di kolom kedua adalah batas versi di manifest. Versi persis ada di `composer.lock` dan `package-lock.json`; versi persis service WhatsApp ada di [12-whatsapp-service/backend](domains/12-whatsapp-service/backend.md).

| Bagian | Pilihan | Batas versi (manifest) |
|---|---|---|
| Bahasa backend | PHP | `^8.3` |
| Framework | Laravel | `^13.17` |
| Autentikasi | Laravel Fortify | `^1.37.2` |
| Halaman | Inertia (`inertiajs/inertia-laravel`, `@inertiajs/react`) | `^3.0` |
| Pembuat fungsi route frontend | Laravel Wayfinder (`laravel/wayfinder`, `@laravel/vite-plugin-wayfinder`) | `^0.1.14`, `^0.1.3` |
| UI | React, TypeScript | `^19.2.0`, `^5.7.2` |
| Gaya | Tailwind CSS, komponen kit berbasis Radix UI (`resources/js/components/ui/`) | `^4` |
| Build dan alat frontend | Vite+ (`vite` dialiaskan ke `@voidzero-dev/vite-plus-core`, perintah `vp`) | `1.4.0` |
| Gaya kode otomatis | Laravel Pint, Larastan | `^1.27`, `^3.9` |
| Test | Pest, Pest Browser, test frontend lewat `vp test` | `^5.3`, `^5.2` |
| Database | MySQL (Docker `toothfairy-mysql`) | 8.4 |
| Role dan izin | `spatie/laravel-permission` | `^8.5` |
| Catatan aktivitas | `spatie/laravel-activitylog` | `^5.1` |
| Lampiran medis | `spatie/laravel-medialibrary` | `^11.23` |
| Ekspor laporan | `maatwebsite/excel`, `barryvdh/laravel-dompdf` | `^4.0`, `^3.1` |
| Data Table | `@tanstack/react-table` | `^9.3.1` |
| Animasi keadaan kosong tabel | `lottie-react` | `^3.1.2` |
| Pemilih tanggal | `react-day-picker`, `@radix-ui/react-popover` | `^10.0.2`, `^1.3.1` |
| Tab bergaris | `@radix-ui/react-tabs` | `^1.2.1` |
| Drag kalender dan mode urut | `@dnd-kit/core`, `@dnd-kit/sortable`, `@dnd-kit/utilities` | `^6.3.1`, `^10.0.0`, `^3.2.2` |
| Toast | `sonner` | `^2.0.0` |
| Font | `@fontsource-variable/plus-jakarta-sans` (di-host sendiri) | `^5.3.0` |
| Service WhatsApp | Node 24, `@whiskeysockets/baileys`, `qrcode` | `engines.node >=24`, `7.0.1`, `1.5.4` (tepat, tanpa `^`) |

Aturan paket:

- Paket baru hanya boleh ditambah bila ada keputusan tertulis. Pasang satu per satu, jalankan test, dan bila tidak kompatibel berhenti; jangan memakai `--ignore-platform-reqs`. Larangan ini juga ada di `AGENTS.md` di akar repo.
- Manifest memuat paket di luar tabel di atas: `laravel/tinker`, `laravel/sail`, `laravel/pail`, `laravel/pao`, `laravel/chisel` (terpasang tetapi tidak dipakai), dan di npm `tw-animate-css`, `concurrently`, `@rolldown/plugin-babel`, `babel-plugin-react-compiler`. Pencopotan paket yang tidak dipakai adalah pekerjaan kode terpisah (tercatat di [09-open-items](09-open-items.md#oq)).
- TypeScript tidak dinaikkan melewati versi yang dibawa kit (`^5.7.2`).
- Paket npm penyambung MySQL untuk service WhatsApp sudah disetujui. Nama persisnya `[VERIFIKASI saat tiket]` dan wajib dicatat di tabel ini sebelum dipasang.
- Data Table memakai TanStack untuk tabel daftar. Pola, pengecualian, dan konfigurasi per daftar ada di [design/04-components/04-data-table](design/04-components/04-data-table.md).
- Token font, token warna, dan komponen toast tidak didefinisikan di sini: lihat [design/02-design-tokens](design/02-design-tokens.md) dan [design/04-components/05-overlays-feedback](design/04-components/05-overlays-feedback.md).

#### Perilaku bawaan aplikasi

`App\Providers\AppServiceProvider::configureDefaults()` mengatur:

- `Date::use(CarbonImmutable::class)`: semua tanggal tidak dapat diubah di tempat.
- `Model::preventLazyLoading(! app()->isProduction())`: lazy loading dilarang di semua lingkungan selain production. Staging ikut mendeteksi lazy loading. Pola test bukti tanpa N+1 (bandingkan jumlah query halaman kecil dan penuh) ada di [06-testing](06-testing.md); contoh test per domain ada di `tests.md` domain.
- `DB::prohibitDestructiveCommands(app()->isProduction())`: perintah destruktif database dilarang di production.
- `Password::defaults(Password::min(8))`: aturan sandi ada di [keamanan §Auth](04-security-privacy.md#auth).

#### WhatsApp: keadaan sekarang dan aturan yang diputuskan

Keadaan sekarang di kode:

- Service memegang satu sesi WhatsApp (satu folder `storage/auth`, satu socket).
- Idempotensi `request_id` disimpan di memori proses dan hilang saat service restart.
- Service memiliki empat rute (`POST /internal/messages/send-otp`, `GET /internal/health`, `GET /internal/pairing-qr`, `POST /internal/pairing/reset`). Tidak ada endpoint pemberitahuan.
- Pengiriman OTP dan coba ulang dikendalikan sisi Laravel oleh `App\Jobs\SendPasswordResetOtp` (antrean `otp`, 3 percobaan, jeda 10 dan 30 detik); lihat [Queue](#queue).
- Pemberitahuan perubahan pendaftaran hanya lewat kanal `database` (lonceng website).

Aturan yang diputuskan dan belum diikuti aplikasi (pekerjaan kode terpisah):

- Satu program Node memegang banyak sesi: nomor utama aplikasi (OTP) dan satu nomor per cabang (pemberitahuan).
- Service memiliki antrean dan database sendiri (database terpisah di server MySQL yang sama). Idempotensi `request_id` disimpan di database, ada jeda antarpesan per nomor, OTP didahulukan, dan service melapor ke Laravel lewat callback ber-HMAC.
- Coba ulang OTP pindah ke service: langsung, lalu +5 detik, lalu +15 detik. Retry di Job Laravel tidak menjadi aturan.
- Nama database, variabel env, dan paket penyambung MySQL `[VERIFIKASI saat tiket]`. Kebutuhan memori banyak sesi `[VERIFIKASI]` dengan pengukuran.

Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](09-open-items.md#oq). Rancangan dan kontrak endpoint ada di [12-whatsapp-service/spec](domains/12-whatsapp-service/spec.md) dan [backend](domains/12-whatsapp-service/backend.md). Alur OTP dari sisi pasien: [01-auth-account/spec](domains/01-auth-account/spec.md).

## 2. Blok bangunan

### Struktur folder

#### Akar repo

| Folder / berkas | Isi |
|---|---|
| `app/`, `bootstrap/`, `config/`, `database/`, `lang/`, `public/`, `resources/`, `routes/`, `storage/`, `tests/` | Aplikasi Laravel (satu aplikasi di akar repo). |
| `whatsapp-service/` | Service Node.js + Baileys (`src/`, `test/`, `Dockerfile`). |
| `docker/mysql/init/` | SQL inisialisasi container MySQL (database test). |
| `docker/staging/` | Berkas image dan server Docker staging (`app.Dockerfile`, `entrypoint.sh`, `nginx.conf`, `php.ini`). |
| `docker-compose.yml` | Hanya MySQL untuk pengembangan lokal. |
| `docker-compose.staging.yml` | Grup staging (app, web, queue, scheduler, whatsapp, MySQL). Lihat [07-environments](07-environments.md). |
| `project_doc/`, `reference/` | Dokumen proyek dan bahan referensi (bukan kode aplikasi). |
| `.env`, `.env.staging` | Konfigurasi lingkungan, tidak di-commit. Contoh: `.env.example`, `.env.staging.example`. |

#### Backend Laravel (`app/`)

| Folder | Isi | Contoh kelas |
|---|---|---|
| `Actions/` | Satu aksi bisnis per kelas (method `handle()`), dikelompokkan per topik. | `Appointments/CreateOnlineAppointment`, `Queue/CallNextAppointment`, `Schedules/GenerateSessions`, `Patients/RegisterPatientAccount`, `Assistants/CompleteAssignmentOnboarding`, `MedicalRecords/SaveMedicalRecord`, `Periodontal/SavePeriodontalTooth`, `MedicalFiles/UploadMedicalFile`, `Otp/RequestPasswordResetOtp`, `Auth/ChangePassword`, `Consents/PublishConsentText`, `Reports/BuildOperationalReport`, `Notifications/MarkNotificationAsRead`, `Numbering/ReserveNextNumber`, `Admin/CleanAuditLogs`, `Audit/ResolveActivityBranchIds`, `Fortify/CreateNewUser` |
| `Casts/` | Cast atribut model. | `ToothSurfaceCast` |
| `Concerns/` | Aturan validasi yang dipakai bersama oleh FormRequest dan action. | `PasswordValidationRules`, `ProfileValidationRules`, `ManualResetIssueRules` |
| `Console/Commands/` | Command Artisan. | `GenerateSessionsCommand`, `MarkLateAppointmentsCommand`, `CancelUndecidedAppointmentsCommand`, `CreateSuperadminCommand`, `WhatsappSetupCommand` |
| `Enums/` | Enum backed string. Definisi nilai dan label dimiliki spec domain pemilik. | `AppointmentStatus`, `SessionState`, `ConsentType`, `WhatsappConnectionState` |
| `Exceptions/` | Exception bisnis. | `AppointmentCapacityExceeded` |
| `Exports/` | Eksportir laporan (maatwebsite). | `OperationalReportExport` |
| `Http/Controllers/` | Controller per area: `Auth/`, `Patient/`, `Staff/`, `Admin/`, `Polling/`, `Settings/`, ditambah `HomeController`, `PublicScheduleController`, `NotificationController`, `MedicalFileDownloadController`. | `Staff/QueueController`, `Polling/SessionSummaryController` |
| `Http/Middleware/` | Gerbang dan pembantu request. | `EnsurePasswordIsChanged`, `EnsureConsentIsCurrent`, `EnsureAssignmentOnboardingIsComplete`, `KeepFlashDataOnPolling`, `HandleInertiaRequests` |
| `Http/Requests/` | Satu FormRequest per aksi tulis atau daftar, per area: `Patient/`, `Staff/`, `Admin/`, `Auth/`, `Settings/` (profil, sandi, nomor HP), `Concerns/`. Kelas pencarian daftar di akar: `SearchListRequest`, `PatientSearchListRequest`, `PublicScheduleRequest`; `Admin/PagedSearchListRequest`. | `Settings/ProfileUpdateRequest`, `Staff/ReportIndexRequest` |
| `Http/Resources/` | API Resource untuk semua data yang dikirim ke frontend (whitelist kolom). | `SessionSummaryResource`, `StaffPatientResource`, `NotificationResource` |
| `Integrations/` | Klien HTTP ke service luar. | `WhatsappServiceClient`, `WhatsappSendResult`, `WhatsappServiceStatus`, `WhatsappAccount`, `WhatsappServiceUnavailable` |
| `Jobs/` | Job queue. Saat ini satu: `SendPasswordResetOtp`. | `SendPasswordResetOtp` |
| `Models/` | Model Eloquent (relasi, cast, scope). | `User`, `Patient`, `Appointment`, `AppointmentSession`, `Visit` |
| `Notifications/` | Notifikasi in-app (kanal `database`). Daftar: [09-notifications](domains/09-notifications/backend.md). | `AppointmentApproved`, `SessionChanged` |
| `Policies/` | Policy per model. Aturan: [keamanan §Otorisasi berlapis](04-security-privacy.md#otorisasi-berlapis). | `AppointmentPolicy`, `VisitPolicy`, `MedicalFilePolicy` |
| `Providers/` | Penyedia layanan: `AppServiceProvider` (limiter `polling`, perilaku bawaan, `DevCommands`, kebijakan lampiran medis, gerbang Admin tanpa cabang) dan `FortifyServiceProvider` (tampilan auth, limiter `login`, `otp-request`, `manual-reset-code`, `settings-password`, `temporary-password`, `assistant-invite-accept`). | `AppServiceProvider`, `FortifyServiceProvider` |
| `Support/` | Kelas pembantu murni tanpa efek ke HTTP: waktu, nomor HP, daftar, dashboard, antrean, audit. | `ClinicClock`, `PhoneNumber`, `ListPagination`, `ListSearch`, `ListSort`, `StaffQueueData`, `StaffDashboardData`, `AssistantCalendarData`, `TemporaryPassword`, `WhatsappStatusData`, `Audit/LogActivityWithBranches`, `Audit/BranchAuditScope` |

Pembagian tugas per kelas dan nama kelas per domain ada di bagian `backend.md` tiap domain ("Path kode"). Daftar di atas adalah peta folder, bukan daftar lengkap kelas.

#### Route

| Berkas | Cakupan | Awalan dan nama |
|---|---|---|
| `routes/web.php` | Rute publik (`/`, `/jadwal`), tamu (lupa sandi), rute login (persetujuan, ganti sandi sementara, beranda, booking dan portal pasien, notifikasi, unduh berkas). Memuat (`require`) empat berkas di bawah. | tanpa awalan |
| `routes/settings.php` | Pengaturan akun sendiri (`settings/profile`, `settings/phone`, `settings/security`, `settings/password`). | `profile.*`, `phone.*`, `security.*`, `user-password.update` |
| `routes/staff.php` | Rute petugas. Grup `auth`. | `/staff`, `staff.*` |
| `routes/admin.php` | Rute admin. Grup `auth`. | `/admin`, `admin.*` |
| `routes/polling.php` | Empat GET JSON. Middleware grup `KeepFlashDataOnPolling` dan `throttle:polling`. | `/polling`, `polling.*` |
| `routes/console.php` | Jadwal scheduler ([Scheduler](#scheduler)) dan command `inspire` bawaan kit. | - |

`bootstrap/app.php` hanya mendaftarkan `web`, `commands` (`routes/console.php`), dan health check `/up`. Daftar route per domain ada di `backend.md` tiap domain.

#### Frontend (`resources/js/`)

| Folder | Isi |
|---|---|
| `app.tsx` | Titik masuk Inertia: judul tab `"{judul} · {nama klinik}"` dengan nama dari prop bersama `name`, pemilih kerangka, `Toaster`, `TooltipProvider`. |
| `pages/` | Halaman Inertia. Nama halaman = path berkas, mengikuti pohon: `auth/`, `patient/`, `public/`, `settings/`, `staff/`, `admin/`, `errors/`, dan `dashboard.tsx`. |
| `layouts/` | Kerangka halaman: `app/` (petugas), `auth/`, `patient/`, `settings/`, `public-layout`. `resolve-layout.ts` memilih kerangka dari awalan nama halaman: `auth/` memakai kerangka auth, `patient/` kerangka pasien, `public/` kerangka publik, `settings/` kerangka petugas atau pasien (menurut peran) ditambah kerangka pengaturan, lainnya kerangka petugas. |
| `components/` | Komponen per fitur (`appointments/`, `assistant-calendar/`, `booking/`, `data-table/`, `live/`, `notifications/`, `odontogram/`, `queue/`, dan lain-lain) dan kit `ui/`. Aturan komponen: [design/04-components](design/04-components/README.md). |
| `hooks/` | Hook bersama, termasuk `use-polling.ts` dan `use-flash-toast.ts`. |
| `lib/` | Pembantu murni (format tanggal, nomor HP, ukuran berkas, dan lain-lain). |
| `types/` | Tipe bersama (`auth`, `navigation`, `ui`, `assistant-calendar`). |
| `actions/`, `routes/`, `wayfinder/` | Keluaran generator Wayfinder; tidak di git (diabaikan `.gitignore`). Jangan diedit. |

Gaya kode frontend ada di [05-code-style](05-code-style.md); aturan kerangka dan navigasi di [design/03-layout-navigation](design/03-layout-navigation.md).

#### Props bersama Inertia

`App\Http\Middleware\HandleInertiaRequests::share()` mengirim ke semua halaman:

| Prop | Isi | Catatan |
|---|---|---|
| `name` | `config('app.name')` | Nama klinik di judul tab. |
| `clinicTimezone` | `config('clinic.timezone')` (`Asia/Jakarta`) | Zona klinik; lihat [Zona waktu](#zona-waktu). |
| `auth.user` | `UserResource` (termasuk role dan izin efektif) atau `null` | Dimuat lazy lewat closure. |
| `notifications` | Maksimal `clinic.notification_panel_limit` (20) notifikasi terbaru milik pengguna | `Inertia::optional`: tidak dievaluasi pada pemuatan biasa, hanya bila diminta lewat partial reload. |
| `pendingApprovalsCount` | Jumlah pendaftaran menunggu persetujuan dalam lingkup | `0` bila tidak punya izin `appointments.manage`. |
| `pendingDelegationRequestsCount` | Jumlah permintaan delegasi edit menunggu dokter | `0` bila tidak berhak membuat delegasi. |
| `pendingMedicalChangeRequestsCount` | Jumlah permintaan perubahan medis menunggu | `0` bila tidak berhak meninjau. |
| `sidebarOpen` | Dari cookie `sidebar_state` | Cookie ini satu-satunya yang tidak dienkripsi (`encryptCookies(except: ['sidebar_state'])`). |

Flash tidak dibagikan sebagai prop; lihat [Alur request](#alur-request). Prop yang dipakai menu dan penjaga tampilan diperiksa ulang di server; menyembunyikan menu bukan satu-satunya proteksi. Isi menu per peran: [design/03-layout-navigation](design/03-layout-navigation.md).

### Lapisan route→request→action→model→resource→page
<a id="lapisan"></a>

Pola backend: Controller → FormRequest → Policy → Action. Tidak ada lapisan Repository atau Service generik. Bila satu Action membutuhkan langkah Action lain, Action itu di-inject lewat constructor.

| Bagian | Tanggung jawab | Tidak boleh |
|---|---|---|
| React (halaman/komponen) | Menampilkan data, form, polling, state UI | Menghitung kuota atau aturan bisnis sendiri; menyembunyikan tombol sebagai satu-satunya proteksi |
| Route | Memasang middleware dan penjaga `can:` per route | Berisi logika |
| Controller | Menerima request, memanggil Action, mengembalikan halaman Inertia, redirect, atau JSON | Logika bisnis, query kompleks |
| FormRequest | Validasi input dan `authorize()` sederhana | Menulis ke database |
| Policy | Izin per model: permission Spatie ditambah lingkup dokter/cabang/pasien | Mengubah data |
| Action | Satu aksi bisnis, satu method publik `handle()`, transaksi dan kunci | Memakai `request()`/`auth()` global, mengembalikan response HTTP |
| Model | Relasi, cast, scope query, helper kecil yang murni | Logika lintas banyak model, HTTP |
| Resource | Whitelist kolom untuk semua data yang dikirim ke frontend; model Eloquent tidak pernah dikirim langsung ke `Inertia::render` | Menambah kolom di luar whitelist |
| Job / Command | Pekerjaan asinkron atau terjadwal; memanggil Action | Menggandakan logika Action |
| whatsapp-service | Mengirim pesan WhatsApp dan mengelola koneksi/QR | Menyimpan rekam medis, atau menyimpan isi pesan setelah terkirim atau gagal final |

Aturan Action (gaya kode lengkap: [05-code-style](05-code-style.md)): tidak memanggil `request()`/`auth()`, memakai transaksi dan baca ulang model setelah kunci, efek ke luar (notifikasi) lewat `DB::afterCommit`, event antrean lewat `RecordAppointmentEvent`. Transaksi dan kunci: [03-data-model §Transaksi & locking](03-data-model.md#5-transaksi--locking).

Daftar berpaginasi memakai pembantu bersama di `app/Support/`:

- `ListPagination`: kunci query `per_page`; pilihan `10, 20, 25, 30, 40, 50`; bawaan `10`. Nilai di luar pilihan jatuh ke `10`; hanya nilai yang bukan bilangan bulat ditolak. Halaman dengan beberapa daftar memberi kunci sendiri per daftar (mis. `schedules_per_page`). `PER_PAGE_OPTIONS` harus selalu sama dengan `PAGE_SIZE_OPTIONS` di frontend.
- `ListSearch` untuk kata cari dan `ListSort` untuk urutan (kunci `sort` dan `direction`).
- Perilaku tabel di UI (kontrol baris per halaman, pencarian, paginasi): [design/04-components/04-data-table](design/04-components/04-data-table.md).

## 3. Skenario runtime

### Alur request

```mermaid
sequenceDiagram
    participant UI as Halaman React
    participant R as Route + middleware
    participant C as Controller
    participant FR as FormRequest
    participant P as Policy
    participant A as Action
    participant DB as MySQL
    UI->>R: POST (Inertia useForm / Wayfinder)
    R->>C: lolos middleware dan can:
    C->>FR: validasi + authorize()
    FR->>P: Gate / can()
    P-->>FR: boleh / 403
    FR-->>C: data tervalidasi
    C->>A: handle(data tervalidasi, aktor)
    A->>DB: transaksi + lockForUpdate bila perlu
    A-->>C: model hasil
    C-->>UI: redirect + flash / Inertia::render(Resource)
```

Aturan:

1. **Middleware grup `web`.** `bootstrap/app.php` menambahkan ke grup `web` (berlaku untuk semua route, termasuk publik dan polling): `EnsurePasswordIsChanged`, `EnsureConsentIsCurrent`, `EnsureAssignmentOnboardingIsComplete`, `HandleInertiaRequests`, `AddLinkHeadersForPreloadedAssets`. Letak, urutan, dan perilaku tiga gerbang dijelaskan di [Aturan lintas bagian](#gerbang-middleware).
2. **Validasi dan galat bisnis.** Pelanggaran aturan bisnis yang bisa diperbaiki pengguna (kuota penuh, sudah terdaftar, lewat batas waktu) dilempar sebagai `ValidationException::withMessages([...])`. Hasilnya HTTP 422 dan pesan tampil di dekat field lewat Inertia. Aturan 403 (tanpa izin atau peran) dan 404 (di luar lingkup): [keamanan §Otorisasi berlapis](04-security-privacy.md#otorisasi-berlapis). Konflik versi perubahan klinis menjadi status permintaan, bukan galat HTTP: [06-clinical-records/spec](domains/06-clinical-records/spec.md). Pesan galat booking: [04-booking/backend](domains/04-booking/backend.md).
3. **Data ke frontend** hanya lewat API Resource (whitelist kolom). Model Eloquent tidak pernah dikirim langsung ke `Inertia::render`.
4. **Flash toast.** Hasil aksi ditampilkan lewat `Inertia::flash('toast', ['type' => ..., 'message' => ..., 'description' => ...])` diikuti redirect. `type` bernilai `success`, `info`, `warning`, atau `error`; `description` opsional. Flash menempel pada satu respons Inertia berikutnya, dikirim di `page.flash` (bukan `page.props`), dan tidak masuk riwayat browser; karena itu `HandleInertiaRequests` tidak membagikannya. Frontend menerimanya lewat event router `flash` di hook `resources/js/hooks/use-flash-toast.ts` (tipe `FlashToast` di `resources/js/types/ui.ts`). Test memakai `assertInertia(fn ($page) => $page->hasFlash('toast', [...]))`; contoh: `tests/Feature/Ui/FlashToastTest.php`. Aturan tampilan toast: [design/04-components/05-overlays-feedback](design/04-components/05-overlays-feedback.md).
5. **Polling tidak menghabiskan flash.** Grup route polling memakai middleware `KeepFlashDataOnPolling` yang memanggil `session()->reflash()` sebelum request diproses. Tanpa itu, tick polling yang diproses di antara POST aksi dan GET redirect-nya akan memakai flash (galat 422, toast) sebelum halaman tujuan menerimanya. Berlaku juga untuk respons 403, 404, dan 429 polling. Setiap `Inertia::flash` harus diikuti redirect. Pola test: [05-queue/tests](domains/05-queue/tests.md).
6. **Halaman galat.** `bootstrap/app.php` memasang `Inertia::handleExceptionsUsing`:
   - Permintaan halaman dengan status 403, 404, 419, 500, atau 503 dirender sebagai halaman Inertia `errors/show` dengan kode HTTP yang sama, props hanya `status`, `title`, `message`, ditambah data bersama middleware. Teks dari `lang/id/errors.php` (teks baku: [design/05-ux-writing](design/05-ux-writing.md)). Tidak ada pesan exception, nama model, atau ID yang dikirim; kalimat 404 sama untuk route yang tidak ada dan data di luar lingkup.
   - Tidak berubah: respons JSON (`shouldRenderJsonWhen`: path `api/*` atau permintaan yang mengharapkan JSON), status lain (401, 405, 429, dan seterusnya, tetap halaman bawaan Laravel), dan exception tak tertangani (bukan `HttpExceptionInterface`) saat `APP_DEBUG=true` (halaman debug Laravel).
   - Mode pemeliharaan (503) memakai halaman yang sama.
   - Kerangka halaman galat: `components/error-frame.tsx` memakai kerangka petugas bila ada `auth.user`, selain itu kerangka publik. Alamat yang tidak punya route tidak melewati grup `web` (tanpa sesi), sehingga pengguna yang login diperlakukan sebagai tamu di sana (kerangka publik). Tombol "Kembali ke Beranda" mengarah ke `/`, yang mengalihkan sesuai peran (`HomeController`).
   - Tidak ada `Route::fallback`.
7. **Halaman pertama menurut peran** dipilih di `/` (`HomeController`: tamu ke login, pengguna login ke `dashboard` yang mengalihkan menurut peran). Isi per peran: [01-product](01-product.md) dan [04-booking/spec](domains/04-booking/spec.md).
8. **Judul tab** dibentuk di `app.tsx` dari judul halaman dan prop bersama `name`.

Rujukan untuk alamat asli pengunjung (limiter berbasis IP): [keamanan §Alamat asli pengunjung](04-security-privacy.md#alamat-asli-pengunjung) dan [§Ancaman](04-security-privacy.md#ancaman).

### Polling

Polling dipakai untuk antrean, sisa kuota, status pendaftaran sendiri, dan jumlah notifikasi. Semua data yang di-poll memakai sesi web dan route di `routes/polling.php` (awalan `/polling`, bukan `/api`, karena memakai sesi web, bukan token).

| Route (GET) | Nama | Interval | Siapa | Gerbang |
|---|---|---|---|---|
| `/polling/sessions/{session}/summary` | `polling.sessions.summary` | 2 dtk | Publik (tanpa login) dan semua peran | Tanpa `auth`; hanya angka, tanpa data pasien; dibatasi `throttle:polling` |
| `/polling/my-appointments/{appointment}` | `polling.my-appointments.show` | 2 dtk | Pemilik akun | `auth`, `can('view', 'appointment')` |
| `/polling/staff/sessions/{session}/queue` | `polling.staff.sessions.queue` | 2 dtk | Petugas dalam lingkup | `auth`, `can('viewQueue', Appointment::class)` |
| `/polling/notifications/unread-count` | `polling.notifications.unread-count` | 10 dtk | Pengguna login | `auth` |

Aturan:

- **Ringkasan sesi publik adalah satu-satunya polling tanpa login.** Semua polling lain wajib login. Ringkasan publik hanya boleh membaca: tanpa mutasi, hanya angka dan waktu sesi, tanpa identitas pasien, dibatasi jumlah permintaannya. Kontrak JSON tiap endpoint (field, bentuk, kode HTTP) ada di [05-queue/backend](domains/05-queue/backend.md) dan [09-notifications/backend](domains/09-notifications/backend.md#1-route); aturan kuota dan status di [03-schedule-sessions/backend](domains/03-schedule-sessions/backend.md) dan [04-booking/backend](domains/04-booking/backend.md).
- **Keadaan sekarang untuk ringkasan publik:** `SessionSummaryController::show` masih memanggil `MarkLateAppointments` sebelum menghitung ringkasan, sehingga permintaan tanpa login dapat mengubah pendaftaran `registered` menjadi `late` dan menaikkan `queue_version`. Penandaan Terlambat seharusnya hanya dilakukan scheduler tiap menit dan halaman berlogin (antrean petugas, status pasien). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](09-open-items.md#oq).
- **Limiter `polling`** didaftarkan di `AppServiceProvider`: `config('clinic.polling_requests_per_minute')` = 120 per menit. Kunci pembatas: `user:{id}` bila login (satu bucket untuk semua endpoint polling lintas IP dan sesi), `ip:{IP}` untuk tamu. Respons berlebih 429 dengan `Retry-After`. Halaman jadwal publik dengan lebih dari 4 kartu sesi dapat melewati batas per IP dan menampilkan angka basi; ini keterbatasan yang diketahui.
- **Gerbang global tetap berlaku.** Pengguna login yang masih harus mengganti sandi, menyetujui teks, atau menyelesaikan onboarding menerima pengalihan 302 dari polling juga. Hook membaca ini sebagai sesi berakhir.
- **Bukan polling JSON:** kalender asisten memuat ulang halaman lewat `router.reload` Inertia (`only: ['calendar', 'pendingApprovalsReminderCount']`) tiap 10 detik, dijeda saat ada panel yang menyimpan, dan tidak memuat saat tab tersembunyi (`resources/js/components/assistant-calendar/use-calendar-reload.ts`). Rincian: [08-assistant-calendar/ui](domains/08-assistant-calendar/ui.md).

Pemasangan di halaman:

| Halaman / komponen | Endpoint | Yang ter-poll |
|---|---|---|
| `pages/staff/queue/show.tsx` | `polling.staff.sessions.queue` (sesi terpilih) | Header, kartu angka, tabel antrean (`initialData` = props halaman) |
| `components/appointments/queue-today-card.tsx` (beranda pasien, detail pendaftaran) | `polling.my-appointments.show` | Kartu "Antrean hari ini" |
| `components/booking/live-session-card.tsx` (jadwal publik) dan `useSessionSummary` di `pages/patient/booking/create.tsx` | `polling.sessions.summary` | Sisa kuota kartu sesi |
| `components/notifications/notification-bell.tsx` | `polling.notifications.unread-count` | Angka belum dibaca di lonceng |

Hook `usePolling<T>(url, intervalMs, options?)` di `resources/js/hooks/use-polling.ts` mengembalikan `{ data, isStale, lastUpdatedAt, error, refresh }`:

- Konstanta yang diekspor: `POLLING_INTERVAL_FAST_MS = 2000` dan `POLLING_INTERVAL_SLOW_MS = 10000`. Halaman memakai konstanta, bukan angka.
- Opsi `enabled` (bawaan `true`; `false` = tanpa fetch dan tanpa timer) dan `initialData` (props Inertia, langsung menjadi `data` dan pembanding versi). `initialData` yang isinya berubah diadopsi bila versinya tidak lebih lama. Bila `url` berganti, state direset dan request lama dibatalkan. `refresh()` melakukan fetch sekarang (mengabaikan jeda 429 dan status sesi berakhir; tidak melakukan apa pun bila request masih berjalan).
- **Versi.** Pembaca bawaan membaca `queue_version` tingkat atas (ringkasan, status saya) lalu `session.queue_version` (antrean petugas). Respons dengan versi lebih kecil dari data yang tampil diabaikan seluruhnya. Respons tanpa versi (jumlah notifikasi) selalu diterima.
- **HTTP.** `fetch` GET dengan `Accept: application/json`, `X-Requested-With: XMLHttpRequest`, `credentials: 'same-origin'`, `cache: 'no-store'`, `redirect: 'manual'`, dan `AbortController`. `redirect: 'manual'` agar pengalihan gerbang 302 tidak diikuti dan halaman HTML tidak diunduh tiap interval.
- **Penjadwalan.** Fetch pertama langsung saat mount, lalu `setInterval` dengan penjaga: tidak ada request baru selama request yang berjalan belum selesai. Saat tab tersembunyi interval berhenti; saat terlihat lagi fetch sekali segera. Tab yang sudah tersembunyi saat mount tidak fetch sampai terlihat. Timer, listener `visibilitychange`, dan request berjalan dibersihkan saat unmount atau saat `url`/`enabled` berubah.
- **Dihitung gagal:** fetch ditolak (jaringan), status bukan 2xx, badan bukan JSON, dan 429. Pada 429 tick berikutnya ditunda sampai `Retry-After` (detik; tanpa header = interval biasa).
- **Sesi berakhir:** status 401, 419, atau `opaqueredirect` langsung menandai basi pada kejadian pertama dan menghentikan polling otomatis. `refresh()` mencoba sekali lagi dan bila berhasil polling berlanjut.
- **`isStale`** bernilai `true` bila gagal 2 kali berturut-turut, data lebih tua dari 3 kali interval, atau sesi berakhir. Data lama tetap ada di `data`.
- Hook hanya mengubah state; tidak memindah fokus atau scroll.
- Setelah aksi pengguna sendiri, halaman memakai data dari respons Inertia tanpa menunggu polling, dan meneruskannya sebagai `initialData` agar polling tidak menimpanya. Data `initialData` harus berbentuk sama dengan respons endpoint.
- Tanda "terakhir diperbarui" dan keadaan basi ditampilkan komponen `FreshnessIndicator` (`components/live/freshness-indicator.tsx`); aturan tampilannya di [design/04-components/02-cards-alerts-badges](design/04-components/02-cards-alerts-badges.md) dan teksnya di [design/05-ux-writing](design/05-ux-writing.md).
- Aturan: `usePolling` hanya untuk data dari server. Jam lokal kalender dicatat di [08-assistant-calendar/ui](domains/08-assistant-calendar/ui.md).

### Scheduler

Jadwal didefinisikan di `routes/console.php`. Tugas tanpa `->timezone()` mengikuti zona aplikasi (UTC; lihat [Zona waktu](#zona-waktu)).

| Command | Jadwal | Fungsi | Pemilik rincian |
|---|---|---|---|
| `GenerateSessionsCommand` | harian 01.00 (UTC = 08.00 WIB) | Menerbitkan sesi dari jadwal praktik sampai batas 12 bulan; hanya menambah sesi, aman diulang | [03-schedule-sessions/backend](domains/03-schedule-sessions/backend.md) |
| `CancelUndecidedAppointmentsCommand` | tiap menit | Membatalkan pendaftaran `pending_approval` pada sesi yang sudah selesai | [04-booking/backend](domains/04-booking/backend.md) |
| `MarkLateAppointmentsCommand` | tiap menit | Mengubah `registered` menjadi `late` setelah batas terlambat; dokter tanpa toleransi (`late_after_minutes` kosong) tidak dievaluasi | [05-queue/backend](domains/05-queue/backend.md) |
| `activitylog:clean --force` | harian 03.00 zona klinik (`Asia/Jakarta`) | Menghapus catatan aktivitas lama sesuai masa simpan; log medis tidak pernah dihapus | [keamanan §Kelompok dan masa simpan](04-security-privacy.md#kelompok-dan-masa-simpan) |

- Ada tiga hal yang berlaku bersama: command idempoten, command memanggil Action (tidak menggandakan logika), dan perubahan status oleh sistem dicatat sebagai event dengan aktor kosong.
- Penandaan Terlambat tiap menit berjalan terpisah dari halaman berlogin (antrean petugas dan status pasien) yang juga mengevaluasinya. Angka toleransi tidak ditetapkan di dokumen ini. Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](09-open-items.md#oq).
- Lokal: `php artisan dev` menjalankan scheduler lewat `DevCommands::artisan('schedule:work', 'scheduler')` di `AppServiceProvider::boot()`. Staging: service `scheduler` di `docker-compose.staging.yml` menjalankan `php artisan schedule:work`. Cara menjalankan: [07-environments](07-environments.md).
- Masa simpan catatan aktivitas per kelompok dan jadwal pembersihan: [keamanan §Kelompok dan masa simpan](04-security-privacy.md#kelompok-dan-masa-simpan). Keadaan sekarang kode memakai satu batas 365 hari (`config/activitylog.php`) dan mengecualikan dua kelompok medis (`CleanAuditLogs::RETAINED_LOG_NAMES`); aturan per kelompok yang diputuskan belum diikuti aplikasi dan menjadi pekerjaan kode terpisah tercatat di [09-open-items](09-open-items.md#oq). Jadwal 03.00 tidak berubah.

### Queue

- Driver antrean: `QUEUE_CONNECTION` (bawaan `database`; tabel `jobs`, `job_batches`, `failed_jobs`: [03-data-model §Aturan DB umum](03-data-model.md#1-aturan-db-umum)). Antrean yang dipakai: `otp` (dibaca lebih dulu) dan `default`.
- Satu-satunya job saat ini adalah `App\Jobs\SendPasswordResetOtp` (`#[Queue('otp')]`). Notifikasi in-app memakai kanal `database` dan dikirim langsung lewat `notify()` setelah commit (`DB::afterCommit`), tidak lewat queue.
- Proses queue:
  - Lokal: `php artisan dev` menjalankan `queue:listen --queue=otp,default --tries=1 --timeout=0` lewat `DevCommands::artisan(...)` di `AppServiceProvider::boot()`. Nama proses `queue` menimpa proses bawaan framework.
  - Staging: service `queue` menjalankan `php artisan queue:work --queue=otp,default`.

Alur OTP lupa sandi, tingkat atas (keadaan sekarang):

1. `RequestPasswordResetOtp` mengecek status service WhatsApp secara sinkron (`WhatsappServiceClient::health()`). Bila tidak tersambung, pengguna menerima pesan gangguan dan tidak ada job.
2. Untuk nomor terdaftar dan aktif, Action membuat tantangan OTP (hash kode, masa berlaku) dan men-dispatch `SendPasswordResetOtp` dengan `request_id` baru. Hash dibuat juga untuk nomor tidak terdaftar agar waktu respons tidak membedakan.
3. Job memanggil `WhatsappServiceClient::sendOtp` (HTTP + HMAC) dan menulis satu baris `whatsapp_delivery_attempts` per percobaan. Kegagalan sementara (`disconnected`, `send_failed`, `send_timeout`, atau koneksi gagal) di-release dengan jeda 10 lalu 30 detik, maksimal 3 percobaan. Job berhenti bila tantangan tidak lagi `pending` atau sudah kedaluwarsa. Kode OTP hanya ada di payload job terenkripsi (`ShouldBeEncrypted`).
4. Kegagalan setelah cek awal tidak diberitahukan ke pasien; hanya tercatat di `whatsapp_delivery_attempts`.

Aturan yang diputuskan dan belum diikuti aplikasi (pekerjaan kode terpisah): hasil kirim nyata ditampilkan ke pasien dengan respons seragam untuk nomor terdaftar dan tidak terdaftar; coba ulang berpindah ke service (langsung, +5, +15 detik); jeda kirim ulang bertahap 30, 60, 120 detik. Rincian: [01-auth-account/spec](domains/01-auth-account/spec.md) dan [12-whatsapp-service/spec](domains/12-whatsapp-service/spec.md). Aplikasi belum mengikuti aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](09-open-items.md#oq).

## 4. Aturan lintas bagian

### Zona waktu

Tiga sumber zona dipakai, masing-masing untuk satu kegunaan:

| Zona | Sumber | Dipakai untuk |
|---|---|---|
| Zona aplikasi: `UTC` | `config/app.php` baris 68 (`'timezone' => 'UTC'`, ditetapkan langsung) | Penyimpanan semua waktu di database; tugas terjadwal tanpa `->timezone()` (mis. generator sesi 01.00 UTC = 08.00 WIB); `now('UTC')` di Action dan polling. |
| Zona cabang | `branches.timezone` (bawaan `Asia/Jakarta`) | Tanggal dan jam sesi (jam jadwal dibaca sebagai jam lokal cabang lalu dikonversi ke UTC lewat `ClinicClock`); tampilan jam untuk pasien dan petugas; nomor referensi pendaftaran `BK-YYYYMMDD-NNNN` (tanggal menurut zona cabang sesi). |
| Zona klinik | `config('clinic.timezone')` = `Asia/Jakarta`, dikirim ke frontend sebagai prop `clinicTimezone` | Pembersihan catatan aktivitas pukul 03.00; tahun nomor rekam medis (`RM-YYYY-NNNNN`); cadangan zona kalender asisten bila zona cabang tidak tersedia. |

- `APP_TIMEZONE` tidak dipakai. Nama variabel itu tidak ada di `.env.example` maupun `.env.staging.example`; menambahkannya tidak mengubah zona aplikasi.
- Konversi zona cabang dan UTC dipusatkan di `App\Support\ClinicClock` (`toBranchTimezone`, `toUtc`, `isSessionRunning`, `isSessionFinished`, `lateDeadline`). Kode lain tidak menghitung zona sendiri.
- Aturan penyimpanan waktu di database: [03-data-model §Aturan DB umum](03-data-model.md#1-aturan-db-umum).

### Level log per lingkungan

| Lingkungan | `LOG_LEVEL` yang ditetapkan |
|---|---|
| local | `debug` |
| staging | `info` |
| production | `info` |

- Cara memeriksa: lihat nilai `LOG_LEVEL` di konfigurasi server; picu satu galat uji dan pastikan muncul di log, serta pastikan pesan tingkat `debug` tidak muncul.
- Aplikasi tidak menulis log sendiri (tidak ada pemanggilan `Log::` atau `logger()` di `app/`). Audit disimpan di database (tabel `activity_log`) dan tidak dipengaruhi level log.
- Nilai `LOG_LEVEL` di `config/logging.php` bawaan `debug` bila variabel tidak diisi. Contoh `.env.example` dan `.env.staging.example` masih berisi `debug`; menyelaraskannya dengan tabel di atas adalah pekerjaan kode terpisah tercatat di [09-open-items](09-open-items.md#oq).
- Nilai `.env` tidak pernah ditulis di dokumen; hanya nama variabel.
- Larangan data sensitif di log (OTP, sandi, isi pesan): [keamanan §Privasi](04-security-privacy.md#privasi).

### Gerbang middleware
<a id="gerbang-middleware"></a>

Tiga pemeriksaan ditambahkan ke grup `web` di `bootstrap/app.php`, sehingga dijalankan untuk setiap route (termasuk route publik dan polling), bukan hanya grup `auth`:

| Urutan | Middleware | Perilaku |
|---|---|---|
| 1 | `EnsurePasswordIsChanged` | Pengguna dengan `must_change_password` hanya boleh membuka `temporary-password.edit`, `temporary-password.update`, `consent.edit`, `consent.store`, dan `logout`; lainnya dialihkan ke halaman ganti sandi sementara. Pengguna yang tidak wajib ganti sandi dan membuka halaman itu dialihkan ke `dashboard`. |
| 2 | `EnsureConsentIsCurrent` | Pengguna login yang belum menyetujui teks persetujuan aktif dialihkan ke `consent.edit`. Dikecualikan: `consent.*`, `temporary-password.*`, `logout`. |
| 3 | `EnsureAssignmentOnboardingIsComplete` | Hanya untuk pengguna dengan role asisten (tanpa role dokter atau Superadmin): bila penugasan masih menunggu konfigurasi atau tidak ada penugasan aktif, GET/HEAD dialihkan ke halaman onboarding dan metode lain dijawab 403. Dikecualikan: route onboarding, terima undangan, `temporary-password.*`, `consent.*`, `logout`. |

- Ketiganya melewatkan tamu (`$request->user()` kosong). Untuk pengguna login, gerbang juga berlaku di route publik dan polling yang tidak memakai `auth`; bila route memakai `auth`, `auth` berjalan lebih dulu.
- Urutan prioritas: `appendToPriorityList` memasang `EnsurePasswordIsChanged` setelah `AuthenticatesRequests` (middleware `auth`), `EnsureConsentIsCurrent` setelah `EnsurePasswordIsChanged`, dan `EnsureAssignmentOnboardingIsComplete` setelah `EnsureConsentIsCurrent`. Jadi bila sebuah route memakai `auth`, `auth` berjalan lebih dulu, lalu ketiga gerbang itu dengan urutan 1, 2, 3.
- Pengecualian ditulis dengan nama route eksplisit, tanpa wildcard. Route baru yang harus tetap terbuka bagi pengguna yang diwajibkan ganti sandi atau setuju harus ditambahkan ke daftar pengecualian yang sesuai.
- Gerbang ketiga memanggil `Inertia::flash` ulang bila ada flash yang akan hilang, karena berjalan sebelum middleware Inertia.
- Aturan akses (izin, lingkup, Policy) bukan bagian dari tiga gerbang ini: [keamanan §Otorisasi berlapis](04-security-privacy.md#otorisasi-berlapis). Perilaku onboarding asisten: [02-access-organization/spec](domains/02-access-organization/spec.md).

### Penanganan galat umum

- Rancangan umum: tanpa izin atau peran = 403; data yang tidak berhak diketahui keberadaannya = 404; pelanggaran aturan bisnis yang bisa diperbaiki = 422 di dekat field. Aturan dan alasannya dimiliki [keamanan §Otorisasi berlapis](04-security-privacy.md#otorisasi-berlapis).
- Halaman galat 403, 404, 419, 500, 503 dirender oleh `errors/show` ([Alur request](#alur-request) butir 6).
- Respons JSON tidak memakai halaman galat; polling membaca status HTTP langsung ([Polling](#polling)).

## 5. Keputusan & alasan

Format: `D-xx — alasan`. "Alasan tidak tertulis" berarti sumber keputusan tidak menyebut alasan.

**Struktur dan lapisan**

- D-05 — Laravel di akar repo bersama `whatsapp-service/`, dokumen, referensi, dan Docker Compose; alasan tidak tertulis.
- DL-03 — Controller → FormRequest → Policy → Action tanpa Repository atau Service generik, untuk menghindari kompleksitas dan memudahkan membaca kode.
- DL-21 — Route dipecah per area (`web.php`, `staff.php`, `admin.php`, `polling.php`) dan Controller per area Patient, Staff, Admin, Polling, agar mudah dinavigasi.
- DL-32 — Data ke frontend wajib lewat API Resource (whitelist) agar kolom sensitif seperti `internal_note` tidak bocor.
- D-36 (butir 6g) — Angka aturan bisnis dipusatkan di `config/clinic.php`; alasan tidak tertulis.
- D-06 — MySQL 8.4 LTS di Docker (container `toothfairy-mysql`); alasan tidak tertulis. Pilihan test: D-04 (Pest) dan D-07 (Pest Browser untuk E2E); alasan tidak tertulis. D-37 menambah alat test komponen frontend (Vitest dengan React Testing Library, dijalankan lewat `vp test`); alasan tidak tertulis.
- PRD §8.1 — Arsitektur memakai Inertia, Laravel Queue, dan Scheduler (bukan SPA terpisah); alasan tidak tertulis.

**Stack dan paket**

- DL-29 — TypeScript mengikuti versi kit (`^5.7.2`), tidak naik ke TS 7, untuk menjaga kompatibilitas tooling kit.
- D-265 — Delapan daftar awal memakai Data Table TanStack; alasan tidak tertulis. D-285 memperluasnya menjadi pola bersama untuk tabel daftar (pengecualian Laporan dan Keluarga ada di [design/04-components/04-data-table](design/04-components/04-data-table.md)); alasan tidak tertulis.
- D-286 — Paginasi manual bawaan TanStack, parameter `per_page`, pilihan `10/20/25/30/40/50` dengan bawaan 10; alasan tidak tertulis.
- D-287 — Pencarian mengirim kata kunci setelah 300 ms, Enter mengirim segera, tombol Cari dihapus; alasan tidak tertulis.
- D-293 — Pemilih tanggal memakai `react-day-picker` dan `@radix-ui/react-popover`; alasan tidak tertulis.
- D-316 dan D-381 — Drag kalender memakai `@dnd-kit/core` 6.3.1; `@dnd-kit/sortable` 10.0.0 dan `@dnd-kit/utilities` 3.2.2 disahkan untuk mode Atur urutan; alasan tidak tertulis.
- DL-46 — Plus Jakarta Sans di-host sendiri lewat Fontsource (geometris, mudah dibaca, tanpa permintaan ke pihak ketiga).
- DL-48 — Toast Sonner: empat jenis, paling banyak tiga, kanan atas, tombol tutup, galat persisten; memenuhi permintaan toast lebih jelas tanpa paket tambahan.
- DL-40 — Lazy loading dicegah di non-produksi dan `CarbonImmutable` jadi bawaan, untuk mendeteksi N+1 sejak dini dan mencegah mutasi waktu tak sengaja.
- D-394 — Staging masih mengizinkan pengisian ulang database demo dan mengaktifkan deteksi lazy loading; alasan tidak tertulis.
- D-396 — Baileys dipatok tepat pada 7.0.1, karena versi WhatsApp Web bawaan pada versi Baileys yang lebih rendah terlalu tua dan menyebabkan penolakan 405.
- D-195 — Service WhatsApp: `package.json` bernama `toothfairy-whatsapp-service`, `private`, `type: module`, `engines.node >=24`, skrip `start` memakai `node --env-file-if-exists=.env src/server.ts` (tanpa `dotenv`); TypeScript dijalankan lewat type stripping Node dengan impor relatif berekstensi; alasan tidak tertulis.
- DL-22 — Service TypeScript berjalan langsung di Node 24 dan memakai `node:http`, tanpa build dan framework tambahan.
- D-36 (butir 6f) — Service memakai tipe Node untuk pengembangan dan `qrcode` untuk gambar QR pairing; alasan tidak tertulis.
- D-483 — Paket npm penyambung MySQL untuk service WhatsApp disetujui (nama persis `[VERIFIKASI saat tiket]`, wajib dicatat di tabel paket sebelum dipasang); user memilih memberi service database sendiri.

**Polling dan flash**

- DL-33 — Polling memakai route web `/polling` dengan 120 permintaan per menit per pengguna, karena awalan `/api` lazim dipakai untuk API token stateless.
- DL-43 — Jadwal dan sisa kuota boleh dilihat tanpa login lewat ringkasan sesi publik (tanpa data pasien), agar calon pasien melihat ketersediaan sebelum login.
- D-452 — Ringkasan sesi publik hanya membaca; Terlambat ditandai scheduler tiap menit dan halaman berlogin. Alasan: GET anonim tidak boleh menulis data dan tiap permintaan tamu tidak boleh menahan kunci sesi yang dipakai petugas.
- D-155 (butir 3) — Limiter `polling` satu bucket bersama untuk semua endpoint dan sesi: `user:{id}` untuk login, `ip:{IP}` untuk tamu; alasan tidak tertulis.
- D-157 (butir 1) — Bentuk hook `usePolling` seperti di bagian Polling, dengan dua konstanta interval; alasan tidak tertulis.
- D-157 (butir 2) — Tanpa opsi `getVersion`: pembaca versi bawaan `queue_version` lalu `session.queue_version`; respons berversi lebih kecil diabaikan.
- D-157 (butir 3) — `fetch` memakai `redirect: 'manual'` agar pengalihan gerbang tidak diikuti dan HTML tidak diunduh tiap interval; header dan opsi lain alasan tidak tertulis.
- D-157 (butir 4) — Dihitung gagal: jaringan, non-2xx, bukan JSON, 429 (tick ditunda sampai `Retry-After`); alasan tidak tertulis.
- D-157 (butir 5) — `setInterval` dengan penjaga request berjalan dan `visibilitychange` (berhenti saat tab tersembunyi, fetch sekali saat terlihat); alasan tidak tertulis.
- D-157 (butir 6) — Teks tampilan keadaan polling mengikuti dokumen desain ([design/05-ux-writing](design/05-ux-writing.md)); alasan tidak tertulis.
- D-157 (butir 7) — `FreshnessIndicator` menurunkan keadaan dari `lastUpdatedAt` dan `isStale` tanpa `isLoading`; alasan tidak tertulis.
- D-159 (butir 1) — Prop `notifications` memakai `Inertia::optional(callable)` (inertia-laravel 3.7.0, `OptionalProp implements IgnoreFirstLoad`), bukan closure biasa atau defer, agar tidak dievaluasi pada pemuatan biasa.
- D-160 (butir 4) — Angka lonceng dari polling 10 detik ditambah flash `unread_count` lewat callback per-visit `onFlash` (tanpa `router.on` global); alasan tidak tertulis.
- D-166 — `KeepFlashDataOnPolling` melindungi flash galat dan toast sampai redirect selesai, karena tick polling dapat memakai flash lebih awal sehingga Inertia menganggap aksi yang gagal berhasil.
- D-316 (butir 7) — Reload kalender dijeda selama drag atau dialog terkait terbuka; alasan tidak tertulis.
- D-245 — Halaman galat Inertia berbahasa Indonesia untuk 403, 404, 419, 500, 503; hanya status, judul, kalimat yang dikirim (netral, tanpa detail teknis); alasan tidak tertulis.
- D-444 — Aturan umum 403 untuk tanpa izin dan 404 untuk di luar lingkup (mengikuti pola Policy dan praktik OWASP); aplikasi tidak diubah.

**Scheduler dan queue**

- DL-56 — Scheduler didaftarkan lewat `DevCommands::artisan('schedule:work', 'scheduler')` di `AppServiceProvider::boot()`, karena proses `artisan dev` tidak selesai sehingga penambahan perintah sesudahnya tidak cocok.
- DL-56 — Antrean `otp` dibaca lebih awal dari `default` pada proses queue lokal dan staging, agar OTP tidak menunggu pekerjaan lain; nama proses `queue` menimpa proses bawaan framework.
- D-478 — Coba ulang OTP berpindah ke service (langsung, +5, +15 detik); jeda kirim ulang bertahap 30, 60, 120 detik; alasan: hasil kirim nyata harus tampil ke pasien dengan respons seragam.
- D-483 — Service WhatsApp memiliki antrean dan database sendiri, idempotensi `request_id` di database, jeda per nomor, OTP didahulukan, callback HMAC ke Laravel; keputusan user ("pilih nomor 2 dan bisa buat database baru"). Retry OTP bukan aturan Job Laravel.
- D-481 — Satu program Node banyak sesi: nomor utama aplikasi (OTP) dan nomor per cabang (pemberitahuan); permintaan user agar tiap cabang dapat mengatur nomornya sendiri.
- D-453 — Pemberitahuan WhatsApp untuk perubahan pendaftaran (disetujui, ditolak, dipindah, dibatalkan, Tidak Hadir); permintaan user agar semua perubahan status pendaftaran sampai ke WhatsApp pasien. Rincian di [09-notifications/spec](domains/09-notifications/spec.md).
- D-488 — Toleransi terlambat tidak diberi angka tetap; user meminta sesi diskusi terpisah karena kondisi lapangan sangat bervariasi.

**Zona waktu, log, dan gerbang**

- D-469 — Tiga sumber zona waktu ditulis dan UTC ditetapkan langsung di `config/app.php` (`APP_TIMEZONE` tidak dipakai); peta folder backend dilengkapi dengan contoh kelas; letak dan urutan prioritas tiga gerbang middleware ditulis; semua keputusan user untuk menghindari salah tafsir saat menambah cabang atau route.
- D-417 dan D-427 — Level log: local `debug`, staging `info`, production `info` (user memilih production lebih rinci dari usulan `warning`), beserta cara memeriksanya.
- D-472 — Setiap server di belakang perantara wajib mengambil alamat asli pengunjung dari perantara tepercaya, agar pembatas berbasis IP tidak menghitung alamat perantara; nginx di repo belum memuatnya dan rincian server pengembangan tidak dicatat.
- D-392 dan D-394 — Perilaku staging mengikuti [07-environments](07-environments.md); tidak diulang di sini.

## 6. Hal terbuka

- OQ-15 — Kontrak API final (versi paket sudah terkunci di manifest): [09-open-items](09-open-items.md#oq).
- Menunggu hasil sesi diskusi keterlambatan (toleransi Terlambat dan efek domino): [09-open-items](09-open-items.md#oq). OQ baru: Keterlambatan dan efek domino.
- OQ baru: Risiko sesi driver database pada permintaan paralel (baca-ubah-tulis sesi antar permintaan bersamaan; pemeriksaan di pekerjaan terpisah): [09-open-items](09-open-items.md#oq).
- Pekerjaan kode terpisah yang menyentuh berkas ini (tercatat di [09-open-items](09-open-items.md#oq)): ringkasan publik hanya membaca; `LOG_LEVEL` contoh `.env`; service WhatsApp banyak sesi, database dan antrean sendiri, coba ulang OTP di service, pemberitahuan WhatsApp; masa simpan catatan aktivitas per kelompok; pencopotan paket tak terpakai.
- `[VERIFIKASI saat tiket]`: nama paket npm penyambung MySQL service, nama database dan variabel env service, dan kebutuhan memori banyak sesi WhatsApp.
