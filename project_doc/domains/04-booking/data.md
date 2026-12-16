# Data — 04-booking

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: kolom, indeks, FK, invarian, penguncian, dan ERD tabel `appointments` dan `appointment_events`. |
| Sumber kebenaran | `database/migrations/2026_11_09_080000_create_appointments_table.php`, `2026_11_09_080001_create_appointment_events_table.php`, `app/Models/Appointment.php`, `app/Models/AppointmentEvent.php`, `app/Actions/Appointments/`, `app/Actions/Numbering/ReserveNextNumber.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [../03-schedule-sessions/data.md](../03-schedule-sessions/data.md) (tabel `appointment_sessions`), [../05-queue/data.md](../05-queue/data.md), [../01-auth-account/data.md](../01-auth-account/data.md) (tabel `patients`, `users`), [../../03-data-model.md](../../03-data-model.md) (aturan DB umum, `number_sequences`, locking) |

## 1. Tabel milik domain

Domain ini memiliki dua tabel: `appointments` dan `appointment_events`. `appointment_sessions` dimiliki 03. `number_sequences` didefinisikan di [../../03-data-model.md](../../03-data-model.md#5-transaksi--locking); domain ini hanya memakainya untuk nomor referensi (§3).

### 1.1 `appointments`

Satu baris = satu pendaftaran satu pasien ke satu sesi. Model `App\Models\Appointment` (kolom isian massal = semua kolom di bawah kecuali `id`, `created_at`, `updated_at`).

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned, PK | tidak | auto | |
| `reference_number` | string(20) | tidak | | Unik. Format `BK-YYYYMMDD-NNNN` (§2). |
| `patient_id` | FK → `patients.id` | tidak | | `restrictOnDelete`. |
| `appointment_session_id` | FK → `appointment_sessions.id` | tidak | | `restrictOnDelete`. |
| `source` | string(20) | tidak | | Nilai `AppointmentSource`: `online`, `offline` ([spec.md §6](spec.md#6-istilah--enum)). |
| `status` | string(30) | tidak | | Nilai `AppointmentStatus` ([spec.md §6](spec.md#6-istilah--enum)). |
| `created_by_user_id` | FK → `users.id` | tidak | | Pembuat: pemilik akun (online) atau petugas (langsung). `restrictOnDelete`. |
| `approved_by_user_id` | FK → `users.id` | ya | null | Penyetuju. Pendaftaran langsung: sama dengan pembuat. `restrictOnDelete`. |
| `approved_at` | datetime | ya | null | Waktu persetujuan. Dipakai `ClinicClock::lateDeadline` pada penandaan Terlambat; rumus batas dimiliki [05](../05-queue/spec.md#evaluasi-terlambat-dalam-aplikasi). |
| `rejection_reason` | string(255) | ya | null | Alasan penolakan. |
| `queue_number` | unsigned smallint | ya | null | Nomor antrean; terisi saat disetujui. Penggunaannya milik [05](../05-queue/data.md). |
| `sort_order` | unsigned smallint | ya | null | Urutan antrean; awalnya sama dengan `queue_number`. Milik [05](../05-queue/data.md). |
| `checked_in_at` | datetime | ya | null | Waktu check-in (status `waiting`). Milik [05](../05-queue/data.md). |
| `cancelled_at` | datetime | ya | null | Waktu dibatalkan (UTC). |
| `cancelled_by_user_id` | FK → `users.id` | ya | null | Pembatal; pada pembatalan sesi, petugas yang membatalkan sesinya. Null bila dibatalkan sistem. `restrictOnDelete`. |
| `cancellation_reason` | string(255) | ya | null | Alasan pembatalan. Pasien membatalkan sendiri: null. Dibatalkan sistem, karena sesinya dibatalkan, atau karena dipindahkan: teks otomatis ([backend.md §7](backend.md#7-kode-galat--pesan)). |
| `rescheduled_from_appointment_id` | FK → `appointments.id` | ya | null | Pada pendaftaran pengganti: menunjuk pendaftaran asal. `restrictOnDelete`. |
| `created_at`, `updated_at` | timestamp | ya | null | |

Indeks:

| Indeks | Kolom |
|---|---|
| unik | `reference_number` |
| unik | `appointment_session_id`, `queue_number` |
| biasa | `appointment_session_id`, `status` |
| biasa | `patient_id`, `status` |
| biasa | `appointment_session_id`, `sort_order` |

Tidak ada kolom `late_deadline` (batas Terlambat dihitung, tidak disimpan) dan tidak ada kolom `booked_by` (diwakili `created_by_user_id`).

Relasi model: `session()`, `patient()`, `events()`, `visit()` (satu kunjungan, milik [06](../06-clinical-records/data.md)), `rescheduledFromAppointment()` (asal), `rescheduledAppointment()` (pengganti; relasi dua arah dipertahankan), `pendingReplacement()` (pengganti yang masih `pending_approval`).

Scope query penting (`Appointment`):

| Scope | Arti |
|---|---|
| `consumingCapacity` | `status` ada di `AppointmentStatus::capacityConsumingValues()` (semua selain `rejected`, `cancelled`, dan `no_show`; D-639). |
| `occupyingSameSession` | `status` ada di `AppointmentStatus::sameSessionActiveValues()` (semua selain `rejected` dan `cancelled`); dasar BOOK-03 satu pendaftaran aktif per pasien per sesi (D-639). |
| `upcoming` | Status `upcomingValues()` dan sesi mulai hari ini atau sesudahnya menurut zona cabang; urut jam sesi lalu id. |
| `prioritySessions` | Sesi yang sedang berjalan atau mulai hari ini. Dipakai pengingat dan kartu dashboard. |
| `operableBy($user, $permission)` | Hanya pendaftaran pada pasangan dokter+cabang yang boleh dikelola pengguna (Superadmin: semua). Aturan lingkup milik [02](../02-access-organization/spec.md). |

### 1.2 `appointment_events`

Riwayat perubahan status dan urutan. Append-only: tidak ada pembaruan atau penghapusan oleh aplikasi, dan tidak ada kolom `created_at`/`updated_at` (model `AppointmentEvent` memakai `$timestamps = false`). Dipakai riwayat status di halaman detail dan sebagai sumber laporan "pernah terlambat" dan audit antrean (milik [05](../05-queue/spec.md) dan [10](../10-reports-audit/spec.md), yang menautkan tabel ini).

| Kolom | Tipe | Null | Keterangan |
|---|---|---|---|
| `id` | bigint unsigned, PK | tidak | |
| `appointment_id` | FK → `appointments.id` | tidak | `restrictOnDelete`. |
| `event_type` | string(30) | tidak | Nilai `AppointmentEventType`: `status_changed`, `reordered` ([spec.md §6](spec.md#6-istilah--enum)). |
| `from_status` | string(30) | ya | Status asal. Null pada pendaftaran baru. |
| `to_status` | string(30) | ya | Status tujuan. Null pada `reordered`. |
| `from_sort_order` | unsigned smallint | ya | Urutan lama (hanya `reordered`). |
| `to_sort_order` | unsigned smallint | ya | Urutan baru (hanya `reordered`). |
| `actor_user_id` | FK → `users.id` | ya | Pelaku. Null bila dilakukan sistem. `restrictOnDelete`. |
| `reason` | string(255) | ya | Alasan. |
| `occurred_at` | datetime | tidak | Waktu kejadian; diberi indeks. |

Penulisan hanya lewat `RecordAppointmentEvent` (`statusChanged`, `reordered`); `occurred_at` = `now()` saat penulisan. Peristiwa pindah jadwal tidak punya tipe sendiri: pendaftaran asal mendapat peristiwa `status_changed` ke `cancelled` dengan alasan "Dipindahkan ke {nomor pengganti}" ([backend.md §3](backend.md#3-action)).

## 2. Invarian

1. **Satu pendaftaran aktif per pasien per sesi.** "Aktif" = `occupiesSameSession()` benar (BOOK-03; semua status kecuali `rejected` dan `cancelled`, jadi Selesai dan Tidak Hadir ikut; D-639). Dijaga oleh Action di dalam transaksi dengan sesi terkunci (`EnsureAppointmentSessionAvailable`). Tidak ada indeks unik database untuk aturan ini; kunci sesi yang mencegah dua permintaan paralel.
   - **Jam tidak boleh beririsan per pasien.** Satu pasien hanya boleh punya pendaftaran aktif di satu waktu dan satu cabang. Dua pendaftaran aktif pasien yang sama pada sesi yang jamnya beririsan ditolak, per pasien (anggota keluarga adalah pasien lain); rumus irisan interval dimiliki [../03-schedule-sessions/data.md §2](../03-schedule-sessions/data.md#2-invarian). Yang dihitung hanya pendaftaran berstatus `pending_approval`, `registered`, `late`, `waiting`, dan `in_service`; `completed`, `no_show`, `cancelled`, dan `rejected` tidak dihitung, dan pendaftaran asal yang sedang dipindah dikecualikan pada pindah jadwal. Definisi ini berbeda dari butir 3 di bawah. Aturan lengkap dan jalur yang tercakup (termasuk geser sesi oleh petugas): [spec.md §4.3](spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan). Tidak ada indeks atau kolom untuk aturan ini: `EnsureNoOverlappingAppointment` memeriksanya di transaksi dengan sesi dan baris pasien terkunci (§3).
2. **Kuota.** Jumlah pendaftaran `consumesCapacity()` (tanpa `rejected`, `cancelled`, `no_show`) pada sebuah sesi tidak boleh melebihi `appointment_sessions.capacity` pada jalur mana pun (BOOK-04). Pengecekan memakai hitungan pada transaksi yang sama.
3. **Status yang memakai kuota** (definisi pemakaian kuota): semua status selain `rejected`, `cancelled`, dan `no_show` (`AppointmentStatus::consumesCapacity()`, D-639). Termasuk `completed`; `no_show` melepas kuota begitu ditandai (transaksi yang sama dengan perubahan status, [spec.md §4.2](spec.md#42-kuota)). Definisi ini tidak dipakai untuk BOOK-03 (butir 1; `AppointmentStatus::occupiesSameSession()`) dan tidak untuk aturan jam beririsan per pasien (butir 1; [spec.md §4.3.5](spec.md#43-satu-pasien-satu-sesi-dan-jam-yang-tidak-beririsan)); himpunannya `AppointmentStatus::blocksOverlappingBooking()`. Status disetujui untuk kartu dashboard dan laporan: `AppointmentStatus::approvedValues()` (D-641).
4. **Penurunan `capacity` tidak menghapus atau membatalkan pendaftaran** yang sudah ada.
5. **Nomor referensi.** Format `BK-YYYYMMDD-NNNN` (`GenerateAppointmentReference.php:22`: `sprintf('BK-%s-%04d', $date, $number)`). `YYYYMMDD` = tanggal mulai sesi dalam zona waktu cabang sesi, diambil saat pendaftaran dibuat dan tidak berubah bila sesi kemudian digeser ke tanggal lain. `NNNN` = nomor urut harian, empat digit berawalan nol. Urutan dihitung global per tanggal (tidak per cabang atau dokter) lewat kunci `number_sequences` `appointment_reference:{YYYYMMDD}`. Contoh: `BK-20261120-0003`. Nomor diambil dalam transaksi yang sama dengan insert pendaftaran: bila insert gagal, nomor ikut batal.
6. **Nomor antrean.** Kosong sampai disetujui atau dibuat langsung oleh petugas. Dihitung `max(queue_number) + 1` per sesi pada sesi terkunci; nomor pendaftaran yang dibatalkan tidak dipakai ulang. Unik per sesi (indeks `appointment_session_id` + `queue_number`).
7. **Pendaftaran pengganti (ubah jadwal).** Pengganti menyimpan `rescheduled_from_appointment_id`. Pendaftaran asal tidak boleh punya lebih dari satu pengganti yang `pending_approval` (dicek Action, bukan indeks). Pendaftaran asal tetap berlaku sampai pengganti disetujui (jalur pasien) atau langsung dibatalkan (jalur petugas).
8. **Tidak ada penghapusan permanen.** Semua FK `restrict`; aplikasi tidak menghapus baris `appointments` atau `appointment_events`.
9. **Versi antrean.** Setiap perubahan yang memengaruhi kuota atau antrean menaikkan `appointment_sessions.queue_version` (kolom milik 03) dalam transaksi yang sama.
10. **Waktu.** Semua `*_at` disimpan UTC; tampilan memakai zona waktu cabang sesi ([../../03-data-model.md](../../03-data-model.md)).

## 3. Transaksi & locking

Semua operasi tulis pendaftaran berjalan dalam `DB::transaction` dan mengikuti urutan ini:

1. Kunci baris sesi lebih dulu: `AppointmentSession::...->lockForUpdate()`. Tidak ada kolom `lock_version`. Pengecualian: jalur yang menulis catatan aktivitas `appointments` di bawah kunci sesi (batal, ubah jadwal, setujui pengganti) mengunci dokter dan cabang sesi itu lebih dulu, lihat butir 8.
2. Baca ulang pasien dan pendaftaran setelah kunci terpegang, lalu otorisasi, validasi aturan, tulis, catat event, naikkan `queue_version`.
3. Operasi yang menyentuh dua sesi (ubah jadwal; setujui pengganti) mengunci keduanya dalam **satu** `SELECT ... ORDER BY id ... FOR UPDATE` agar tidak deadlock.
4. Pendaftaran walk-in mengunci sesi sebelum mencari atau membuat pasien/akun, supaya semua jalur memakai urutan kunci yang sama.
   - **Baris pasien (D-631).** Jalur yang memeriksa jam beririsan per pasien mengunci baris `patients` dengan `lockForUpdate` sesudah kunci sesi dan sebelum pemeriksaan irisan, supaya dua permintaan paralel untuk pasien yang sama di dua sesi berbeda berurutan. Urutan kunci global: dokter (jalur yang mengunci dokter: simpan sesi, Panggil, [antrean §3](../05-queue/data.md#3-transaksi--locking), dan butir 8) → cabang (jalur yang mengunci cabang: butir 8 dan [jadwal §3](../03-schedule-sessions/data.md#3-transaksi--locking)) → sesi (urut id, satu SELECT) → baris pasien (urut id bila banyak).
   - **Snapshot.** Kunci pasien dipasang segera sesudah kunci sesi, sebelum bacaan biasa mana pun (termasuk eager load relasi sesi), karena bacaan biasa pada MySQL REPEATABLE READ membuka snapshot yang tidak melihat pendaftaran yang di-commit proses lain selama menunggu kunci. Bacaan sesi, dokter, dan cabang untuk otorisasi dibuat sesudahnya.
   - **Geser sesi.** Id pasien yang berjalan di sesi dibaca sebelum transaksi (bacaan biasa di luar transaksi tidak membuka snapshot transaksi), lalu barisnya dikunci urut id sesudah kunci dokter dan sesi. Bacaan mengunci pada `appointments` tidak dipakai: ia menahan gap lock yang membuat INSERT pendaftaran di proses lain menunggu kunci pasien dan menimbulkan deadlock.
5. `ReserveNextNumber::handle` wajib dipanggil di dalam transaksi (melempar `LogicException` bila tidak). Ia memakai `upsert` yang langsung mengambil kunci eksklusif baris `number_sequences`.
6. Notifikasi dikirim lewat `DB::afterCommit`; muatan dan penerima dibekukan sebelum commit transaksi terluar. Isi notifikasi milik [09](../09-notifications/backend.md).
7. Pembatalan otomatis (`CancelUndecidedAppointments`): sesi dicari dengan `lazyById`, tiap sesi diproses dalam transaksinya sendiri dengan sesi terkunci, kondisi "sesi selesai" dicek ulang setelah kunci.
8. **Dokter dan cabang lebih dulu pada batal, ubah jadwal, dan setujui pengganti (D-691).** Alasan: dua petugas yang bekerja bersamaan pada sesi yang sama membuat salah satu simpanan gagal dengan galat server (deadlock). Catatan aktivitas `appointments` menyisipkan baris `activity_log_practices` dan `activity_log_branches` yang berkunci asing ke `doctors` dan `branches`, sehingga penulisannya meminta kunci bersama baris dokter dan cabang sesudah sesi terpegang, sedangkan simpan sesi dan Panggil memegang dokter lebih dulu lalu meminta sesi.
   - Ketiga jalur mengambil kunci bersama (`sharedLock`) baris dokter, lalu baris cabang, sebagai query pertama di transaksi, sebelum bacaan biasa mana pun (D-631), lewat `LockSessionPractices` (`app/Actions/Appointments/LockSessionPractices.php`). Id dokter dan cabang dibaca sebelum transaksi; dokter dan cabang sebuah sesi tidak berubah sesudah sesi dibuat.
   - Ubah jadwal mengunci dokter kedua sesi (bisa dua dokter) dalam satu query urut id, lalu cabang kedua sesi dalam satu query urut id, sebelum sesi.
   - Setujui pengganti mengambilnya hanya bila ada pendaftaran asal, karena hanya jalur itu menulis catatan aktivitas (pembatalan pendaftaran asal); persetujuan biasa tidak menulis baris berkunci asing ke dokter atau cabang sehingga tidak mengunci dokter. Dokter dan cabang kedua sesi (pengganti dan asal) dikunci.
   - Pembatalan oleh sistem tanpa audit (`CancelUndecidedAppointments`) tidak mengambilnya, dan `CancelSessionAppointments` sudah dipanggil di bawah kunci dokter pemanggilnya.
   - Test: `tests/Concurrency/ParallelAppointmentLockOrderTest.php` (skrip `tests/Support/attempt-appointment-lock-order.php`).

Tabel ringkas operasi → kunci:

| Operasi | Yang dikunci |
|---|---|
| Daftar online / daftar petugas | Sesi tujuan, lalu baris pasien |
| Setujui | Sesi pendaftaran, lalu baris pasien |
| Tolak | Sesi pendaftaran |
| Batal | Dokter dan cabang sesi pendaftaran, lalu sesi pendaftaran |
| Setujui pengganti | Dokter dan cabang kedua sesi (satu SELECT urut id per jenis), lalu sesi pengganti dan sesi asal (satu SELECT urut id), lalu baris pasien |
| Ubah jadwal | Dokter dan cabang kedua sesi (satu SELECT urut id per jenis), lalu sesi asal dan sesi tujuan (satu SELECT urut id), lalu baris pasien |
| Walk-in | Sesi, lalu pembuatan pasien/akun atau baris pasien yang ada, lalu daftar petugas |
| Pulihkan antrean (milik 05) | Sesi, lalu baris pasien |
| Geser sesi, batalkan sesi (milik 03) | Dokter, cabang (kunci bersama), sesi, lalu baris pasien urut id |
| Batal otomatis | Satu sesi per transaksi |

## 4. ERD mermaid domain

```mermaid
erDiagram
    users ||--o{ appointments : "created_by / approved_by / cancelled_by"
    patients ||--o{ appointments : "patient_id"
    appointment_sessions ||--o{ appointments : "appointment_session_id"
    appointments ||--o{ appointment_events : "appointment_id"
    users ||--o{ appointment_events : "actor_user_id"
    appointments |o--o| appointments : "rescheduled_from_appointment_id"
    appointments ||--o| visits : "appointment_id"
    appointment_sessions }o--o| appointments : "current_appointment_id (milik 03)"
```

`appointment_sessions.current_appointment_id` (FK sirkular, `nullOnDelete`) ditambahkan oleh migrasi `2026_11_09_080002_add_current_appointment_foreign_key_to_appointment_sessions_table.php`; pemiliknya 03 dan pemakainya 05 ([../../03-data-model.md](../../03-data-model.md#4-fk-sirkular)).

## 5. Seeder/factory terkait

- `AppointmentFactory` (`database/factories/AppointmentFactory.php`): bawaan `pending_approval` + `online`; state `pendingApproval()`, `registered()` (sumber `offline`, nomor antrean dan urutan 1, penyetuju = pembuat), `late()`. Nomor referensi factory memakai penomoran aplikasi yang sama (`GenerateAppointmentReference`, kunci `appointment_reference:{YYYYMMDD}`): dipesan saat pendaftaran disimpan, di transaksi yang sama dengan insert, sehingga factory dan aplikasi berbagi satu urutan per tanggal. `make()` dan `raw()` belum bernomor; `reference_number` yang diberi test dipakai apa adanya dan tidak memesan nomor. Aturan umum factory bernomor: [../../06-testing-konvensi.md](../../06-testing-konvensi.md#factory-dan-data-uji).
- `AppointmentEventFactory` untuk `appointment_events`.
- Data pendaftaran uji di lingkungan `local`, `testing`, dan `staging` dibuat oleh `NearNowScheduleSeeder` (`database/seeders/NearNow/NearNowAppointmentFlow.php`) lewat Action nyata (`CreateOnlineAppointment`, `CreateStaffAppointment`, `ApproveAppointment`, `MarkAppointmentNoShow`), bukan insert langsung. Cakupan seeder (jumlah sesi, pola mingguan, riwayat demo) dimiliki [../03-schedule-sessions/data.md](../03-schedule-sessions/data.md#5-seederfactory-terkait); data kunjungan uji dimiliki [../06-clinical-records/data.md](../06-clinical-records/data.md).
- Karena seeder memakai Action tanpa UI, gerbang peran walk-in untuk dokter murni tidak berlaku pada data uji; aktornya dokter pemilik sesi.
