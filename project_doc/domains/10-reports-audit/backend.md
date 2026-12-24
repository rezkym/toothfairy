# 10-reports-audit — Backend

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: route, request, Action, otorisasi, props, scheduler, dan kode galat apa yang membentuk laporan operasional, ekspor, audit log, dan pembersihannya. |
| Sumber kebenaran | `routes/staff.php`, `routes/admin.php`, `routes/console.php`, `app/Http/Controllers/Staff/ReportController.php`, `app/Http/Controllers/Admin/AuditLogController.php`, `app/Actions/Reports/`, `app/Actions/Audit/`, `app/Actions/Admin/ListAuditLogs.php`, `app/Actions/Admin/CleanAuditLogs.php`, `app/Support/Audit/`, `app/Http/Resources/AuditLogResource.php`, `config/activitylog.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) · [data.md](data.md) · [ui.md](ui.md) · [tests.md](tests.md) · [04-security-privacy.md](../../04-security-privacy.md) §Otorisasi berlapis, §Audit · [02-architecture.md](../../02-architecture.md) §Scheduler · [11-admin-settings/backend.md](../11-admin-settings/backend.md) |

Tanda: **Disetujui, belum di kode** = keputusan user sudah ada, kode belum diubah (pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md#pekerjaan-kode-terpisah)).

## 1. Route

Tidak ada route JSON atau polling. Semua route berupa halaman Inertia (GET) atau unduhan berkas (GET). Tidak ada route tulis di domain ini.

| Nama | Metode | URL | Middleware | Controller |
|---|---|---|---|---|
| `staff.reports.index` | GET | `/staff/reports` | `auth` (grup `routes/staff.php:42`); izin `reports.view` diperiksa `ReportIndexRequest::authorize()` | `ReportController@index` (`routes/staff.php:97`) |
| `staff.reports.export` | GET | `/staff/reports/export` | `auth`; izin `reports.view` dan `reports.export` diperiksa `ReportExportRequest::authorize()` | `ReportController@export` (`routes/staff.php:98`) |
| `admin.audit-log.index` | GET | `/admin/audit-log` | `auth` (grup `routes/admin.php:22`); ability `view-audit-log` (`AuditLogPolicy`, D-584) dipanggil `IndexAuditLogRequest::authorize()` | `AuditLogController@index` (`routes/admin.php:68`) |

- Tidak memakai middleware `can:` pada route-nya; pemeriksaan izin ada di FormRequest (§2).
- Ekspor memakai GET: respons berupa berkas (`attachment`), tautan unduh biasa, bukan kunjungan Inertia. Tidak ada tabel `export_jobs` dan tidak ada antrean ekspor.
- Halaman audit log baca-saja: satu route GET; metode lain (ubah, hapus) tidak terdaftar sehingga 405; tidak ada route detail berparameter (detail diambil dari baris daftar).
- Route pengaturan masa simpan audit (`PATCH admin/settings/audit-retention`) milik [11-admin-settings/backend.md](../11-admin-settings/backend.md) §2.B; halaman audit log tetap baca-saja.
- Daftar WhatsApp untuk audit aksi: route sambung ulang, hubungkan, dan hapus sesi sudah di kode, begitu juga "Kirim sekarang" dan "Kirim ulang" (`admin.whatsapp.queue.send-now`, `admin.whatsapp.queue.resend`); semuanya milik [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md); domain ini hanya mencatat auditnya (spec.md §4.6).

## 2. FormRequest

### 2.1 `ReportIndexRequest` (`app/Http/Requests/Staff/ReportIndexRequest.php`)

| Kunci query | Aturan | Catatan |
|---|---|---|
| `period` | `nullable`, `in:day,week,month` (`:23,36`) | Tanpa `period` dan tanpa tanggal: `week` (`:86–90`) |
| `date_from` | `nullable`, `required_with:date_to`, `date_format:Y-m-d` (`:37`) | |
| `date_to` | `nullable`, `required_with:date_from`, `date_format:Y-m-d`, `after_or_equal:date_from` (`:38`) | Maksimum 366 hari kalender inklusif (`:25,107–117`); lebih dari itu → 422 pada `date_to` dengan pesan `validation.before_or_equal` dan batas tanggal mulai + 365 hari |
| `doctor_id`, `branch_id` | `nullable`, `integer` (`:39`) | Lingkup diperiksa setelah validasi (§7) |
| `status` | `nullable`, `Rule::enum(AppointmentStatus)` (`:40`) | Sembilan nilai; enum milik [04-booking/spec.md](../04-booking/spec.md) §6 |
| `source` | `nullable`, `Rule::enum(AppointmentSource)` (`:41`) | |

- `filters()` (`:68–80`) mengembalikan `period`, `date_from`, `date_to`, `branch_id`, `doctor_id`, `status`, `source`. Jika `date_from` terisi, rentang manual dipakai persis dan `period` hanya ikut terbawa; jika tidak, rentang dihitung dari `period` menurut tanggal zona klinik (`periodRange`, `:94–105`): `day` = hari ini; `week` = Senin–Minggu minggu ini; `month` = tanggal 1 sampai akhir bulan.
- Nama atribut galat (`attributes()`, `:46–50`): periode, tanggal mulai, tanggal akhir, dokter, cabang, status, sumber.

### 2.2 `ReportExportRequest` (`app/Http/Requests/Staff/ReportExportRequest.php`)

- Turunan `ReportIndexRequest`: aturan, validasi lingkup, dan `filters()` sama.
- `authorize()`: `reports.view` **dan** `reports.export` (`:15–18`).
- Tambahan `format`: `required`, `in:pdf,xlsx,csv` (`:23`, nilai dari `ExportOperationalReport::FORMATS`). `exportFormat()` memetakan ke `pdf`/`xlsx`/`csv`.

### 2.3 `IndexAuditLogRequest` (`app/Http/Requests/Admin/IndexAuditLogRequest.php`)

| Kunci query | Aturan |
|---|---|
| `log_name` | `nullable`, `in:` daftar `allowedLogNames()` (kelompok yang boleh dilihat pemirsa, §4.2); nilai lain → 422 |
| `causer` | `nullable`, `string`, `max:100` |
| `date_from`, `date_to` | pasangan wajib (`required_with`), `date_format:Y-m-d`, `after_or_equal`; tanpa batas panjang rentang |
| `page` | `nullable`, `integer`, `min:1` |
| `per_page` | `nullable`, `integer` (`ListPagination::rules()`); nilai di luar pilihan `10, 20, 25, 30, 40, 50` jatuh ke 10 tanpa galat (`app/Support/ListPagination.php:17,28–39`) |
| `sort`, `direction` | `sort` ∈ `time`, `causer`; `direction` ∈ `asc`, `desc` (`ListSort::rules()`); nilai lain → 422 |

- Urutan bawaan (tanpa `sort`): `created_at` menurun lalu `id` menurun (`:54–56`). Dengan `sort`, urutan bawaan menjadi pemutus seri.
- `causer` pada urut = nama akun pelaku lewat subquery; catatan tanpa pelaku (tamu) kosong: paling awal saat menaik, paling akhir saat menurun (`:44–52`).
- Nama atribut galat: `lang/id/audit-log.php:26–32` (jenis log, pengguna, tanggal mulai, tanggal akhir, halaman).

## 3. Action

| Action | Berkas | Tugas |
|---|---|---|
| `BuildOperationalReport` | `app/Actions/Reports/BuildOperationalReport.php` | `handle(array $filters, User $actor)`: `Gate::forUser($actor)->authorize('reports.view')`, lalu menghitung seluruh angka dengan SQL agregat (satu sumber untuk layar dan ekspor). Definisi metrik: [spec.md](spec.md) §4.1 |
| `ExportOperationalReport` | `app/Actions/Reports/ExportOperationalReport.php` | `handle($filters, $format, $actor)`: otorisasi `reports.export`, memanggil `BuildOperationalReport`, membuat isi berkas, menulis satu log `reports` dalam transaksi, mengembalikan isi berkas |
| `ListAuditLogs` | `app/Actions/Admin/ListAuditLogs.php` | `handle($filters, ListSort $sort, $validated, ?User $viewer)`: kueri `Activity` dengan lingkup pemirsa, filter `log_name`/`causer`/rentang, urut, paginasi, dan pemuatan pelaku sekali per halaman |
| `CleanAuditLogs` | `app/Actions/Admin/CleanAuditLogs.php` | Subkelas `CleanActivityLogAction` paket; dipasang lewat `config/activitylog.php:18`. Lihat §6 |
| `LogActivityWithBranches` | `app/Support/Audit/LogActivityWithBranches.php` | Penulis log (`config/activitylog.php:17`); menulis baris penghubung cabang dan praktik. Lihat [data.md](data.md) §2–§3 |
| `ResolveActivityBranchIds` | `app/Actions/Audit/ResolveActivityBranchIds.php` | Penentu cabang satu catatan; satu sumber aturan untuk penulisan dan isi ulang |
| `ResolveActivityPracticePairs` | `app/Actions/Audit/ResolveActivityPracticePairs.php` | Penentu pasangan (dokter, cabang) satu catatan |
| `BackfillActivityLogBranches`, `BackfillActivityLogPractices` | `app/Actions/Audit/` | Isi ulang catatan lama; dipanggil migrasi `2026_11_18_100100` dan `2026_11_19_100100`; idempoten, per batch 500 (`BATCH` di kedua kelas), tidak menghapus apa pun |

### 3.1 `BuildOperationalReport`

- Urutan kerja (`:41–64`): izin → rentang UTC dari zona klinik (`:44–46`) → kueri pendaftaran terfilter (`:70–79`) → kunjungan selesai (`:169–173`) → angka.
- Kueri pendaftaran: `Appointment::operableBy($actor, 'reports.view')` digabung `appointment_sessions` (`:72–74`); filter `branch_id`/`doctor_id` ke kolom sesi, `status`/`source` ke kolom pendaftaran (`:75–78`).
- Tujuh angka: `registered`, `completed`, `cancelled`, `ever_late`, `no_show` dari satu kueri agregat (`:90–95`); `new_patients` dan `returning_patients` dari `patientCounts` (`:179–192`). `ever_late` memakai subkueri `EXISTS` pada `appointment_events.to_status = 'late'` dan tetap seperti itu.
- `practice_time` (`practiceTime`, [spec.md](spec.md) §4.1): satu kueri agregat atas pendaftaran terfilter yang digabung `INNER JOIN visits ON visits.appointment_id = appointments.id` (`visits.appointment_id` unik, jadi baris tidak berlipat). `average_exam_minutes` = `AVG(CASE WHEN appointments.status = ? AND visits.finished_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, visits.started_at, visits.finished_at) END)` dengan status terikat sebagai parameter, dibagi `SECONDS_PER_MINUTE` (60) dan dibulatkan setengah ke atas menjadi `int`, `null` bila tidak ada kunjungan selesai. `after_hours_exams` = `COUNT(CASE WHEN visits.started_at > appointment_sessions.ends_at THEN 1 END)` untuk status apa pun. Hasil: `practice_time` tepat sesudah `counts`, bentuk `ReportPracticeTime` `{average_exam_minutes: int|null, after_hours_exams: int}`; tidak ada pembulatan di layar atau ekspor.
- `session_delays` (`sessionDelays`, [spec.md](spec.md) §4.1): satu kueri agregat atas riwayat jadwal mundur milik domain 03 (`session_delay_histories`, [03-schedule-sessions/data.md](../03-schedule-sessions/data.md)). Subkueri `SessionDelayHistory` dikelompokkan per `appointment_session_id` dengan `MAX(new_minutes)` (`whereNotNull('new_minutes')`, jadi baris hapus tanpa angka tidak ikut) dan dibatasi `whereIn('appointment_session_id', <pendaftaran terfilter>.select('appointments.appointment_session_id'))`, sehingga rentang tanggal sesi, filter cabang, dokter, status, sumber, dan lingkup `operableBy` sama dengan angka lain. Kueri luar (`fromSub`) menghitung `COUNT(*)` dan `AVG(largest_minutes)`; rata-rata dibulatkan setengah ke atas menjadi `int` oleh pembantu `roundHalfUp` yang sama dengan rata-rata lama pemeriksaan, `null` bila tidak ada sesi bertanda. Hasil: `session_delays` tepat sesudah `practice_time`, bentuk `ReportSessionDelays` `{marked_sessions: int, average_minutes: int|null}`. Kolom alasan, catatan, pelaku, dan `applied_to_following_sessions` tidak dibaca; Resource tidak punya kunci untuknya.
- `status_counts`: sembilan slot menurut `AppointmentStatus::cases()` dengan label dari server (`:152–163`).
- `visits_by_doctor`, `visits_by_branch`: `COUNT(*)` kunjungan selesai per dokter atau cabang, urut jumlah menurun lalu ID (`:198–218`).
- `top_treatments` dan `free_text_treatment_visits` (aturan hitung: [spec.md](spec.md) §4.1): hanya bila `$actor->mayViewClinicalRecords()` (`:49,60–61`), selain itu `[]` dan `0` tanpa menjalankan querynya. Keduanya berangkat dari `clinicalRecords` (`clinicallyViewableBy` digabung `medical_records`; `:265–269`). `topTreatments` satu query (`:227–243`): pilihan berlaku (`medical_record_treatments.superseded_at` kosong) digabung `treatments`, dikelompokkan per `treatments.name` dengan `MIN(treatments.id)` dan `COUNT(DISTINCT visit_id)`, lalu digabung kembali ke `treatments` untuk nama yang ditampilkan; batas `TOP_TREATMENTS_LIMIT = 10` (`:33`). `freeTextTreatmentVisits` satu `COUNT` (`:250–258`): rekam medis tanpa pilihan berlaku yang `treatment`-nya masih berisi sesudah `REGEXP_REPLACE` memangkas spasi tepi. Bentuk baris tetap `{treatment, visit_count}`.
- Tidak ada penulisan data; metode baca-saja. Jumlah query tetap saat data bertambah (sembilan `SELECT` agregat; [tests.md](tests.md) §3).
- Jenis hasil bertipe: `@phpstan-type ReportFilters`, `ReportCounts`, `ReportPracticeTime`, `ReportSessionDelays`, `ReportResult`.

### 3.2 `ExportOperationalReport`

- `FORMATS = ['pdf', 'xlsx', 'csv']` (`:26`).
- Urutan (`:35–61`): otorisasi → `BuildOperationalReport` → waktu pembuatan zona klinik (`translatedFormat('l, j F Y H.i T')`) → `OperationalReportExport` → render → log → kembalikan isi.
- Render: PDF `Pdf::loadView('pdf.operational-report', ...)->setPaper('a4')` (dompdf, `barryvdh/laravel-dompdf`); XLSX dan CSV `Excel::raw` (`maatwebsite/excel`).
- Log ditulis **setelah** berkas jadi, dalam `DB::transaction` (`:54–58`): gagal render = tidak ada log palsu; gagal tulis log = permintaan gagal tanpa berkas. Properti log: `filters`, `format`, `includes_treatments` (`:55–57`), tanpa subjek dan tanpa isi laporan.
- Bagian Ringkasan berkas ekspor memuat sebelas baris: tujuh kartu, dua angka waktu praktik, lalu dua angka jadwal mundur, semuanya dengan angka yang sama dengan layar. "Rata-rata lama pemeriksaan" berteks `":count menit"` (`lang/id/reports.php` `minutes`; menit dengan pemisah ribuan titik, mis. "1.234 menit") atau "—" (`empty_value`) bila `null`; "Diperiksa setelah jam praktik" bilangan bulat; "Sesi jadwal mundur" bilangan bulat dan "Rata-rata jadwal mundur" berteks `":count menit"` atau "—" bila `null` (satu pembantu `minutesText` untuk kedua teks menit). Bagian Ringkasan membawa penanda `numeric` agar nilai teks seperti "24 menit" dan "—" juga rata kanan di PDF (kelas `number`).
- `OperationalReportExport` (`app/Exports/OperationalReportExport.php`): satu sumber `sections()` untuk ketiga format; bagian Filter, Ringkasan, Kunjungan per dokter, Kunjungan per cabang, dan Tindakan terbanyak (hanya bila `can_view_treatments`; `:35–53`). Bagian Tindakan terbanyak memuat baris tindakan, lalu baris "Ditulis bebas" (`lang/id/reports.php` `free_text_treatments`) bila `free_text_treatment_visits` lebih dari nol; "Tidak ada data" hanya bila keduanya kosong.
  - Tabel datar kolom Bagian, Keterangan, Nilai (`headings()`, `:56–59`).
  - CSV berpemisah `;` dengan BOM UTF-8 (`getCsvSettings()`, `:75–79`).
  - `WithStrictNullComparison` agar angka 0 tertulis "0" (`:23`).
  - Teks yang diawali `=`, `+`, `-`, `@`, tab, atau CR diberi awalan `'` agar tidak dibaca Excel sebagai rumus (`safe()`, `:141–144`).
