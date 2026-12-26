# Akses & organisasi — data

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: tabel, kolom, kunci, invarian, transaksi, dan seeder apa yang dimiliki domain akses & organisasi (klinik, cabang, dokter, cabang praktik, admin per cabang, undangan & penugasan asisten, role & permission). |
| Sumber kebenaran | `database/migrations/` (`*_create_clinics_table`, `*_create_branches_table`, `*_create_doctors_table`, `*_create_doctor_branches_table`, `*_create_admin_branches_table`, `*_create_doctor_assistant_invites_table`, `*_create_doctor_assistant_assignments_table`, `*_create_permission_tables`), `database/seeders/RoleAndPermissionSeeder.php`, `ClinicSeeder.php`, `DemoDataSeeder.php`, `database/factories/`, `app/Models/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [tests.md](tests.md), [../01-auth-account/data.md](../01-auth-account/data.md) (tabel `users`), [../../03-data-model.md](../../03-data-model.md) (aturan DB umum), [../03-schedule-sessions/data.md](../03-schedule-sessions/data.md) |

## 1. Tabel milik domain

Semua tabel di bawah dibuat oleh migrasi aplikasi kecuali lima tabel Spatie. Semua kolom `foreignId` memakai aksi hapus **restrict** (tidak ada cascade ke data klinik). Tidak ada hard delete data organisasi dari aplikasi.

### 1.1 `clinics`

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | | |
| `name` | varchar(150) | tidak | | Satu baris organisasi pilot. |
| `created_at`, `updated_at` | timestamp | ya | | |

Tidak ada kolom status. Indeks: hanya PK. Dirujuk oleh `branches.clinic_id`.

### 1.2 `branches`

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | | |
| `clinic_id` | bigint unsigned | tidak | | FK `clinics.id`, restrict. |
| `name` | varchar(150) | tidak | | Tidak unik di basis data. |
| `address` | text | ya | | |
| `contact_phone` | varchar(30) | ya | null | "Nomor kontak cabang": opsional, diisi Admin cabang (cabangnya) atau Superadmin. Disimpan seperti diketik setelah pangkas spasi tepi; hanya angka, spasi, tanda hubung, dan `+` di depan, 8–15 angka (aturan `App\Rules\ContactPhone`, [../11-admin-settings/spec.md](../11-admin-settings/spec.md) §4.A.2a). Kosong = cabang memakai kontak bantuan klinik. Nomornya tidak masuk audit. Penambahan: migrasi `2026_12_14_100000_add_contact_phone_to_branches.php`. |
| `timezone` | varchar(64) | tidak | `Asia/Jakarta` | Nama zona IANA. Nilai yang diterima aturan: `Asia/Jakarta`, `Asia/Makassar`, `Asia/Jayapura`; zona hanya boleh diganti bila cabang belum punya sesi mendatang ([spec-aturan-operasional.md §4.6](spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik)). Kolom tidak membatasi nilai di basis data; validasi aplikasi (`StoreBranchRequest`, `UpdateBranchRequest`, enum `BranchTimezone`) hanya menerima tiga zona itu. Dipakai untuk jam sesi cabang (lihat [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md)). |
| `is_active` | boolean | tidak | `true` | Cabang nonaktif tidak muncul di pilihan cabang aktif. |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks: PK dan indeks FK `clinic_id`. Dirujuk oleh `doctor_branches`, `admin_branches`, `doctor_assistant_invites`, `doctor_assistant_assignments`, dan tabel jadwal/sesi milik domain 03.

**Nomor kontak cabang** (`contact_phone`) adalah kolom opsional untuk kontak yang dipakai di teks pemberitahuan WhatsApp; kosong berarti memakai kontak bantuan klinik ([../11-admin-settings/spec.md](../11-admin-settings/spec.md) §4.A.2a). Istilah ini didefinisikan di [spec.md §6](spec.md#6-istilah--enum); pemakaian di pemberitahuan (pekerjaan terpisah) milik [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md).

### 1.3 `doctors`

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | | |
| `user_id` | bigint unsigned | tidak | | FK `users.id`, restrict, **unik** (satu akun satu profil dokter). |
| `display_name` | varchar(150) | tidak | | Nama yang dilihat pasien, mis. `drg. Heidi`. |
| `speciality` | varchar(100) | ya | | |
| `late_after_minutes` | smallint unsigned | ya | `null` | Toleransi pasien terlambat per dokter, satu nilai berlaku untuk semua pihak. `null` berarti belum dikonfigurasi (tidak ada nilai bawaan). Batas penyimpanan 1–65535; batas menurut jam praktik dokter ditegakkan Action dan dimiliki domain 03 (lihat [spec.md §4.7](spec-aturan-operasional.md#47-toleransi-pasien-terlambat-pengaturan-dokter)). |
| `is_active` | boolean | tidak | `true` | Status dokter global. |
| `created_at`, `updated_at` | timestamp | ya | | |

Riwayat perubahan `late_after_minutes` ada di log aktivitas kelompok `doctor-settings` (milik [../10-reports-audit/spec.md](../10-reports-audit/spec.md)), bukan di tabel ini.

### 1.4 `doctor_branches` (cabang praktik dokter)

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | | |
| `doctor_id` | bigint unsigned | tidak | | FK `doctors.id`, restrict. |
| `branch_id` | bigint unsigned | tidak | | FK `branches.id`, restrict. |
| `is_active` | boolean | tidak | `true` | `false` berarti praktik di cabang itu dilepas/dinonaktifkan; baris tidak dihapus. |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks unik `(doctor_id, branch_id)`. Menghubungkan kembali dokter ke cabang yang pernah dilepas mengaktifkan baris lama, tidak membuat baris baru.

### 1.5 `admin_branches` (cabang yang dipegang Admin)

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | | |
| `admin_user_id` | bigint unsigned | tidak | | FK `users.id`, restrict. |
| `branch_id` | bigint unsigned | tidak | | FK `branches.id`, restrict. |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks unik `(admin_user_id, branch_id)`. Tidak ada `is_active`: melepas cabang dari Admin = menghapus baris penghubung (satu-satunya penghapusan baris organisasi; bukan data medis). Baris hanya boleh ada untuk akun ber-role `admin`; pelepasan dan penambahan dicatat di audit (kelompok `access`).

### 1.6 `doctor_assistant_invites` (undangan asisten)

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | | |
| `doctor_id` | bigint unsigned | tidak | | FK `doctors.id`, restrict. |
| `branch_id` | bigint unsigned | tidak | | FK `branches.id`, restrict. |
| `created_by_user_id` | bigint unsigned | tidak | | FK `users.id`, restrict. Akun pembuat undangan: dokter pemilik, atau Admin cabang yang membuatnya untuk dokter itu ([spec-aturan-operasional.md §4.9](spec-aturan-operasional.md#49-undangan-asisten)). |
| `code_hash` | char(64) | tidak | | SHA-256 dari kode (huruf besar). **Unik.** Kode asli tidak pernah disimpan. |
| `expires_at` | timestamp | tidak | | |
| `max_uses` | smallint unsigned | tidak | | Dari `config('clinic.invite_max_uses')` = 1. |
| `used_count` | smallint unsigned | tidak | `0` | |
| `status` | varchar(20) | tidak | `pending` | Nilai: lihat [spec.md §6](spec.md#6-istilah--enum) (`InviteStatus`). |
| `created_at`, `updated_at` | timestamp | ya | | |

Status "Kedaluwarsa" tidak ditulis ke kolom oleh scheduler: status efektif dihitung saat dibaca (`pending` dan `expires_at` sudah lewat dianggap `expired`).

### 1.7 `doctor_assistant_assignments` (penugasan asisten)

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | | |
| `doctor_id` | bigint unsigned | tidak | | FK `doctors.id`, restrict. |
| `assistant_user_id` | bigint unsigned | tidak | | FK `users.id`, restrict. |
| `branch_id` | bigint unsigned | tidak | | FK `branches.id`, restrict. |
| `doctor_assistant_invite_id` | bigint unsigned | ya | `null` | FK `doctor_assistant_invites.id`, restrict. Undangan yang terakhir dipakai. |
| `status` | varchar(30) | tidak | `pending_configuration` | Nilai: lihat [spec.md §6](spec.md#6-istilah--enum) (`AssignmentStatus`). |
| `configured_at` | timestamp | ya | `null` | Diisi saat onboarding selesai. |
| `revoked_at` | timestamp | ya | `null` | Diisi saat dicabut. |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks unik `doctor_assistant_assignments_scope_unique` pada `(doctor_id, assistant_user_id, branch_id)` (nama diperpendek karena batas 64 karakter MySQL). Undangan ulang untuk pasangan yang pernah dicabut memakai **baris yang sama** (id dan `created_at` dipertahankan; status kembali `pending_configuration`, `configured_at` dan `revoked_at` dikosongkan). Tidak ada hard delete: pencabutan = status `revoked` + `revoked_at`.

### 1.8 Tabel Spatie Laravel Permission (tanpa perubahan dari paket)

`teams` dimatikan (`config/permission.php`). Nama tabel standar paket:

| Tabel | Kolom kunci | Kunci |
|---|---|---|
| `roles` | `id`, `name`, `guard_name`, timestamp | unik `(name, guard_name)` |
| `permissions` | `id`, `name`, `guard_name`, timestamp | unik `(name, guard_name)` |
| `model_has_roles` | `role_id`, `model_type`, `model_id` | PK ketiganya; FK `role_id` cascade |
| `model_has_permissions` | `permission_id`, `model_type`, `model_id` | PK ketiganya; FK `permission_id` cascade |
| `role_has_permissions` | `permission_id`, `role_id` | PK keduanya; kedua FK cascade |

Isi `roles` dan `permissions` ditetapkan seeder (lihat §5). Daftar role dan permission serta artinya ada di [spec.md §6](spec.md#6-istilah--enum). Cache izin Spatie dibersihkan oleh seeder dan oleh paket saat role/izin berubah.

`model_has_permissions` untuk `App\Models\User` selalu kosong: izin langsung per akun tidak ada dan tidak ada kode yang menulisnya. Baris yang dulu ada dilepas sekali oleh migration `2026_12_13_120000_release_all_direct_permissions_from_accounts` dengan satu audit `update_user_access` per akun tanpa pelaku, ditulis lewat pencatat aplikasi sehingga tautan cabang dan praktik ikut dibuat seperti catatan dari UI (D-579). Baris izin yang akunnya sudah tidak ada (yatim) tetap dilepas dan tetap dicatat satu `update_user_access` tanpa subjek dan tanpa pelaku, sehingga tanpa tautan cabang dan hanya terlihat Superadmin (D-579). Lihat [spec.md §4.1](spec.md#41-model-hak-akses).

### 1.9 Kolom `users` yang dipakai domain ini (tabel milik domain 01)

Definisi tabel `users` ada di [../01-auth-account/data.md](../01-auth-account/data.md). Domain ini membaca atau menulis:

| Kolom | Dipakai untuk |
|---|---|
| `account_status` | Menonaktifkan/mengaktifkan akun dari `admin/users` (nilai `AccountStatus`, didefinisikan di domain 01). |
| `is_primary_superadmin` (boolean, default `false`) | Penanda Superadmin utama; hanya diisi `app:create-superadmin` dan `DemoDataSeeder`. Tidak ada di `#[Fillable]`. |
| `must_change_password` | `true` untuk akun yang dibuat Superadmin/Admin (sandi sementara). |
| `phone` | Superadmin mengganti nomor HP akun **nonaktif** (keunikan global dijaga basis data). |
| `created_for_branch_id` (bigint unsigned, null) | Cabang pembuat akun asisten buatan Admin cabang (D-627). FK `branches.id`, restrict; akun lama dan akun buatan Superadmin berisi null. Dipakai `UserPolicy::inBranchScope` dan `ListUsers` sebagai satu-satunya penanda lingkup bagi asisten yang belum punya penugasan. Definisi kolom lengkap ada di [../01-auth-account/data.md](../01-auth-account/data.md). |

