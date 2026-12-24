# 10-reports-audit — Data

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: tabel apa yang menyimpan catatan audit dan lingkup lihatnya, apa kolom, indeks, dan aturan hapusnya, serta aturan isi yang wajib dijaga. |
| Sumber kebenaran | `database/migrations/2026_11_07_112110_create_activity_log_table.php`, `2026_11_14_210000_add_created_at_index_to_activity_log_table.php`, `2026_11_18_100000_create_activity_log_branches_table.php`, `2026_11_18_100100_backfill_activity_log_branches.php`, `2026_11_19_100000_create_activity_log_practices_table.php`, `2026_11_19_100100_backfill_activity_log_practices.php`, `app/Actions/Audit/`, `app/Support/Audit/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) §4.2, §4.4 · [backend.md](backend.md) §3, §4 · [03-data-model.md](../../03-data-model.md) §Aturan DB umum · [04-booking/data.md](../04-booking/data.md) §1 Tabel milik domain · [11-admin-settings/data.md](../11-admin-settings/data.md) |

Tanda: **Disetujui, belum di kode** = keputusan user sudah ada, kode belum diubah (pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md)).

## 1. Tabel milik domain

Domain ini memiliki tiga tabel. Paket `spatie/laravel-activitylog` membuat `activity_log`; model yang dipakai adalah `Spatie\Activitylog\Models\Activity`. Penulis log diganti `LogActivityWithBranches` (`config/activitylog.php:17`).

Tidak ada tabel `export_jobs`; ekspor laporan berjalan sinkron di request ([backend.md](backend.md) §1).

Tabel yang **bukan** milik domain ini:
- `appointment_events` (transisi status dan antrean; bukan activitylog, tidak ikut pembersihan audit): [04-booking/data.md](../04-booking/data.md) §1.
- `system_settings` (tempat pengaturan sistem; kunci `audit_retention` untuk masa simpan per kelompok): [11-admin-settings/data.md](../11-admin-settings/data.md) §1.
- Tabel catatan pengiriman WhatsApp (`whatsapp_delivery_attempts`, `app/Models/WhatsappDeliveryAttempt.php`): [12-whatsapp-service/data.md](../12-whatsapp-service/data.md) §1.

### 1.1 `activity_log`

Migrasi `2026_11_07_112110_create_activity_log_table.php`.

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned, PK | tidak | auto | |
| `log_name` | string | ya | - | Kelompok audit; indeks (`->index()`) |
| `description` | text | tidak | - | Nama aksi (mis. `cancel_appointment`) |
| `subject_type`, `subject_id` | `nullableMorphs('subject', 'subject')` | ya | - | Objek yang dikenai aksi; polimorfik, tanpa FK; indeks bernama `subject` |
| `event` | string | ya | - | Tidak diisi aplikasi: tidak ada pemakaian di `app/`, `resources/js/`, `database/factories/`, `database/seeders/` |
| `causer_type`, `causer_id` | `nullableMorphs('causer', 'causer')` | ya | - | Pelaku; polimorfik, tanpa FK; indeks bernama `causer`; kosong untuk tamu |
| `attribute_changes` | json | ya | - | Kolom bawaan paket; tidak ada pemakaian di `app/`, `resources/js/`, `database/factories/`, `database/seeders/` |
| `properties` | json | ya | - | Isi properti per aksi (`before`/`after`, ID, alasan); tidak memuat password, OTP, token, kode reset, hash, IP, nomor HP, QR, URL |
| `created_at`, `updated_at` | timestamp | ya | - | `timestamps()`; zona UTC di database |

Indeks tambahan: `created_at` (migrasi `2026_11_14_210000`), untuk urutan terbaru, filter rentang tanggal, dan pembersihan.

Aturan hapus:
- Baris dihapus hanya oleh pembersihan terjadwal atau perintah manual `activitylog:clean` lewat `CleanAuditLogs` (`->delete()`, `app/Actions/Admin/CleanAuditLogs.php`). Tidak ada penghapusan lewat UI.
- Keadaan kode sekarang: empat kelompok tidak pernah dihapus (`medical-records`, `medical-files`, `medical-edit-rights`, `system-settings`); dua belas kelompok lain dihapus bila lebih tua dari masa simpan kelompoknya (bawaan 365 hari, pilihan 1, 2, 3, 5, 10 tahun atau Selamanya; Selamanya tidak dihapus). Baris `log_name` NULL atau tak dikenal dihapus bila lebih tua dari 365 hari (atau `--days`). Rincian di [spec.md](spec.md) §4.4. Catatan lama lima aksi delegasi edit medis dan `update_patient_dentition` dipindah satu kali (migrasi `2026_12_14_100000_move_audit_log_groups_for_medical_edit_rights_and_dentition`) dengan mengubah `log_name` saja (UPDATE; tidak ada baris yang dihapus, isi `properties` tidak berubah, baris penghubung cabang dan praktik tetap).
- Tidak ada penghapusan data medis permanen di domain ini (aturan umum: [03-data-model.md](../../03-data-model.md) §Aturan DB umum).

### 1.2 `activity_log_branches`

Penghubung catatan audit dengan cabang. Migrasi `2026_11_18_100000_create_activity_log_branches_table.php`. Hanya berisi ID (bukan data medis).

| Kolom | Tipe | Null | Default | FK dan aksi hapus |
|---|---|---|---|---|
| `id` | bigint unsigned, PK | tidak | auto | |
| `activity_log_id` | bigint unsigned | tidak | - | → `activity_log.id`, `cascadeOnDelete` |
| `branch_id` | bigint unsigned | tidak | - | → `branches.id`, `restrictOnDelete` |

Indeks: `UNIQUE (activity_log_id, branch_id)`; indeks `(branch_id, activity_log_id)` (nama default Laravel).

Aturan hapus:
- Catatan audit dihapus → baris penghubung ikut terhapus lewat cascade; tidak ada baris yatim.
- Cabang tidak pernah dihapus (`restrict`; cabang dinonaktifkan, bukan dihapus).
- Tabel ini tidak punya `timestamps`.

### 1.3 `activity_log_practices`

Pemetaan catatan audit ke praktik dokter (pasangan dokter, cabang). Migrasi `2026_11_19_100000_create_activity_log_practices_table.php`. Hanya berisi ID.

| Kolom | Tipe | Null | Default | FK dan aksi hapus |
|---|---|---|---|---|
| `id` | bigint unsigned, PK | tidak | auto | |
| `activity_log_id` | bigint unsigned | tidak | - | → `activity_log.id`, `cascadeOnDelete` |
| `doctor_id` | bigint unsigned | tidak | - | → `doctors.id`, `restrictOnDelete` |
| `branch_id` | bigint unsigned | **ya** | NULL | → `branches.id`, `restrictOnDelete` |

Indeks:
- `UNIQUE alp_log_doctor_branch_unique (activity_log_id, doctor_id, branch_id)`;
- `alp_doctor_log_index (doctor_id, activity_log_id)`;
- `alp_doctor_branch_index (doctor_id, branch_id)`.

Aturan hapus: cascade dari `activity_log`; dokter dan cabang tidak pernah dihapus (`restrict`). `branch_id` NULL berarti pasangan berlaku di semua cabang dokter itu. Dipakai untuk catatan `doctor-settings` termasuk `update_late_tolerance`; toleransi pasien terlambat tetap satu nilai per dokter untuk semua cabang tempat dokter itu praktik ([03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md)), sehingga penetapan pasangan jenis ini tidak berubah. Nama log dan penetapan pasangan untuk catatan pembatalan sesi otomatis ditetapkan di tiket ([spec.md](spec.md) §4.7). Riwayat jadwal mundur bukan catatan aktivitas, sehingga tidak punya nama log maupun pasangan di tabel ini; datanya di [03-schedule-sessions/data.md](../03-schedule-sessions/data.md#session_delay_histories) (D-544).

## 2. Invarian

### 2.1 Penentu cabang (`activity_log_branches`)

Satu sumber aturan untuk penulisan dan isi ulang: `ResolveActivityBranchIds::handle` (`app/Actions/Audit/ResolveActivityBranchIds.php:16–46`). Aturan pertama yang menghasilkan himpunan tidak kosong menang; himpunan boleh berisi beberapa cabang:

| Urutan | Sumber cabang |
|---|---|
| 1 | `properties.scope.branch_id` |
| 2 | `properties.scope.branch_ids` |
| 3 | `properties.branch_id` |
| 4 | `before`/`after` `.branch_ids` dan ID pada `before`/`after` `.branches` (gabungan kedua sisi) |
| 5 | Sesi: `appointment_session_id` (juga di `before`/`after`) → cabang sesi |
| 6 | Subjek bertipe Cabang |
| 7 | Jenis C: pengguna target saat penulisan: cabang aktif dokter, penugasan asisten berstatus aktif, cabang Admin (`fromTargetUser`, `:144–165`); dilewati bila `$certainOnly` |

- Khusus `issue_manual_password_reset` (penerbitan kode reset manual) dan `create_temporary_account` yang objeknya pasien murni (role pasien tanpa role admin, superadmin, dokter, asisten): cabang = cabang **pelaku** saat catatan ditulis (`fromPatientTarget`, `:109–138`): Superadmin = tanpa cabang; Admin = `admin_branches`; dokter = pasangan aktif; asisten = penugasan aktif; akun ganda = gabungan. Aksi yang dipetakan: `issue_manual_password_reset` dan `create_temporary_account` (`BranchAuditScope::ADMIN_AUTH_ACTIONS`). Catatan lama tidak diisi ulang.
- `$verify` menyaring ke cabang yang ada (FK).
- Baris cabang hanya dibuat untuk jenis catatan di `BranchAuditScope::matches` (`app/Support/Audit/BranchAuditScope.php:43–51`): `access`, `schedules`, `appointments`, `doctor-settings`, `branches`, dan `auth` untuk dua aksi petugas. `medical-records` dan `medical-files` tidak pernah diberi baris cabang (`NEVER_LOG_NAMES`, `:25`) dan disaring lagi saat dibaca Admin.
- Catatan tanpa cabang (mis. `system-settings`, `patients`, `reports`, `consents`, `whatsapp`, `tooth-conditions`, `treatments`) tidak punya baris cabang dan tidak tampil bagi Admin cabang.

### 2.2 Penentu pasangan praktik (`activity_log_practices`)

`ResolveActivityPracticePairs::handle` (`app/Actions/Audit/ResolveActivityPracticePairs.php:25–45`), hanya untuk jenis di `PracticeAuditScope::matches` (`app/Support/Audit/PracticeAuditScope.php:53–56`):

| Jenis | Pasangan (dokter, cabang) | Sumber |
|---|---|---|
| `medical-records` | Dokter dan cabang kunjungan subjek (subjek Kunjungan, Catatan medis, atau Permintaan perubahan medis); `view_cross_doctor_history` menambah dokter pada `properties.doctor_ids` dengan cabang kunjungan yang sama | `:126–155` |
| `medical-files` | Dokter dan cabang dari `properties.visit_id` | `:37,161–171` |
| `doctor-settings` | `properties.doctor_id` (atau subjek Dokter), cabang NULL | `:97–105` |
| `appointments` | Dokter dan cabang sesi dari `appointment_session_id` (juga `before`/`after`) | `:79–91` |
| `update_doctor_branches` (`access`) | `scope.doctor_id` × setiap `branch_ids` pada `before` dan `after` | `:111–120` |
| Lainnya (`schedules`, aksi `access` praktik lain) | `scope.doctor_id` + `scope.branch_id`, atau `doctor_id` + `branch_id` di properti; jika tidak ada, sesi subjek | `:51–73` |

- Hasil dinormalisasi unik dan terurut; `$verify` membuang pasangan yang dokter atau cabangnya tidak ada (`:177–194`).
- Sumbernya selalu tersimpan di catatan atau tidak berubah (properti, sesi, kunjungan), sehingga isi ulang boleh mengisi semua jenis.
- Lingkup lihat dokter dan asisten memakai tabel ini: [backend.md](backend.md) §4.2.

### 2.3 Keunikan dan duplikat

- `UNIQUE (activity_log_id, branch_id)` melindungi `activity_log_branches`; penulisan memakai `insertOrIgnore`, isi ulang idempoten.
- `UNIQUE alp_log_doctor_branch_unique` **tidak mencegah duplikat** saat `branch_id` NULL (MySQL memperlakukan NULL sebagai nilai berbeda dalam indeks unik). Karena itu penulis mengisi pasangan sekali per catatan (`DB::table('activity_log_practices')->insert`, `LogActivityWithBranches.php:57–59`) dan isi ulang hanya memproses catatan yang belum punya baris sama sekali (`whereNotExists`).

### 2.4 Isi ulang catatan lama

- `BackfillActivityLogBranches`: hanya jenis operasional cabang yang cabangnya pasti (`certainOnly`: aturan 1–6); idempoten; batch 500 dengan `chunkById`; tidak menyentuh `medical-*`; tidak menghapus apa pun (`app/Actions/Audit/BackfillActivityLogBranches.php`).
- `BackfillActivityLogPractices`: semua jenis `PracticeAuditScope` yang belum punya baris; batch 500; tidak menghapus apa pun.
- Keduanya dipanggil satu kali oleh migrasi `2026_11_18_100100` dan `2026_11_19_100100`; `down()` kosong karena tabel dibuang oleh migrasi pembuatnya.

### 2.5 Isi catatan

- Properti tidak boleh memuat password, OTP, token, kode reset, hash, IP, nomor HP, QR, atau URL; aksi berobjek klinis tidak memuat isi klinis ([spec.md](spec.md) §4.3). `AuditLogResource` menambah lapisan kedua: kunci yang namanya memuat `password`, `otp`, `token`, `secret`, atau `hash` dibuang saat dibaca.
- Catatan tidak diubah setelah ditulis; tidak ada route ubah atau hapus ([backend.md](backend.md) §1).
- Kelompok `log_name` yang ditulis aplikasi: 16 (`lang/id/audit-log.php`, `logs`); tabel kelompok dan masa simpan: [spec.md](spec.md) §6.1.

## 3. Transaksi & locking

- Penulisan catatan dan baris penghubung terjadi di titik yang sama: `LogActivityWithBranches::save` memanggil `parent::save()`, lalu `saveBranches` dan `savePractices` (`app/Support/Audit/LogActivityWithBranches.php:20–31`). `LogActivityWithBranches` tidak membuka transaksi sendiri; bila penulis log dipanggil di dalam transaksi, rollback membatalkan catatan dan baris penghubungnya.
- Setiap Action domain lain menulis catatan di dalam transaksi perubahannya sendiri; gagal tulis audit membatalkan perubahan ([spec.md](spec.md) §4.3).
- Ekspor laporan: berkas dibuat lebih dulu, lalu satu catatan `reports` ditulis dalam `DB::transaction` sebelum isi berkas dikembalikan (`app/Actions/Reports/ExportOperationalReport.php:54–60`). Gagal render = tidak ada log; gagal tulis log = tidak ada berkas.
- Pembacaan laporan dan halaman audit baca-saja; tidak ada penguncian baris. Laporan tidak menulis data pelayanan.
- Pembersihan: satu `DELETE` per jalan; baris penghubung ikut terhapus lewat cascade (tidak ada yatim; diuji [tests.md](tests.md) §2).

## 4. ERD mermaid domain

```mermaid
erDiagram
    ACTIVITY_LOG ||--o{ ACTIVITY_LOG_BRANCHES : "cascade"
    BRANCHES ||--o{ ACTIVITY_LOG_BRANCHES : "restrict"
    ACTIVITY_LOG ||--o{ ACTIVITY_LOG_PRACTICES : "cascade"
    DOCTORS ||--o{ ACTIVITY_LOG_PRACTICES : "restrict"
    BRANCHES |o--o{ ACTIVITY_LOG_PRACTICES : "restrict, branch_id boleh NULL"
    ACTIVITY_LOG {
        bigint id PK
        string log_name "nullable, indeks"
        text description
        string subject_type "nullable, polimorfik"
        bigint subject_id "nullable"
        string causer_type "nullable, polimorfik"
        bigint causer_id "nullable"
        json properties "nullable"
        timestamp created_at "indeks"
    }
    ACTIVITY_LOG_BRANCHES {
        bigint id PK
        bigint activity_log_id "FK, UK gabungan (activity_log_id, branch_id)"
        bigint branch_id "FK, UK gabungan"
    }
    ACTIVITY_LOG_PRACTICES {
        bigint id PK
        bigint activity_log_id "FK, UK gabungan alp_log_doctor_branch_unique"
        bigint doctor_id "FK, UK gabungan"
        bigint branch_id "FK nullable, UK gabungan"
    }
```

Hubungan polimorfik `subject` dan `causer` tidak punya FK, sehingga tidak digambar. Kunci unik `activity_log_branches` (`activity_log_id`, `branch_id`): `2026_11_18_100000_create_activity_log_branches_table.php:19`. Kunci unik `activity_log_practices` (`activity_log_id`, `doctor_id`, `branch_id`) bernama `alp_log_doctor_branch_unique`: `2026_11_19_100000_create_activity_log_practices_table.php:22`.

## 5. Seeder/factory terkait

- Izin `reports.view`, `reports.export`, dan `audit-log.view` dibuat oleh `database/seeders/RoleAndPermissionSeeder.php:32,33,38` dan diberikan ke role `assistant`, `doctor`, `admin`, `superadmin`. Matriks akses lengkap: [02-access-organization/spec.md](../02-access-organization/spec.md).
- Tidak ada seeder atau factory untuk `activity_log`, `activity_log_branches`, atau `activity_log_practices`. Test membuat catatan lewat `activity(...)->log(...)` atau `Spatie\Activitylog\Models\Activity` ([tests.md](tests.md) §3).
- Pengaturan masa simpan per kelompok tidak punya seeder: baris `audit_retention` dibuat saat Superadmin pertama kali mengubah satu kelompok; tanpa baris, dua belas kelompok bernilai bawaan 365 hari. Baris "Pengiriman WhatsApp" (kunci peta `whatsapp-deliveries`, bawaan 1 tahun) memakai baris `audit_retention` yang sama; milik [11-admin-settings/data.md](../11-admin-settings/data.md) §5.