- Tampilan PDF: `resources/views/pdf/operational-report.blade.php`; teks dari `lang/id/reports.php`. Warna dan ukuran cetak: kontrak cetak netral di [design/02-design-tokens-khusus.md](../../design/02-design-tokens-khusus.md) §15 Kontrak cetak PDF.

### 3.3 `ListAuditLogs`

- Kueri (`:30–37`): lingkup pemirsa `AuditLogViewerScope::for($viewer)->constrain($query)` lebih dulu; lalu `log_name`; `causer` = `LIKE` pada nama akun dengan `ListSearch::pattern` (`%` dan `_` literal; catatan tanpa pelaku tidak ikut); rentang tanggal = awal hari kalender zona klinik inklusif sampai awal hari sesudah tanggal akhir eksklusif (`startOfClinicDay`, `:47–50`). Semua digabung AND.
- Paginasi server `paginate(ListPagination::perPage(...))->withQueryString()` (`:39`).
- `attachCausers` (`:53–62`): pelaku dimuat sekali per halaman (hanya `id` dan `name`); subjek tidak dimuat (`:18`).

### 3.4 Pembersihan (`CleanAuditLogs`)

- **Keadaan kode sekarang:** `execute($maxAgeInDays, $logName)` menghapus per kelompok. `RETAINED_LOG_NAMES` (= `AuditRetention::LOCKED`: `medical-records`, `medical-files`, `medical-edit-rights`, `system-settings`) tidak pernah dihapus. Tiap kelompok yang dapat diatur (`AuditRetention::CONFIGURABLE`, dua belas) dihapus bila `created_at` lebih tua dari N × 365 hari menurut masa simpannya di baris `system_settings` `audit_retention` (kelompok atau baris tak ada = 1 tahun; `null` = Selamanya, tidak dihapus). `$maxAgeInDays` (`--days` atau `clean_after_days = 365` di `config/activitylog.php`) hanya berlaku untuk `log_name` kosong atau tak dikenal (`NULL` ikut). Argumen `log` membatasi ke satu kelompok dengan aturan yang sama. Keluaran perintah bawaan menyebut jumlah total yang dihapus.
- Bentuk simpan, daftar kelompok, dan simpan masa simpan: [spec.md](spec.md) §4.4 "Keadaan kode sekarang"; pembaca peta ada di `app/Support/Audit/AuditRetention.php`, penyimpan di `app/Actions/Admin/UpdateAuditRetention.php` ([11-admin-settings/backend.md](../11-admin-settings/backend.md) §2.B).
- **Baris "Pengiriman WhatsApp":** membersihkan catatan pengiriman (`whatsapp_delivery_attempts`), bukan `activity_log`, lewat perintah terpisah `app:clean-whatsapp-delivery-attempts`; `CleanAuditLogs` dan `activitylog:clean` tidak membacanya dan tidak berubah ([12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §6.A).

## 4. Policy & otorisasi

Domain ini **tidak punya Policy**. Otorisasi memakai izin Spatie (Gate) dan lingkup kueri.

| Lapisan | Aturan | Sumber |
|---|---|---|
| Gerbang pusat | Admin tanpa cabang ditolak untuk semua kemampuan, sebelum izin lain diperiksa | `app/Providers/AppServiceProvider.php:89–94`; `User::isAdminWithoutBranch()` (`app/Models/User.php:100`) |
| Izin halaman | `reports.view`, `reports.export`, `audit-log.view`; keempat peran petugas memilikinya (asisten, dokter, admin, superadmin), pasien tidak | `database/seeders/RoleAndPermissionSeeder.php:32,33,38` |
| FormRequest | `Gate::authorize(...)` → 403 bila tanpa izin | §2 |
| Action | `Gate::forUser($actor)->authorize(...)` ulang di `BuildOperationalReport:43` dan `ExportOperationalReport:37` | §3 |
| Lingkup data laporan | `Appointment::operableBy($actor, 'reports.view')` dan `DoctorBranch::operableBy` | `app/Models/Appointment.php:122–139`, `app/Models/DoctorBranch.php:21–51` |
| Lingkup audit | `AuditLogViewerScope` (menentukan peran), `BranchAuditScope`, `PracticeAuditScope` | §4.2 |
| Hak baca klinis | `User::mayViewClinicalRecords()` (Superadmin, atau role dokter atau asisten, dengan `medical-records.view`) | `app/Models/User.php:111–124` |

### 4.1 Lingkup laporan

- Superadmin: tanpa batas pasangan; selain itu, `DoctorBranch::scopeOperableBy` hanya menyertakan pasangan dokter–cabang yang aktif (pasangan, cabang, dan dokter aktif) yang (a) milik dokter itu, (b) penugasan aktif asisten, atau (c) cabang Admin (`DoctorBranch.php:21–51`). `Appointment::scopeOperableBy` menambah syarat sesi pendaftaran berada pada pasangan itu (`Appointment.php:122–139`).
- Pencabutan penugasan berlaku langsung pada permintaan berikutnya (tanpa cache).
- Opsi filter dokter dan cabang di halaman dibatasi lingkup yang sama (`ReportController::options`, `:61–77`); Superadmin melihat semua cabang dan dokter.

### 4.2 Lingkup audit log

`AuditLogViewerScope::for($viewer)` (`app/Support/Audit/AuditLogViewerScope.php:38–59`) menentukan lingkup dari role (izin langsung tidak ada):

| `kind` | Kondisi | Yang boleh dilihat |
|---|---|---|
| `all` | Superadmin (`:40`) | Semua |
| `branches` | Role admin saja | Jenis operasional cabangnya (`BranchAuditScope`) |
| `practice` | Dokter dan/atau asisten | Jenis praktik (`PracticeAuditScope`) |
| `branches_practice` | Admin digabung dokter/asisten | Gabungan; `medical-*` hanya dari lingkup dokter |

- Akun tanpa role admin/dokter/asisten/superadmin yang memegang `audit-log.view`: `IndexAuditLogRequest::authorize()` menolak 403 lewat ability `view-audit-log` di `AuditLogPolicy` (izin `audit-log.view` **dan** salah satu dari empat role itu, D-584), dan bila `for()` tetap dipanggil akun itu tidak mendapat klausul lingkup apa pun sehingga kueri kosong (D-581). Aturan akses: [02-access-organization/spec.md](../02-access-organization/spec.md).
- `constrain()` (`:138–172`): satu kueri dengan `OR` antar `EXISTS` (cabang, praktik dokter, praktik asisten), tanpa kueri per baris. Tanpa klausul apa pun → `whereRaw('1 = 0')` (gagal-tertutup, `:171`). Role dokter tanpa profil dokter tidak punya lingkup dokter dan tidak punya akses `medical-*` (`:55–56`, `canViewMedicalLogs` `:77–80`).
- Lingkup asisten: penugasan berstatus aktif saat halaman dibuka; baris praktik dengan cabang NULL berlaku di semua cabang penugasan dokter itu (`:159–167`).
- `allowedLogNames()` (`:93–107`): Superadmin `null` (semua); lainnya gabungan `BranchAuditScope::adminFilterLogNames()`, `PracticeAuditScope::doctorFilterLogNames()`, `operationalFilterLogNames()`. Dipakai validasi `log_name` dan opsi filter.
- `detailBranchIds()` (`:114–130`): irisan cabang pemirsa; `AuditLogResource` memakainya untuk membuang ID dan nama cabang lain dari detail (`limitToBranches`).

**Jenis catatan per lingkup** (konstanta kode):

| Lingkup | Jenis yang tampil | Sumber |
|---|---|---|
| Admin cabang | Semua aksi `access`, `medical-edit-rights`, `schedules`, `appointments`, `doctor-settings`, `branches`; `auth` hanya `issue_manual_password_reset` dan `create_temporary_account`; tidak pernah `medical-records`/`medical-files` | `BranchAuditScope.php` (`ADMIN_LOG_NAMES`) |
| Dokter | Semua aksi `medical-edit-rights`, `schedules`, `appointments`, `doctor-settings`; `access` hanya 7 aksi di `ACCESS_ACTIONS`; ditambah `medical-records` dan `medical-files` (metadata; `update_patient_dentition` tidak tampil karena subjeknya pasien, tanpa baris praktik) | `PracticeAuditScope.php` (`OPERATIONAL_LOG_NAMES`, `ACCESS_ACTIONS`) |
| Asisten | Sama dengan dokter tanpa `medical-*` | `PracticeAuditScope.php` |

Tujuh aksi `access` untuk dokter dan asisten: `update_doctor_branch_status`, `update_doctor_branches`, `create_assistant_invite`, `revoke_assistant_invite`, `accept_assistant_invite`, `complete_assignment_onboarding`, `revoke_assignment` (`PracticeAuditScope::ACCESS_ACTIONS`).

Kelompok `medical-edit-rights` (lima aksi delegasi edit; D-600): hak lihat sama dengan aksi delegasi di `access` sebelum dipindah (Admin cabang, dokter, dan asisten untuk praktiknya; Superadmin semua), dan bukan log medis untuk aturan visibilitas. Ia ada di `BranchAuditScope::ADMIN_LOG_NAMES` dan `PracticeAuditScope::OPERATIONAL_LOG_NAMES`; penentu cabang dan pasangan praktiknya memakai jalur bawaan (`scope.branch_id`, `scope.doctor_id`).

### 4.3 Superadmin dan rekam medis

Superadmin melihat catatan `medical-*` hanya sebagai metadata (siapa, kapan, apa, ID objek), walau ia membaca rekam medis di halaman klinis (`User::readsAllClinicalRecords()`). Catatan `view_medical_records` bersubjek kunjungan juga tampil bagi dokter kunjungan itu; yang bersubjek pasien atau tanpa subjek hanya tampil bagi lingkup `all`. Pembatasan isi ada di `AuditLogResource` (§5.3) dan berlaku sama untuk semua pemegang izin.

## 5. Resource & props Inertia

### 5.1 `staff/reports/index` (`ReportController::index`, `:27–36`)

| Prop | Resource | Isi |
|---|---|---|
| `filters` | `ReportFiltersResource` (`app/Http/Resources/ReportFiltersResource.php`) | `period`, `date_from`, `date_to`, `branch_id`, `doctor_id`, `status`, `source` (nilai terpakai, bukan nilai mentah query) |
| `report` | `OperationalReportResource` (`app/Http/Resources/OperationalReportResource.php`) | `timezone`, `counts` (tujuh angka), `practice_time` (`average_exam_minutes` bilangan bulat atau `null`, `after_hours_exams` bilangan bulat), `session_delays` (`marked_sessions` bilangan bulat, `average_minutes` bilangan bulat atau `null`), `status_counts`, `visits_by_doctor`, `visits_by_branch`, `top_treatments`, `free_text_treatment_visits` (bilangan bulat), `can_view_treatments`; `filters` dikirim terpisah |
| `options` | `BranchOptionResource`, `ReportDoctorOptionResource`, `EnumOptionResource` | `branches` (`id`, `name`; urut `name`, lalu `id`), `doctors` (`id`, `display_name`; urut `display_name`, lalu `id`), `statuses` (`value`, `label`), `sources` (`value`, `label`); cabang dan dokter hanya dalam lingkup (§4.1) |

- Tidak ada prop `can`. Menu "Ekspor" mengikuti `auth.user.permissions` yang memuat `reports.export`.
- Resource memakai whitelist: tidak ada identitas pasien atau catatan klinis di props.

### 5.2 Respons ekspor (`ReportController::export`, `:39–58`)

| Format | `Content-Type` |
|---|---|
| `pdf` | `application/pdf` |
| `xlsx` | `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` |
| `csv` | `text/csv; charset=UTF-8` |

- Header tetap: `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`; `Content-Disposition: attachment` dengan nama `laporan-operasional-{date_from}-{date_to}.{format}`. Nama berkas tidak memuat dokter, cabang, atau pasien (`:54–55`).

### 5.3 `admin/audit-log` (`AuditLogController::index`, `:15–38`)

| Prop | Isi |
|---|---|
| `logs` | `AuditLogResource::collection` terpaginasi: `{data, meta, links}`; tidak ada prop `pagination` atau `links` di tingkat atas |
| `filters` | `log_name`, `causer`, `date_from`, `date_to` (nilai tervalidasi; `null` bila kosong) |
| `options.log_names` | `[{value, label}]` kelompok yang boleh dilihat pemirsa, urut label (`:28–32`) |
| `scope` | `all`, `branches`, `practice`, `branches_practice` |
| `practice_roles` | subset `['doctor', 'assistant']` |
| `can_view_medical_logs` | `true` untuk lingkup `all` atau dokter berprofil |
| `property_labels` | kamus label properti dari `lang/id/audit-log.php:150–236` |

**`AuditLogResource`** (`app/Http/Resources/AuditLogResource.php`), satu baris:

| Kunci | Isi |
|---|---|
| `id`, `created_at` (ISO), `log_name`, `log_label`, `description`, `action_label` | Label dari `lang/id/audit-log.php` (`logs` dan `actions`); nilai asli dipakai bila tidak ada label |
| `causer` | `{id, name}` atau `null` (tamu atau bukan akun) |
| `subject` | `{type_label, id}` atau `null`; label tipe dari `audit-log.subjects`, cadangan `Objek lain` (`:95–103`) |
| `detail` | `{restricted, info, before, after, changed_fields}` |

Aturan `detail` (whitelist, tolak secara bawaan):
- `RULES` per `log_name` dan per `description` (kunci `*` = aksi lain di kelompok itu); entri: `restricted`, `info` (kunci properti tingkat atas yang boleh tampil), `diff` (boleh menampilkan `before`/`after`), `fields` (kunci properti yang **nama**-nya, bukan nilainya, tampil sebagai `changed_fields`).
- `medical-records` memuat aturan `view_medical_records` (terbatas, `info` `source`, `patient_id`, `visit_ids`) dan `update_patient_dentition` (terbatas, `info` kosong: isi tersembunyi penuh, D-601); `system-settings` memuat aturan `update_audit_retention` (`info` `key` dan `log_name`, `diff` tampil) dan `update_branch_session_quota` (`info` `branch_id`, `diff` tampil; `AuditLogResource::RULES`; kelompok `system-settings` tidak ada di `BranchAuditScope::ADMIN_LOG_NAMES`, jadi hanya Superadmin yang melihatnya, D-625); `medical-edit-rights` memakai aturan yang sama dengan `access`; `info` `keys` (`system-settings`, selain `update_audit_retention`) dan `contact_phone_changed` (`branches`) tampil tanpa nomor telepon (D-617, D-612).
- Kelompok atau aksi tak terdaftar: `DENY_ALL` (`:26`): `restricted = true`, tanpa properti.
- Kunci yang namanya memuat `password`, `otp`, `token`, `secret`, atau `hash` (tanpa membedakan huruf) dibuang di kedalaman berapa pun (`SECRET_KEY_PATTERN`, `:23`; `sweep`, `:188–199`).
- `before`/`after` hanya bila `diff` benar, selain itu `null`. Nama field diurutkan agar hasil stabil (`sortedNames`, `:171–177`).
- Catatan multi-cabang: daftar `branch_ids` dan `branches` disaring ke irisan cabang pemirsa (`limitToBranches`, `:149–163`); cabang pemirsa dihitung sekali per permintaan lewat `request->attributes` (`viewerBranchIds`, `:127–139`).
- Tabel properti yang tampil per kelompok: [spec.md](spec.md) §4.2 (Pembatasan isi).
- Properti `reason`, `cancellation_reason`, `verification_method` adalah teks bebas yang ditampilkan; risiko yang diterima ada di [spec.md](spec.md) §4.2.

## 6. Job/Command/Notification/Scheduler

Tidak ada Job, Notification, atau queue di domain ini; ekspor dan laporan berjalan sinkron di request.

| Jadwal | Perintah | Waktu | Sumber |
|---|---|---|---|
| Pembersihan audit | `activitylog:clean --force` | Harian 03:00 zona klinik (`config('clinic.timezone')`, nilai di `config/clinic.php:12`) | `routes/console.php:18` |
| Pembersihan catatan pengiriman WhatsApp (bukan catatan aktivitas; milik 12) | `app:clean-whatsapp-delivery-attempts` | Harian 03:00 zona klinik, jadwal terpisah | `routes/console.php:19–20` |

- `--force` agar tidak menunggu konfirmasi di production. Perintah memakai `CleanAuditLogs` lewat `config/activitylog.php:18`, sehingga jadwal maupun perintah manual sama-sama tidak menghapus `medical-records` dan `medical-files` (keadaan kode sekarang; aturan per kelompok: §3.4).
- Tanpa mutex tambahan. Perintah manual dapat membersihkan satu kelompok lewat argumen `log` (perintah bawaan paket).
- Perintah generator sesi, pembatalan otomatis, dan penanda terlambat di `routes/console.php:14–16` bukan milik domain ini; lihat [02-architecture.md](../../02-architecture.md) §Scheduler.
- Pembersihan catatan pengiriman WhatsApp per baris masa simpan "Pengiriman WhatsApp": milik [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §6.A dan [11-admin-settings/backend.md](../11-admin-settings/backend.md) §6.A.
- Penghapusan sesi login bukan job terjadwal dan bukan milik domain ini: [01-auth-account/backend.md](../01-auth-account/backend.md). Hubungannya dengan aturan hapus permanen data bukan medis: [spec.md](spec.md) §4.5.

## 7. Kode galat & pesan

Aturan umum: tanpa izin atau peran 403; di luar lingkup (data yang tidak berhak diketahui keberadaannya) 404. Lihat [04-security-privacy.md](../../04-security-privacy.md) §Otorisasi berlapis.

| Kode | Kapan | Sumber |
|---|---|---|
| 302 ke `login` | Tamu membuka salah satu route | middleware `auth` |
| 403 | Pasien atau akun tanpa `reports.view` / `reports.export` / `audit-log.view`; izin Superadmin dicabut (tanpa bypass role); Admin tanpa cabang | FormRequest, `AppServiceProvider.php:89–94` |
| 405 | Metode selain GET ke `/admin/audit-log` | tidak ada route lain |
| 422 | Kunci query tidak sah: `period`, tanggal tidak berpasangan atau tidak berformat, `date_to` sebelum `date_from`, rentang > 366 hari (laporan), enum `status`/`source`, `format` kosong atau asing (ekspor), `log_name` di luar lingkup pemirsa, `sort`/`direction` di luar whitelist, `per_page` bukan bilangan bulat | FormRequest |
| 404 | `doctor_id` atau `branch_id` di luar lingkup, tidak ada, atau silang (dokter bukan praktik di cabang itu); Superadmin hanya 404 untuk ID yang tidak ada | `ReportIndexRequest::ensureWithinScope` (`:119–135`) |

- Urutan laporan dan ekspor: 403 → 422 → 404 (pemeriksaan lingkup hanya berjalan bila validasi lolos dan `doctor_id` atau `branch_id` terisi, `:55–64`). Ekspor yang ditolak tidak menghasilkan berkas dan tidak menulis log.
- Penolakan 403/404/422 tidak dicatat di audit log.
- Pesan galat berbahasa Indonesia dari `lang/id/validation.php`; pesan rentang 367 hari: `validation.before_or_equal` dengan atribut "tanggal akhir" dan batas tanggal (`ReportIndexRequest.php:115`).
- Tidak ada pesan galat khusus domain di `lang/id/reports.php`; berkas itu hanya berisi teks berkas ekspor (§8).

## 8. Path kode

| Peran | Path |
|---|---|
| Route | `routes/staff.php:97–98`, `routes/admin.php:68`, `routes/console.php:18` (pembersihan audit; `routes/console.php:19–20` milik 12) |
| Controller | `app/Http/Controllers/Staff/ReportController.php`, `app/Http/Controllers/Admin/AuditLogController.php` |
| FormRequest | `app/Http/Requests/Staff/ReportIndexRequest.php`, `ReportExportRequest.php`; `app/Http/Requests/Admin/IndexAuditLogRequest.php`; Policy `app/Policies/AuditLogPolicy.php` |
| Action laporan | `app/Actions/Reports/BuildOperationalReport.php`, `ExportOperationalReport.php` |
| Ekspor | `app/Exports/OperationalReportExport.php`, `resources/views/pdf/operational-report.blade.php` |
| Action audit | `app/Actions/Admin/ListAuditLogs.php`, `app/Actions/Admin/CleanAuditLogs.php`, `app/Actions/Audit/` (`ResolveActivityBranchIds`, `ResolveActivityPracticePairs`, `BackfillActivityLogBranches`, `BackfillActivityLogPractices`) |
| Support audit | `app/Support/Audit/` (`AuditLogViewerScope`, `BranchAuditScope`, `PracticeAuditScope`, `LogActivityWithBranches`) |
| Resource | `app/Http/Resources/OperationalReportResource.php`, `ReportFiltersResource.php`, `ReportDoctorOptionResource.php`, `AuditLogResource.php` |
| Support umum | `app/Support/ListPagination.php`, `ListSort.php`, `ListSearch.php`, `ClinicClock.php` |
| Konfigurasi | `config/activitylog.php`, `config/clinic.php` |
| Bahasa | `lang/id/reports.php` (teks berkas ekspor), `lang/id/audit-log.php` (label kelompok, aksi, objek, properti) |
| Migrasi | `database/migrations/2026_11_07_112110_create_activity_log_table.php` dan empat migrasi audit lain ([data.md](data.md) §1) |
| Seeder | `database/seeders/RoleAndPermissionSeeder.php` |
| Gerbang | `app/Providers/AppServiceProvider.php:89–94` |