### 1.10 Jam buka cabang

Dua tabel jam buka cabang, dibuat migration `2026_12_15_100000_create_branch_opening_hours_table.php` dan `2026_12_15_100100_create_branch_opening_exceptions_table.php`. Aturan, hak, dan layar ada di [spec-aturan-operasional.md §4.14](spec-aturan-operasional.md#414-jam-buka-cabang) dan [ui.md §2.7](ui.md#27-pengaturan-jam-buka-cabang). Aturan "semua sesi di dalam jam buka" dimiliki [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md). Jam dan tanggal disimpan sebagai jam dan tanggal lokal cabang, seperti `practice_schedules` dan `schedule_exceptions` di [../03-schedule-sessions/data.md](../03-schedule-sessions/data.md#1-tabel-milik-domain). Semua FK memakai aksi hapus **restrict**. Model `BranchOpeningHour` dan `BranchOpeningException` (`#[Fillable]`, jam dibaca dan ditulis `HH:MM` lewat cast `App\Casts\HourMinute`), relasi `Branch::openingHours()` dan `Branch::openingExceptions()`.

Tabel `branch_opening_hours` (jam buka mingguan):

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | | |
| `branch_id` | bigint unsigned | tidak | | FK `branches.id`, restrict. |
| `day_of_week` | tinyint unsigned | tidak | | ISO 1–7, sama dengan `practice_schedules.day_of_week`. |
| `opens_at`, `closes_at` | time | tidak | | Jam lokal cabang; `closes_at` setelah `opens_at`. |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks unik `(branch_id, day_of_week)`: satu baris jam buka per cabang per hari.

Tabel `branch_opening_exceptions` (pengecualian per tanggal):

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | | |
| `branch_id` | bigint unsigned | tidak | | FK `branches.id`, restrict. |
| `date` | date | tidak | | Tanggal lokal cabang. |
| `is_closed` | boolean | tidak | `true` | `true` berarti tutup atau libur; `false` berarti buka dengan jam di kolom berikutnya. |
| `opens_at`, `closes_at` | time | ya | `null` | Terisi bila `is_closed` `false` (buka lebih lama); `null` bila tutup. |
| `reason` | varchar(255) | ya | `null` | Keterangan bebas, seperti pengecualian jadwal. |
| `created_by_user_id` | bigint unsigned | tidak | | FK `users.id`, restrict. Pembuat pengecualian. |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks unik `(branch_id, date)`: satu pengecualian per cabang per tanggal.

Hari tanpa baris jam buka berarti tutup, dan cabang tanpa baris jam buka mingguan sama sekali berstatus "belum diatur", juga bila punya pengecualian ([spec-aturan-operasional.md §4.14](spec-aturan-operasional.md#414-jam-buka-cabang)). Baris pengecualian boleh diubah atau dihapus selama `date` belum lewat (menurut tanggal lokal cabang, hari ini masih boleh); yang sudah lewat tidak diubah ([backend.md §1.4](backend.md#14-jam-buka-cabang)). Penyimpanan jam mingguan menulis tujuh hari sekaligus: hari tutup tidak punya baris, dan simpan tanpa perubahan tidak menyentuh baris maupun `updated_at`. Keadaan sekarang pada pengecualian jadwal di domain 03: hanya disimpan dan diubah, tanpa hapus (`routes/staff.php:105–106`). Akibat ke sesi milik [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md). Mengubah jam buka membatalkan sesi kosong mendatang di luar jam buka baru dan menandai yang berpasien (domain 03, D-682..D-684); kartu "perlu ditangani" untuk sesi berpasien yang terkena sudah ada ([../04-booking/ui.md](../04-booking/ui.md#27-dashboard-petugas-staffdashboard) butir 1a). Satu-satunya pembaca tabel ini untuk aturan sesi adalah kelas `App\Support\BranchOpeningHours` (metode `forDate`, `forLoadedDate`, `weeklyForDay`, dan `isNarrowedOn`, tiga metode pertama menghasilkan tiga keadaan: belum diatur, tutup, buka beserta jam lokal dan rentang UTC, sedangkan `isNarrowedOn` menjawab apakah jam buka tanggal itu menyempit, termasuk diisi pertama kali; tanpa cache). Pemakainya `SaveSession` (jam sesi dan lama sesi), `SavePracticeSchedule` (juga untuk baris onboarding), `PracticeScheduleSlots` (penyaring generator), dan `ReconcileAffectedSessions` (dipanggil `ChangeBranchOpening`) ([../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#jam-buka-cabang-dan-horizon-sesi), D-647, D-674..D-680).

## 2. Invarian

1. Satu akun paling banyak satu profil `doctors` (`user_id` unik).
2. Satu pasangan dokter–cabang paling banyak satu baris `doctor_branches`; satu Admin–cabang paling banyak satu baris `admin_branches`; satu `(dokter, asisten, cabang)` paling banyak satu penugasan.
3. Cabang praktik dokter, status dokter, dan status cabang adalah tiga bendera terpisah. Praktik sah bila ketiganya aktif (`doctor_branches.is_active`, `doctors.is_active`, `branches.is_active`); dokter nonaktif menutup praktiknya di semua jalur, dan predikat `User::canOperatePractice` disamakan dengan scope `DoctorBranch::scopeOperableBy`. Superadmin dikecualikan di kedua jalur. Rincian jalur di [spec-aturan-operasional.md §4.5](spec-aturan-operasional.md#45-dokter-asisten-dan-akun-berperan-ganda).
4. Admin tanpa baris `admin_branches` (dan tanpa role lain) ditolak semua kemampuan (lihat [spec.md §4.3](spec.md#43-admin-cabang)).
5. Role `doctor` dan `patient` tidak diubah dari `admin/users`: dijaga oleh data terkait (profil dokter, profil pasien). Role `assistant` tidak dapat dicabut dari akun yang masih memiliki penugasan `active` atau `pending_configuration`.
6. Selalu ada paling sedikit satu Superadmin aktif: perubahan yang menghabiskan Superadmin aktif ditolak.
7. Kode undangan: 8 karakter dari alfabet `ABCDEFGHJKLMNPQRSTUVWXYZ23456789`, hanya hash SHA-256 yang disimpan; `used_count` tidak melebihi `max_uses`.
8. Pelepasan cabang praktik atau penonaktifan dokter ditolak bila masih ada jadwal rutin aktif di cabang itu (hanya pelepasan cabang) atau pendaftaran belum selesai pada sesi yang belum berakhir (status `PendingApproval`, `Registered`, `Waiting`, `InService`, `Late`).
9. `users.created_for_branch_id` hanya menjadi lingkup akun asisten yang belum pernah punya baris `doctor_assistant_assignments` (status apa pun) di cabang mana pun; begitu ada satu baris penugasan penanda itu tidak dipakai lagi selamanya, akun yang semua penugasannya `revoked` tidak kembali ke cabang pembuat, dan kolom tidak dikosongkan (D-627).
10. Penghapusan baris: tidak ada penghapusan cabang, dokter, cabang praktik, undangan, atau penugasan. Pengecualian: baris `admin_branches` dihapus saat cabang dilepas dari Admin (baris izin langsung Spatie dilepas sekali oleh migration pada butir `model_has_permissions` di atas), baris `branch_opening_exceptions` dihapus saat pengecualian jam buka dihapus, dan baris `branch_opening_hours` untuk hari yang ditandai tutup dihapus saat jam buka mingguan disimpan; ketiganya bukan data medis ([spec-aturan-operasional.md §4.14](spec-aturan-operasional.md#414-jam-buka-cabang)).

## 3. Transaksi & locking

Semua Action tulis memakai `DB::transaction`. Urutan kunci (`lockForUpdate`) mencegah balapan:

| Operasi | Yang dikunci (berurutan) |
|---|---|
| Ubah cabang | baris `branches` target |
| Simpan jam buka mingguan, tambah/ubah/hapus pengecualian jam buka | baris `doctors` yang punya sesi mendatang di cabang itu (kunci bersama, urut id; id dibaca sebelum transaksi), lalu baris `branches` target, lalu (untuk ubah dan hapus pengecualian) baris pengecualian itu, dan terakhir sesi yang terkena (`NOWAIT`, urut id; domain 03, D-688) |
| Buat dokter | transaksi tunggal: akun `users` + role + `doctors` + `doctor_branches` + dua audit |
| Ubah cabang praktik dokter (set penuh) | baris `doctors`, lalu semua `doctor_branches` dokter itu |
| Aktif/nonaktif praktik di satu cabang | baris `doctors` (kunci bersama), lalu baris `doctor_branches` pasangan itu |
| Ubah status dokter | baris `doctors` |
| Ubah role/cabang Admin | baris `users` target, lalu `admin_branches` target, cabang yang dikirim, dan penugasan asisten target (saat mencabut role asisten); Superadmin aktif lain dikunci saat mencabut role Superadmin |
| Ubah status akun | baris `users` target (+ Superadmin aktif lain bila target Superadmin) |
| Ganti HP akun nonaktif | baris pasien diri sendiri target, lalu baris `users` target ([01 data §3](../01-auth-account/data.md#3-transaksi--locking)) |
| Buat undangan | baris `doctors` (kunci bersama; id dibaca sebelum transaksi), lalu baris `doctor_branches` pasangan dokter+cabang |
| Terima undangan | baris undangan (berdasarkan hash), lalu baris `doctors` (kunci bersama), lalu `doctor_branches` pasangan, lalu penugasan `(dokter, asisten, cabang)`. Kunci pasangan praktik juga menyerialkan dua kode berbeda bagi asisten yang sama |
| Cabut undangan | baris undangan |
| Cabut penugasan | baris `doctors` (kunci bersama), lalu baris penugasan, lalu semua delegasi edit medis `Active` pada pasangan yang sama (urut id) |
| Selesaikan onboarding | baris `doctors`, lalu baris `branches` cabang penugasan (kunci bersama, supaya diserialkan dengan Action jam buka yang mengunci baris itu; domain 03, D-680), lalu `doctor_branches` pasangan, lalu penugasan |

Ubah cabang praktik, aktif/nonaktif praktik, buat undangan, terima undangan, cabut penugasan, dan onboarding mengunci dokter sebelum praktik dan penugasan, karena catatan aktivitas tiap jalur menyisipkan baris berkunci asing ke `doctors`. Jalur yang memegang praktik atau penugasan lebih dulu akan saling menunggu dengan ubah cabang praktik atau onboarding, dan MySQL membatalkan salah satunya. Test: `tests/Concurrency/ParallelPracticeLockOrderTest.php`.

Setiap tulisan menghasilkan baris audit dalam transaksi yang sama (atomik); perubahan yang tidak mengubah nilai (no-op) tidak ditulis dan tidak diaudit. Aturan umum transaksi & locking: [../../03-data-model.md](../../03-data-model.md).

## 4. ERD domain

```mermaid
erDiagram
    clinics ||--o{ branches : "clinic_id (restrict)"
    users ||--o| doctors : "user_id unik"
    doctors ||--o{ doctor_branches : "doctor_id"
    branches ||--o{ doctor_branches : "branch_id"
    users ||--o{ admin_branches : "admin_user_id"
    branches ||--o{ admin_branches : "branch_id"
    branches |o--o{ users : "created_for_branch_id"
    doctors ||--o{ doctor_assistant_invites : "doctor_id"
    branches ||--o{ doctor_assistant_invites : "branch_id"
    users ||--o{ doctor_assistant_invites : "created_by_user_id"
    doctors ||--o{ doctor_assistant_assignments : "doctor_id"
    branches ||--o{ doctor_assistant_assignments : "branch_id"
    users ||--o{ doctor_assistant_assignments : "assistant_user_id"
    doctor_assistant_invites ||--o{ doctor_assistant_assignments : "doctor_assistant_invite_id (null)"
    users ||--o{ model_has_roles : "model_id"
    roles ||--o{ model_has_roles : "role_id (cascade)"
    roles ||--o{ role_has_permissions : "role_id (cascade)"
    permissions ||--o{ role_has_permissions : "permission_id (cascade)"
    permissions ||--o{ model_has_permissions : "permission_id (cascade)"
```

Atribut kunci: `branches(name, address, timezone, is_active)`, `doctors(display_name, speciality, late_after_minutes, is_active)`, `doctor_branches(is_active)`, `doctor_assistant_invites(code_hash, expires_at, max_uses, used_count, status)`, `doctor_assistant_assignments(status, configured_at, revoked_at)`.

Dua tabel jam buka cabang (§1.10) tidak digambar di ERD ini; relasinya hanya ke `branches` (`branch_id`, restrict) dan, untuk pengecualian, ke `users` (`created_by_user_id`, restrict).

## 5. Seeder/factory terkait

| Seeder | Isi | Lingkungan |
|---|---|---|
| `RoleAndPermissionSeeder` | 5 role (`patient`, `assistant`, `doctor`, `admin`, `superadmin`) dan 19 permission beserta pemetaan role→permission (tabel di [spec.md §6](spec.md#6-istilah--enum)). Idempoten (`findOrCreate`), membersihkan cache izin. | semua |
| `ClinicSeeder` | Satu klinik `Klinik Dr. Edrizal Anis` dan satu cabang pilot bernama `config('clinic.pilot_branch_name')` (variabel lingkungan `CLINIC_PILOT_BRANCH_NAME`, bawaan `Cabang Utama`). Idempoten (`firstOrCreate`). | semua |
| `DatabaseSeeder` | Memanggil seeder di atas ditambah seeder domain lain; memanggil `DemoDataSeeder` hanya bila lingkungan `local`, `testing`, atau `staging`. | semua |
| `DemoDataSeeder` | Akun fiktif: 1 Superadmin (ditandai Superadmin utama), 1 Admin (cabang pilot), 2 dokter (profil `doctors` tanpa cabang praktik, `late_after_minutes` null), 2 asisten, 5 pasien; nomor memakai awalan fixture `62800000…`, nama dari Faker `id_ID` tanpa awalan. Sandi sementara bersama (nilai tidak ditulis di dokumen) dan wajib ganti. Idempoten per nomor. Berhenti diam-diam di luar tiga lingkungan itu. | `local`, `testing`, `staging` |

Akun Superadmin pertama **tidak** dibuat seeder: dibuat saat instalasi dengan `app:create-superadmin` (lihat [backend.md §6](backend.md#6-jobcommandnotificationscheduler)). Seeder hanya menyiapkan peran dan akun demo.

Factory:

| Factory | Perilaku |
|---|---|
| `ClinicFactory`, `BranchFactory` | Nama Faker `id_ID`; cabang `Asia/Jakarta`, aktif. |
| `DoctorFactory` | Membuat akun + memberi role `doctor`; `display_name` `drg. <nama>`, `late_after_minutes` null, aktif, tanpa cabang praktik. |
| `DoctorBranchFactory` | Pasangan dokter–cabang aktif. |
| `DoctorAssistantInviteFactory` | Undangan `pending`, masa berlaku bawaan, `max_uses` dari konfigurasi, pembuat = akun dokter. |
| `DoctorAssistantAssignmentFactory` | Penugasan `pending_configuration`; memberi role `assistant` ke akun asisten. |
| `UserFactory::adminOf(Branch ...)` | Role `admin` + baris `admin_branches`. |
| `UserFactory::doctor()` | Profil dokter untuk akun. |
| `UserFactory::assistantOf(Doctor, Branch)` | Penugasan `active` dengan `configured_at` terisi. |
| `UserFactory::primarySuperadmin()` | Superadmin utama. |
| `BranchOpeningHourFactory` | Satu hari jam buka mingguan: Senin 08:00–17:00 untuk cabang baru; kolom bisa ditimpa. |
| `BranchOpeningExceptionFactory` | Pengecualian tutup besok untuk cabang baru dengan pembuat akun baru; state `open($opensAt, $closesAt)` untuk buka lebih lama. |

Kontrak factory dan pola test: [../../06-testing.md](../../06-testing.md). Seeder jadwal demo milik [../03-schedule-sessions/data.md](../03-schedule-sessions/data.md).
