# 05 — Backend Schema (Spesifikasi Database)

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; 4 Des 2026 — §6 seeder demo lebih realistis [D-393] |
| Penyelarasan | 24 Nov 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276] |
| Database | MySQL 8.4 LTS, `utf8mb4` / `utf8mb4_unicode_ci` [D-06] |
| Sumber | PRD §9 (status [USUL TEKNIS] di PRD), disesuaikan dengan usulan DL-xx di `10-decision-log.md` |
| Relasi visual | `04-erd.md` |
| Nama enum & label | `11-glossary.md` |

> Dokumen ini adalah **kontrak migration**. Developer/AI tidak boleh menambah tabel atau kolom yang tidak tertulis di sini tanpa memperbarui dokumen ini dan decision log terlebih dahulu.

## 1. Aturan umum

1. **Nama** tabel jamak snake_case, kolom snake_case, bahasa Inggris [D-01]. Foreign key `<model_singular>_id`; untuk FK ke `users` dengan peran khusus pakai `<peran>_user_id` (mis. `created_by_user_id`, `assistant_user_id`) agar maknanya jelas.
2. **Primary key** `id` = `$table->id()` (unsigned bigint auto increment), kecuali disebut lain.
3. **Timestamps** `created_at`/`updated_at` = `$table->timestamps()` di semua tabel kecuali disebut lain.
4. **Waktu disimpan UTC** (`APP_TIMEZONE=UTC`, `config/app.php` `timezone` = `UTC`). Konversi ke zona cabang (`branches.timezone`, pilot `Asia/Jakarta`) hanya saat menampilkan/menerima input [PRD §9.3].
5. **Enum** disimpan sebagai kolom `string` (bukan tipe `ENUM` MySQL) + cast ke PHP backed enum di model [DL-04]. Alasan: menambah nilai enum tidak butuh `ALTER TABLE`.
6. **Boolean** aktif/nonaktif memakai `is_active` (bukan kolom `status` string) bila hanya dua kondisi.
7. **Tidak ada hard delete** untuk data pelayanan & medis: `patients`, `appointments`, `appointment_events`, `visits`, `medical_records`, `odontogram_entries`, `periodontal_measurements` [D-253], `follow_ups`, `media` medis, `consents` [PRD §9.3]. Tidak memakai `SoftDeletes` juga (YAGNI) — data dinonaktifkan lewat `is_active`/status. Retensi menunggu [TERBUKA OQ-10].
8. **Foreign key** selalu dibuat (`foreignId()->constrained()`), default `restrictOnDelete()` kecuali disebut lain. Tidak ada `cascadeOnDelete` pada data medis.
9. **Panjang string** ditulis eksplisit agar indeks efisien.
10. Satu migration = satu tabel (kecuali FK sirkular, lihat §4.11). Nama file mengikuti `php artisan make:migration create_<table>_table`.

## 2. Tabel bawaan starter kit & paket

| Tabel | Asal | Tindakan |
|---|---|---|
| `users` | Starter kit | **Diubah** (lihat §3.1) |
| `password_reset_tokens` | Starter kit | **Dihapus** — reset password via OTP (`otp_challenges`, §4.10) atau kode reset manual (`manual_password_resets`, §4.10a [D-36]), bukan link email [DL-01]. Konfigurasi broker usang `auth.defaults.passwords`, `auth.passwords`, dan `fortify.passwords` dihapus di MT-T10.0-01 setelah fitur Fortify reset terbukti nonaktif dan tidak ada pemakai broker aplikasi; `password_timeout` tetap untuk konfirmasi password |
| `sessions` | Starter kit | Dipakai (session driver `database`) |
| `cache`, `cache_locks` | Starter kit | Dipakai (cache driver `database`; dibutuhkan juga oleh rate limiter) |
| `jobs`, `job_batches`, `failed_jobs` | Starter kit | Dipakai (`QUEUE_CONNECTION=database`) [PRD §8.5] |
| `passkeys` | Starter kit | **Dihapus** [DL-01] |
| Kolom `two_factor_*` di `users` | Starter kit | **Dihapus** [DL-01] |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | spatie/laravel-permission | Migration dari paket, tidak diubah |
| `activity_log` | spatie/laravel-activitylog | Migration dari paket, tidak diubah. Ditambah migration terpisah `2026_11_14_210000_add_created_at_index_to_activity_log_table.php`: indeks `activity_log_created_at_index` pada `created_at` [D-220 (5), D-226] (dipakai urutan terbaru + filter rentang tanggal halaman audit, dan pembersihan `created_at < batas`; InnoDB otomatis menyertakan PK `id` sehingga `ORDER BY created_at DESC, id DESC` dilayani indeks ini). Indeks gabungan `log_name + created_at` belum ditambah (diukur di uji beban T9.2). Baris `log_name` `medical-records`/`medical-files` tidak pernah dihapus pembersihan [07 §7] [ditambah D-244 butir 5, MT-T10.4-04: tabel penghubung `activity_log_branches`, lihat §3.9; tabel ini sendiri tidak diubah] |
| `media` | spatie/laravel-medialibrary | Migration dari paket, tidak diubah |
| `notifications` | Laravel (`php artisan make:notifications-table`) | Notifikasi in-app [PRD LIVE-01]; migration dibuat di tiket T3.4 [D-28] |

## 3. Tabel akun & organisasi

### 3.1 `users` (diubah dari starter kit) [PRD §9.1, DL-20]

| Kolom | Tipe Laravel | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `name` | `string(150)` | | | Nama lengkap (label UI "Nama lengkap") |
| `phone` | `string(20)` | | | Selalu hasil normalisasi `62…` [DL-14]; **unique** |
| `password` | `string` | | | Hash (cast `hashed`) |
| `must_change_password` | `boolean` | | `false` | `true` untuk akun dibuat petugas [PRD AUTH-06] |
| `account_status` | `string(20)` | | `active` | `AccountStatus` |
| `is_primary_superadmin` | `boolean` | | `false` | Penanda **Superadmin utama** [D-220 (1), D-221 a]; tepat setelah `account_status`; **bukan** `#[Fillable]` (diisi eksplisit oleh `app:create-superadmin`, `DemoDataSeeder`, dan migration); tanpa unique index; tidak dapat diubah dari aplikasi |
| `last_login_at` | `timestamp` | ✓ | | |
| `remember_token` | `rememberToken()` | ✓ | | |
| timestamps | | | | |

- Kolom `email`, `email_verified_at`, `two_factor_*` dihapus [DL-01]. Riwayat: MT-T1.2-01 membuat `email` nullable [D-34], lalu MT-T1.6-01 menghapusnya beserta unique index melalui migration baru `2026_11_08_000000_drop_email_from_users_table.php` [D-29, D-60]; migration kit dan migration transisi tetap utuh. `down()` mengembalikan kolom nullable dan unique index, tanpa mengembalikan nilai lama.
- `is_primary_superadmin`: migration `2026_11_14_090000_add_is_primary_superadmin_to_users_table.php` menambah kolom lalu menandai Superadmin (role `superadmin`, guard `web`, status apa pun) ber-id terkecil bila ada dan belum ada akun bertanda [D-221 b]. `down()` menghapus kolom. Aturan aksi per pelaku: `03-system-design.md` §2.2.
- `phone` unique global (termasuk akun nonaktif). Bila nomor perlu dipakai ulang, Superadmin mengganti nomor akun nonaktif terlebih dahulu (aksi sensitif, diaudit) [DL-20] **[Diperbarui D-237 butir 2, D-248, MT-T10.7-01/-02, 18 Nov 2026]** fitur ini **sudah ada**: `PATCH /admin/users/{user}/phone` (Superadmin, akun nonaktif, alasan wajib, diaudit tanpa nomor); `phone` tetap unique global, `users.phone` dan kontak pasien `self` berubah dalam satu transaksi, dan nomor lama langsung bebas dipakai mendaftar (kontrak: 03 §2.2).

### 3.2 `clinics`

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `name` | `string(150)` | | Seed: "Klinik Dr. Edrizal Anis" |
| timestamps | | | |

Pilot hanya satu baris [PRD SCHED-01]. Kolom `status` dari PRD tidak dibuat (YAGNI) [DL-27].

### 3.3 `branches`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `clinic_id` | `foreignId` → `clinics` | | | |
| `name` | `string(150)` | | | |
| `address` | `text` | ✓ | | |
| `timezone` | `string(64)` | | `Asia/Jakarta` | Zona IANA |
| `is_active` | `boolean` | | `true` | |
| timestamps | | | | |

### 3.4 `doctors`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `user_id` | `foreignId` → `users` | | | **unique** — satu user satu profil dokter |
| `display_name` | `string(150)` | | | Nama tampil, mis. "drg. Heidi Mariska" |
| `speciality` | `string(100)` | ✓ | | |
| `late_after_minutes` | `unsignedSmallInteger` | ✓ | | Toleransi keterlambatan. `null` = belum dikonfigurasi; **tidak ada default** [PRD §7.5]. Validasi ≥ 1 |
| `is_active` | `boolean` | | `true` | |
| timestamps | | | | |

Riwayat perubahan `late_after_minutes` dicatat oleh activitylog (log name `doctor-settings`) — tabel `doctor_setting_changes` PRD tidak dibuat [DL-17].

### 3.5 `doctor_branches`

| Kolom | Tipe | Null | Default |
|---|---|:-:|---|
| `id` | `id()` | | |
| `doctor_id` | `foreignId` → `doctors` | | |
| `branch_id` | `foreignId` → `branches` | | |
| `is_active` | `boolean` | | `true` |
| timestamps | | | |

Unique: `(doctor_id, branch_id)`.

[D-222, D-229] `is_active` pasangan dipakai sebagai **pelepasan cabang praktik**: Superadmin melepas cabang dengan `is_active = false` (baris tidak dihapus; riwayat pasangan, sesi, jadwal, dan penugasan asisten tetap merujuk `(doctor_id, branch_id)`); menghubungkan kembali mengaktifkan baris yang sama (unique menjamin tidak ada baris ganda). Pasangan nonaktif ditolak oleh `scopeOperableBy`, `GenerateSessions`, dan `canOperatePractice` (D-82). Tanpa migration.

### 3.6 `doctor_assistant_invites` [PRD §4.3]

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `doctor_id` | `foreignId` → `doctors` | | | |
| `branch_id` | `foreignId` → `branches` | | | |
| `created_by_user_id` | `foreignId` → `users` | | | |
| `code_hash` | `char(64)` | | | SHA-256 dari kode join; **unique**. Kode asli hanya ditampilkan sekali ke dokter |
| `expires_at` | `timestamp` | | | Waktu buat + masa berlaku pilihan dokter (1–30 hari, bawaan 7) [D-23] |
| `max_uses` | `unsignedSmallInteger` | | | Selalu `1` (sekali pakai) dari `config('clinic.invite_max_uses')` [D-23] |
| `used_count` | `unsignedSmallInteger` | | `0` | |
| `status` | `string(20)` | | `pending` | `InviteStatus` |
| timestamps | | | | |

Masa berlaku dipilih dokter saat membuat undangan: 1–30 hari, bawaan 7 hari; satu kode hanya untuk 1 asisten [D-23, menjawab sebagian OQ-08]. Nilai diambil dari `config/clinic.php` (`invite_valid_days_default`, `invite_valid_days_min`, `invite_valid_days_max`, `invite_max_uses`), bukan hardcode. Kolom `max_uses`/`used_count` tetap ada; schema tidak berubah.

[D-83, MT-T2.4-01] Kode 8 karakter alfabet `ABCDEFGHJKLMNPQRSTUVWXYZ23456789`, sumber `random_int`, hanya hash SHA-256 tersimpan. Kode polos hanya respons JSON 201 `no-store` saat dibuat, tanpa session/props/log; field input `code` global dikecualikan dari old input. Expired adalah status **efektif** untuk Pending bila `expires_at <= now()`, dihitung Resource saat dibaca tanpa menulis database; Accepted/Revoked tidak berubah. Penerimaan dan pencabutan memakai transaksi + `lockForUpdate` invite; accept juga mengunci pasangan `doctor_branches` sebelum lookup assignment. Sukses menerima → Accepted dan used_count naik sekali. Kontrak endpoint/props/teks/CSRF/audit lengkap di system design §2.2.

### 3.7 `doctor_assistant_assignments` [PRD ACCESS-04/05]

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `doctor_id` | `foreignId` → `doctors` | | | |
| `assistant_user_id` | `foreignId` → `users` | | | |
| `branch_id` | `foreignId` → `branches` | | | |
| `doctor_assistant_invite_id` | `foreignId` → `doctor_assistant_invites` | ✓ | | Invite yang dipakai |
| `status` | `string(30)` | | `pending_configuration` | `AssignmentStatus` |
| `configured_at` | `timestamp` | ✓ | | Diisi saat onboarding toleransi + jadwal selesai |
| `revoked_at` | `timestamp` | ✓ | | |
| timestamps | | | | |

Unique: `(doctor_id, assistant_user_id, branch_id)`. Undangan ulang setelah dicabut **mengaktifkan kembali baris yang sama** (status → `pending_configuration`), tidak membuat baris baru. Toleransi **tidak** disimpan di sini [PRD Q42].

[D-83] Penerimaan ulang Revoked memperbarui FK undangan dan mengosongkan `configured_at`/`revoked_at`, mempertahankan ID serta `created_at` asli. Assignment Active/PendingConfiguration yang sudah ada ditolak tanpa memakai kode atau mengubah assignment. Lock pasangan praktik menyerialkan dua kode berbeda untuk scope yang sama; unique tetap pengaman database. Tidak ada perubahan kolom/constraint/migration pada MT-T2.4-01.

Nama unique index: `doctor_assistant_assignments_scope_unique` (nama bawaan Laravel melebihi batas identifier MySQL 64 karakter; disetujui orchestrator MT-T2.1-02).

[D-86, MT-T2.7-01 bagian A] Pencabutan Active/PendingConfiguration mengisi status Revoked dan `revoked_at = now()` UTC, mempertahankan `configured_at`, FK undangan dan `created_at`. Action mengunci/membaca ulang assignment; seluruh delegasi medis Active pada `(doctor_id, assistant_user_id, branch_id)` yang sama ikut Revoked dengan timestamp sama, termasuk delegasi kedaluwarsa. Semua perubahan dan audit access berada dalam satu transaksi; tidak hard delete. Pencabutan ulang ditolak tanpa perubahan/audit baru. Scope lain/akun/role/permission/undangan tetap; undangan ulang tidak menghidupkan delegasi lama. Tidak ada perubahan kolom/constraint/migration. Kontrak HTTP/audit lengkap di system design §2.2.

### 3.8 `admin_branches` [D-242 butir 1, D-244 butir 1, MT-T10.1-02]

Kaitan Admin ↔ cabang (satu Admin boleh memegang satu atau lebih cabang; ditetapkan Superadmin dari `admin/users`).

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `admin_user_id` | `foreignId` → `users` | | `restrictOnDelete` |
| `branch_id` | `foreignId` → `branches` | | `restrictOnDelete` |
| timestamps | | | |

- Unik `(admin_user_id, branch_id)`; **tanpa** kolom `is_active` dan tanpa model penghubung. Relasi `User::adminBranches()` / `Branch::admins()` (`BelongsToMany` `withTimestamps`), helper `User::administersBranch(Branch|int)` (relasi dimuat sekali per instance), `User::isAdminWithoutBranch()`, `User::isBranchScopedAdmin()` (role `admin` bukan Superadmin), state `UserFactory::adminOf(...)` (tanpa argumen = Admin tanpa cabang).
- Hanya akun ber-role `admin` yang memiliki baris. Melepas kaitan (role admin dicabut atau cabang dilepas lewat `sync()`) menghapus baris penghubung — **bukan data medis** — dan diaudit pada `update_user_access` (`before/after.branches`). Cabang nonaktif yang sudah terkait dipertahankan; cabang baru hanya dari cabang aktif.
- **Migration data P8** `2026_11_17_130000_release_direct_permissions_from_admin_accounts.php` [D-244 P8, MT-T10.2-01]: melepas 13 izin non-klinis (nama ditulis tetap) yang diberikan langsung kepada akun ber-role `admin` (`model_type` `App\Models\User`); idempoten, `forgetCachedPermissions`, `down()` kosong, tanpa audit. Izin klinis di luar 13 itu tidak disentuh.
- Relasi aditif lain: `User::assistantAssignments()` (HasMany `doctor_assistant_assignments.assistant_user_id`, MT-T10.4-03) dan `Doctor::activeBranches()` (`BelongsToMany` pasangan `doctor_branches.is_active = true`, MT-T10.4-03).

### 3.9 `activity_log_branches` [D-244 butir 5, MT-T10.4-04]

Penghubung catatan audit ↔ cabang untuk audit log Admin cabang. Baris hanya berisi id catatan dan id cabang — **bukan data medis**; `activity_log` sendiri juga bukan data medis (log `medical-*` tetap dikecualikan dari penghapusan retensi dan tidak pernah diberi cabang).

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `activity_log_id` | `foreignId` → `activity_log` | | `cascadeOnDelete` |
| `branch_id` | `foreignId` → `branches` | | `restrictOnDelete` |

- Unik `(activity_log_id, branch_id)`; indeks `(branch_id, activity_log_id)` (dipakai `EXISTS` pembacaan Admin); tanpa timestamps.
- **Retensi [D-220 (4)]:** `CleanAuditLogs` (query builder, tanpa event model) tidak diubah; baris penghubung ikut terhapus lewat **FK cascade** saat `activity_log` dihapus, tanpa baris yatim (dibuktikan test); log `medical-records`/`medical-files` tetap tidak pernah dihapus.
- **Diisi** satu titik oleh `App\Support\Audit\LogActivityWithBranches` (config `activitylog.actions.log_activity`) di transaksi penulis log, memakai `App\Actions\Audit\ResolveActivityBranchIds`; aturan penentu cabang dan jenis log yang diberi baris: `03` §2.2 (kontrak `admin/audit-log`).
- **Backfill satu kali** `2026_11_18_100100_backfill_activity_log_branches.php` memanggil `BackfillActivityLogBranches`: hanya catatan P7 yang cabangnya **pasti** (jenis A/B: properti, sesi, subject cabang), idempoten (`insertOrIgnore`, hanya catatan yang belum punya baris), `chunkById(500)`, tidak menghapus apa pun. Jenis C (cabang hanya dari kaitan terkini) dan D (tanpa cabang) serta `medical-*` tidak diberi baris sehingga tidak tampil bagi Admin.

### 3.10 `activity_log_practices` [D-250, MT-T11.8-01]

Pemetaan catatan audit ↔ praktik dokter untuk riwayat perubahan dokter dan asisten. Baris hanya berisi id catatan, id dokter, dan id cabang — **bukan data medis**.

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `activity_log_id` | `foreignId` → `activity_log` | | `cascadeOnDelete` |
| `doctor_id` | `foreignId` → `doctors` | | `restrictOnDelete` |
| `branch_id` | `foreignId` → `branches` | ✓ | `restrictOnDelete`; NULL = berlaku di semua cabang dokter (toleransi keterlambatan, P5) |

- Migration `2026_11_19_100000_create_activity_log_practices_table.php`. Unik `alp_log_doctor_branch_unique` `(activity_log_id, doctor_id, branch_id)`; indeks `alp_doctor_log_index` `(doctor_id, activity_log_id)` (dipakai `EXISTS` pembacaan dokter) dan `alp_doctor_branch_index` `(doctor_id, branch_id)`; tanpa timestamps. Nama indeks eksplisit karena nama bawaan melebihi batas 64 karakter MySQL.
- **Catatan UNIQUE + NULL:** MySQL memperlakukan NULL sebagai berbeda, jadi UNIQUE **tidak** mencegah duplikat saat `branch_id` NULL. Penulis menyisipkan satu kali per catatan (pasangan sudah unik dari resolver) dan backfill hanya memproses catatan yang **belum punya baris sama sekali** (`whereNotExists`), bukan `insertOrIgnore`.
- **Retensi [D-220 (4)]:** baris ikut terhapus lewat **FK cascade** saat `activity_log` dihapus; dokter dan cabang tidak pernah dihapus; log `medical-*` tetap tidak pernah dipangkas.
- **Diisi** satu titik oleh `LogActivityWithBranches::save()` (setelah baris cabang) memakai `App\Actions\Audit\ResolveActivityPracticePairs`; penyaring jenis di `App\Support\Audit\PracticeAuditScope`. Sumber pasangan per jenis log (aturan pertama yang menghasilkan menang): `schedules` — `properties.doctor_id` + `branch_id` (sesi tanpa properti → subject sesi); `appointments` — `appointment_session_id` (juga before/after) → sesi; `doctor-settings` — `properties.doctor_id` (bila tidak ada, subject Doctor), cabang NULL; `access` (daftar putih aksi: `update_doctor_branch_status`, `update_doctor_branches`, undangan dan penugasan asisten, delegasi edit) — `scope.doctor_id` + `scope.branch_id`, `update_doctor_branches` → dokter × cabang di before/after `branch_ids`; `medical-records` — subject Visit/MedicalRecord/MedicalChangeRequest → `visits.doctor_id` + `branch_id`, `view_cross_doctor_history` ditambah `doctor_ids`; `medical-files` — `properties.visit_id` → kunjungan. Jenis lain tidak diberi baris. Kontrak pembacaan: `03` §2.2 (`admin/audit-log`).
- **Backfill satu kali** `2026_11_19_100100_backfill_activity_log_practices.php` memanggil `BackfillActivityLogPractices`: semua jenis tabel di atas karena sumbernya tersimpan di catatan atau tidak berubah (properti, kunjungan, sesi); idempoten (`whereNotExists`), `chunkById(500)`, tidak menghapus apa pun.
- **Pemetaan `activity_log_branches` untuk reset/akun sementara milik pasien [D-251 butir 6, MT-T11.10-04]:** tanpa tabel atau migration baru; catatan BARU `issue_manual_password_reset`/`create_temporary_account` berobjek pasien murni diberi baris `activity_log_branches` untuk cabang **pelaku** (aturan di `03` §2.2); catatan lama tidak diisi ulang.

## 4. Tabel jadwal, pendaftaran, antrean

### 4.1 `practice_schedules` [PRD SCHED-03]

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `doctor_id` | `foreignId` → `doctors` | | | |
| `branch_id` | `foreignId` → `branches` | | | |
| `day_of_week` | `unsignedTinyInteger` | | | ISO-8601: 1 = Senin … 7 = Minggu (sama dengan `Carbon::dayOfWeekIso`) |
| `start_time` | `time` | | | Jam lokal cabang |
| `end_time` | `time` | | | > `start_time` |
| `session_duration_minutes` | `unsignedSmallInteger` | | | ≥ 1 [PRD SCHED-13] |
| `default_capacity` | `unsignedSmallInteger` | | | ≥ 1; nilai awal form = `system_settings.default_session_capacity` (5) |
| `is_active` | `boolean` | | `true` | Nonaktif = tidak menerbitkan sesi baru [PRD SCHED-11] |
| timestamps | | | | |

Index: `(doctor_id, branch_id, is_active)`.

### 4.2 `schedule_exceptions` [PRD SCHED-04, DL-12]

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `doctor_id` | `foreignId` → `doctors` | | |
| `branch_id` | `foreignId` → `branches` | | |
| `date` | `date` | | Tanggal lokal cabang |
| `reason` | `string(255)` | ✓ | Mis. "Cuti", "Libur nasional" |
| `created_by_user_id` | `foreignId` → `users` | | |
| timestamps | | | |

Unique: `(doctor_id, branch_id, date)`. Pengecualian **hanya memblokir** pembuatan sesi; kolom `kind` dari PRD tidak dibuat. Jadwal khusus = sesi manual [DL-12].

### 4.3 `appointment_sessions` [PRD SCHED-05..10]

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `doctor_id` | `foreignId` → `doctors` | | | |
| `branch_id` | `foreignId` → `branches` | | | |
| `practice_schedule_id` | `foreignId` → `practice_schedules` | ✓ | | `null` = sesi manual/jadwal khusus |
| `starts_at` | `dateTime` | | | UTC |
| `ends_at` | `dateTime` | | | UTC, > `starts_at` |
| `capacity` | `unsignedSmallInteger` | | | ≥ 1 |
| `state` | `string(20)` | | `open` | `SessionState` |
| `current_appointment_id` | `foreignId` → `appointments` | ✓ | | Sedang dilayani [DL-10]; FK ditambahkan di migration terpisah (§4.11) |
| `queue_version` | `unsignedInteger` | | `0` | Naik +1 setiap perubahan antrean/kuota sesi; dipakai klien polling untuk menolak respons basi [PRD §8.3, LIVE-05] |
| timestamps | | | | |

- Unique: `(doctor_id, starts_at)` — mencegah sesi ganda dokter pada jam sama & membuat generator idempoten.
- Index: `(branch_id, starts_at)`, `(doctor_id, branch_id, starts_at, state)` [PRD §9.3].
- Tabel `queue_service_states` dan kolom `lock_version` dari PRD tidak dibuat [DL-10, DL-07].

### 4.4 `appointments` [PRD §9.1, BOOK-*]

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `reference_number` | `string(20)` | | | `BK-YYYYMMDD-NNNN`; **unique** |
| `patient_id` | `foreignId` → `patients` | | | |
| `appointment_session_id` | `foreignId` → `appointment_sessions` | | | |
| `source` | `string(20)` | | | `AppointmentSource` |
| `status` | `string(30)` | | | `AppointmentStatus` |
| `created_by_user_id` | `foreignId` → `users` | | | Pemilik akun (online) atau petugas (offline) |
| `approved_by_user_id` | `foreignId` → `users` | ✓ | | Untuk offline = pembuatnya [PRD Q61] |
| `approved_at` | `dateTime` | ✓ | | Dipakai rumus terlambat [PRD §7.5] |
| `rejection_reason` | `string(255)` | ✓ | | |
| `queue_number` | `unsignedSmallInteger` | ✓ | | Terisi saat disetujui |
| `sort_order` | `unsignedSmallInteger` | ✓ | | Terisi saat disetujui (= `queue_number`), dapat diubah reorder |
| `checked_in_at` | `dateTime` | ✓ | | |
| `cancelled_at` | `dateTime` | ✓ | | |
| `cancelled_by_user_id` | `foreignId` → `users` | ✓ | | `null` + `cancelled_at` terisi = dibatalkan sistem |
| `cancellation_reason` | `string(255)` | ✓ | | Wajib bila override petugas [PRD BOOK-10] |
| `rescheduled_from_appointment_id` | `foreignId` → `appointments` | ✓ | | Booking lama saat reschedule |
| timestamps | | | | |

- Unique: `reference_number`; `(appointment_session_id, queue_number)` — MySQL mengizinkan banyak `NULL`, jadi aman untuk pendaftaran yang belum disetujui; menjadi pengaman DB untuk BOOK-05.
- Index: `(appointment_session_id, status)`, `(patient_id, status)`, `(appointment_session_id, sort_order)` [PRD §9.3].
- Kolom PRD `booked_by_user_id` digabung ke `created_by_user_id` (duplikat makna); `late_deadline_at` tidak disimpan, dihitung [DL-16].

### 4.5 `appointment_events` [PRD QUEUE-10, DL-09]

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `appointment_id` | `foreignId` → `appointments` | | |
| `event_type` | `string(30)` | | `AppointmentEventType` |
| `from_status` | `string(30)` | ✓ | |
| `to_status` | `string(30)` | ✓ | |
| `from_sort_order` | `unsignedSmallInteger` | ✓ | Untuk `reordered` |
| `to_sort_order` | `unsignedSmallInteger` | ✓ | |
| `actor_user_id` | `foreignId` → `users` | ✓ | `null` = sistem (scheduler) |
| `reason` | `string(255)` | ✓ | |
| `occurred_at` | `dateTime` | | |

Tanpa `timestamps()` (cukup `occurred_at`; baris tidak pernah di-update). Index: `appointment_id`, `occurred_at`. Tabel ini sumber laporan "pernah terlambat" dan audit antrean.

### 4.6 `number_sequences` [DL-15]

| Kolom | Tipe | Keterangan |
|---|---|---|
| `key` | `string(50)` **primary** | Mis. `medical_record:2026`, `appointment_reference:20261120` |
| `last_number` | `unsignedInteger` | |
| timestamps | | |

Satu Action `App\Actions\Numbering\ReserveNextNumber` mengambil kunci eksklusif melalui upsert MySQL di dalam transaksi pemanggil, membuat baris bernomor 1 bila belum ada atau menaikkan `last_number`, lalu membaca dan mengembalikan angka [D-57]. Dipakai untuk No. RM dan referensi pendaftaran (DRY). Menggantikan `medical_record_number_sequences` PRD.

### 4.7 `patients` [PRD §9.1, AUTH-16..19]

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `account_user_id` | `foreignId` → `users` | ✓ | `null` = pasien offline tanpa akun |
| `medical_record_number` | `string(20)` | | **unique**, tidak pernah berubah |
| `name` | `string(150)` | | Nama lengkap |
| `phone` | `string(20)` | ✓ | Kontak (ternormalisasi); wajib diisi petugas untuk pasien offline [PRD §5.2] |
| `relationship_to_account` | `string(20)` | ✓ | `FamilyRelationship`; `null` bila tanpa akun |
| `nik` | `char(16)` | ✓ | Opsional [PRD Q56] |
| `birth_date` | `date` | ✓ | |
| `gender` | `string(10)` | ✓ | `Gender` |
| `address` | `text` | ✓ | |
| `created_by_user_id` | `foreignId` → `users` | ✓ | `null` bila dibuat lewat registrasi mandiri |
| timestamps | | | |

Index: `account_user_id`, `phone`, `nik`, `name`. NIK **tidak** unique (data opsional, rawan salah ketik; deduplikasi lewat proses petugas [PRD AUTH-12]) [DL-41].

Saat pemilik akun mengubah nomor HP melalui pengaturan, `users.phone` dan `patients.phone` milik akun itu dengan `relationship_to_account = self` ikut diperbarui ke nomor baru ternormalisasi dalam satu transaksi bersama audit `auth`; anggota keluarga selain `self`, pasien akun lain, dan pasien offline tidak diubah [D-68, AUTH-14]. Kontrak endpoint di `03-system-design.md` §2.2.

### 4.8 Tabel klinis

#### 4.8.1 `visits` [PRD MED-01]

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `appointment_id` | `foreignId` → `appointments` | | **unique** — satu appointment maksimal satu kunjungan |
| `patient_id` | `foreignId` → `patients` | | Disalin dari appointment agar riwayat & pindah akun mudah |
| `doctor_id` | `foreignId` → `doctors` | | |
| `branch_id` | `foreignId` → `branches` | | |
| `started_at` | `dateTime` | | Saat status → `in_service` |
| `finished_at` | `dateTime` | ✓ | Saat status → `completed` |
| timestamps | | | |

Index: `(patient_id, started_at)`, `(doctor_id, started_at)`.

#### 4.8.2 `medical_records` [PRD MED-02, DL-13]

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `visit_id` | `foreignId` → `visits` | | | **unique** |
| `complaint` | `text` | ✓ | | Keluhan |
| `findings` | `text` | ✓ | | Hasil pemeriksaan |
| `diagnosis` | `text` | ✓ | | |
| `treatment` | `text` | ✓ | | Tindakan |
| `medication` | `text` | ✓ | | Obat/resep |
| `summary` | `text` | ✓ | | Ringkasan untuk pasien |
| `recommendation` | `text` | ✓ | | Rekomendasi perawatan |
| `internal_note` | `text` | ✓ | | **Tidak pernah** keluar ke pasien |
| `version` | `unsignedInteger` | | `1` | Naik +1 tiap perubahan; dasar deteksi konflik [PRD §7.4] |
| `updated_by_user_id` | `foreignId` → `users` | ✓ | | |
| timestamps | | | | |

Kolom PRD `follow_up_plan` dan `next_control_at` diganti: rekomendasi → `recommendation`, tanggal kontrol → tabel `follow_ups` (satu sumber) [DL-13]. Nilai lama/baru setiap perubahan dicatat di activitylog log name `medical-records` (akses audit dibatasi) [DL-24].

#### 4.8.3 `medical_record_visibilities` [PRD MED-08]

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `medical_record_id` | `foreignId` → `medical_records` | | |
| `field_key` | `string(30)` | | `MedicalRecordField` kecuali `internal_note` |
| `is_visible_to_patient` | `boolean` | | |
| `changed_by_user_id` | `foreignId` → `users` | | |
| timestamps | | | |

Unique: `(medical_record_id, field_key)`. **Tidak ada baris = pakai default** dari `MedicalRecordField::isVisibleToPatientByDefault()` [DL-26]. `internal_note` ditolak oleh validasi.

#### 4.8.4 `medical_edit_delegations` [PRD ACCESS-10]

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `doctor_id` | `foreignId` → `doctors` | | | |
| `assistant_user_id` | `foreignId` → `users` | | | |
| `branch_id` | `foreignId` → `branches` | | | |
| `allowed_fields` | `json` | | | Array nilai `MedicalRecordField` (boleh berisi `odontogram`, **tidak boleh** `internal_note` [D-36]). Boleh array kosong hanya bila `can_manage_visibility = true` (izin tampilan saja) [D-36] |
| `can_manage_visibility` | `boolean` | | `false` | Izin mengatur field yang terlihat pasien (semua field kecuali `internal_note`) untuk kunjungan dokter pemberi di cabang ini [D-25, PRD MED-08] |
| `valid_until` | `dateTime` | | | **Wajib** [D-38]; harus di masa depan saat delegasi dibuat; delegasi tidak berlaku setelah waktu ini (atau saat dicabut). Batas maksimal tidak ditentukan |
| `status` | `string(20)` | | `active` | `DelegationStatus` |
| `revoked_at` | `dateTime` | ✓ | | |
| timestamps | | | | |

Index: `(assistant_user_id, doctor_id, status)`.

Nama index: `medical_edit_delegations_assistant_doctor_status_index` (nama bawaan Laravel melebihi batas identifier MySQL 64 karakter; disetujui orchestrator MT-T2.1-02).

[D-86] Pencabutan assignment mencabut semua delegasi berstatus Active pada scope dokter–asisten–cabang yang sama (termasuk yang kedaluwarsa), mengisi `revoked_at` sama dengan assignment tanpa mengubah allowed_fields, can_manage_visibility, valid_until atau riwayat. Delegasi yang sudah Revoked dan scope lain tidak diubah; tiap perubahan mendapat audit access atomik bersama assignment. Dokumen sebelumnya tidak menyebut efek cascade ini; dasar keputusan orchestrator adalah PRD ACCESS-06. Schema/cast tidak berubah.

#### 4.8.4a `medical_edit_delegation_requests` [D-32, DL-54]

Permintaan delegasi dari asisten ke dokter. Pola sama dengan `medical_change_requests` (§4.8.5).

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `doctor_id` | `foreignId` → `doctors` | | | Dokter yang diminta (harus punya assignment aktif dengan asisten) |
| `assistant_user_id` | `foreignId` → `users` | | | Asisten pengaju |
| `branch_id` | `foreignId` → `branches` | | | Cabang assignment aktif tersebut |
| `requested_fields` | `json` | | | Array nilai `MedicalRecordField` (boleh berisi `odontogram`, tidak boleh `internal_note`). Boleh array kosong hanya bila `can_manage_visibility = true` — permintaan izin tampilan dari tab Visibilitas [D-36] |
| `requested_valid_until` | `dateTime` | | | **Wajib** [D-38], di masa depan; disalin ke `valid_until` delegasi bila disetujui (persetujuan ditolak bila waktunya sudah lewat) |
| `can_manage_visibility` | `boolean` | | `false` | Disalin ke delegasi bila disetujui [D-25] |
| `reason` | `text` | | | Wajib |
| `status` | `string(20)` | | `pending` | `DelegationRequestStatus` |
| `reviewed_by_user_id` | `foreignId` → `users` | ✓ | | |
| `review_note` | `text` | ✓ | | Catatan dokter saat menolak |
| `reviewed_at` | `dateTime` | ✓ | | |
| `medical_edit_delegation_id` | `foreignId` → `medical_edit_delegations` | ✓ | | Delegasi yang terbentuk saat disetujui |
| timestamps | | | | |

Index: `(doctor_id, status)`, `(assistant_user_id, status)`. Disetujui = dokter menerima isi **apa adanya** (tidak mengubah field/waktu/centang).

Nama eksplisit pendek [D-172]: `medical_delegation_requests_doctor_status_index`, `medical_delegation_requests_assistant_status_index`; FK `medical_edit_delegation_id` memakai `medical_delegation_requests_delegation_foreign`. Menghindari batas identifier MySQL 64 karakter; kolom, null/default, non-unique dan restrict delete tetap sesuai tabel ini. Migration diverifikasi hanya melalui `php artisan test`; **tanpa perintah DB manual** pada MT-T6.3a-01.

#### 4.8.5 `medical_change_requests` [PRD MED-04/05, §7.4]

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `medical_record_id` | `foreignId` → `medical_records` | | | |
| `requested_by_user_id` | `foreignId` → `users` | | | |
| `reviewed_by_user_id` | `foreignId` → `users` | ✓ | | |
| `base_version` | `unsignedInteger` | | | `medical_records.version` saat diajukan |
| `before_values` | `json` | | | Hanya field yang diubah |
| `proposed_values` | `json` | | | Key = `MedicalRecordField`; **boleh `internal_note`** per keputusan user D-175 (usulan asisten baru berlaku setelah approval dokter; bukan delegasi D-36); key `odontogram` berisi daftar entri LENGKAP pengganti `[{tooth_number, surface, tooth_condition_id, note}]` dalam urutan kanonik (gigi naik, `surface` null dulu lalu urutan enum); `before_values.odontogram` = snapshot entri kunjungan saat diajukan dan dasar deteksi konflik odontogram [D-178] |
| `reason` | `text` | | | Wajib |
| `status` | `string(20)` | | `pending` | `ChangeRequestStatus` |
| `review_note` | `text` | ✓ | | |
| `reviewed_at` | `dateTime` | ✓ | | |
| timestamps | | | | |

Index: `(medical_record_id, status)`.

#### 4.8.6 `tooth_conditions` [PRD ODONTO-02]

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `code` | `string(40)` | | | **unique**, stabil (lihat glossary §6.2); kondisi baru dibuat otomatis dari label oleh server, tidak pernah diubah [D-215] |
| `label` | `string(100)` | | | Unik tanpa membedakan huruf besar/kecil (validasi aplikasi, bukan indeks DB) [D-215] |
| `symbol` | `string(10)` | ✓ | | Belum ditetapkan klinik; kolom tetap 10, tetapi validasi aplikasi maks **4** karakter agar muat di tombol gigi odontogram [D-220 (6), D-227] |
| `color` | `string(20)` | ✓ | | Belum ditetapkan klinik; format **hanya `#RRGGBB`**, disimpan huruf besar [D-215] |
| `sort_order` | `unsignedSmallInteger` | | `0` | |
| `is_active` | `boolean` | | `true` | |
| timestamps | | | | |

#### 4.8.7 `odontogram_entries` [PRD ODONTO-03..05]

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `visit_id` | `foreignId` → `visits` | | |
| `patient_id` | `foreignId` → `patients` | | Disalin dari visit untuk query "kondisi terakhir" |
| `tooth_number` | `unsignedTinyInteger` | | FDI valid (`FdiTooth::isValid`) |
| `surface` | `string(20)` | ✓ | `ToothSurface` **atau** `AdditionalToothSurface` (lima permukaan tambahan, glossary §6.1a), keduanya lewat cast `App\Casts\ToothSurfaceCast`; `null` = seluruh gigi. Tipe SQL tidak berubah [D-253] |
| `tooth_condition_id` | `foreignId` → `tooth_conditions` | | |
| `note` | `string(255)` | ✓ | |
| `recorded_by_user_id` | `foreignId` → `users` | | |
| `superseded_at` | `dateTime` | ✓ | `null` = entri aktif; terisi = entri sudah diganti penyimpanan berikutnya pada waktu itu (UTC), dipertahankan sebagai riwayat, tidak dihapus [D-179]. Tanpa kolom pelaku: aktor penggantian ada di activitylog `save_odontogram` |
| timestamps | | | |

Index: `(patient_id, tooth_number)` [PRD §9.3], `visit_id`, `(visit_id, superseded_at)` [D-179] (baca entri aktif satu kunjungan dan penandaan penggantian). Kolom `version` PRD tidak dibuat: penyimpanan odontogram satu kunjungan bersifat *replace set* dan perubahan dicatat activitylog [DL-24].

**Kondisi terakhir pasien** [PRD ODONTO-04]: untuk tiap pasangan `(tooth_number, surface)`, ambil entri dari kunjungan dengan `visits.started_at` terbaru yang memiliki entri untuk pasangan tersebut.

Pelaksanaan [D-178]: untuk kunjungan V, hanya kunjungan pasien yang sama dengan `doctor_id` dan `branch_id` sama dengan V dan `started_at` lebih awal dari V (V sendiri tidak ikut); `started_at` sama → `visits.id` terbesar. Perluasan lintas dokter/cabang menunggu MT-T6.9-01 (log ACCESS-12). Tidak ada unique `(visit_id, tooth_number, surface)` di tabel; keunikan pasangan per kunjungan dijaga validasi simpan. Simpan = dalam satu transaksi, tandai semua entri **aktif** kunjungan itu `superseded_at = now()` lalu insert seluruh set baru (`superseded_at` null); **tidak ada penghapusan baris** (§1 butir 7; koreksi D-179 atas D-178), riwayat utuh di tabel dan jejak lama/baru di activitylog `save_odontogram`. Semua pembaca isi odontogram (entri kunjungan, "kondisi terakhir", snapshot dan konflik change request, audit `old`) hanya memakai entri aktif (scope `OdontogramEntry::active()`, relasi `Visit::odontogramEntries()` hanya memuat yang aktif); kondisi terakhir menyaring entri aktif **sebelum** `ROW_NUMBER`. Tidak ada relasi/halaman pembaca riwayat sampai ada kebutuhan.

Permukaan `AdditionalToothSurface` untuk gigi depan (`class_four_mesial`, `class_four_distal`) ditolak 422 pada gigi belakang (`AdditionalToothSurface::appliesTo`, `FdiTooth::isAnterior`; pesan `lang/id/medical-records.php` `odontogram_surface_not_applicable`); `root`, `cervical_buccal`, `cervical_lingual` berlaku untuk semua gigi. Aturan ini berlaku pada simpan odontogram dan pengajuan perubahan odontogram (`App\Support\OdontogramEntries`).

#### 4.8.7a `periodontal_measurements` [D-253]

Ukuran periodontal per **situs probing** (enam per gigi) per kunjungan. Dibuat oleh migrasi `2026_11_20_100000_create_periodontal_measurements_table.php`.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `visit_id` | `foreignId` → `visits` | | | `restrictOnDelete` |
| `patient_id` | `foreignId` → `patients` | | | Disalin dari visit; `restrictOnDelete` |
| `tooth_number` | `unsignedTinyInteger` | | | FDI valid; route hanya menerima `FdiTooth::numbers()` |
| `site` | `string(20)` | | | `PeriodontalSite` (enam nilai, glossary §6.4) |
| `probing_depth_mm` | `unsignedTinyInteger` | ✓ | | 0–12; **13** = pilihan ">12 mm" (`PeriodontalMeasurements::PROBING_DEPTH_OVER`); `null` = belum diukur |
| `recession_mm` | `tinyInteger` (bertanda) | ✓ | | −5..12 (`PeriodontalMeasurements::RECESSION_MIN/MAX`); `null` = belum diukur |
| `bleeding` | `boolean` | | `false` | Perdarahan |
| `plaque` | `boolean` | | `false` | Plak |
| `pus` | `boolean` | | `false` | Pus |
| `tartar` | `boolean` | | `false` | Karang gigi |
| `recorded_by_user_id` | `foreignId` → `users` | | | Pencatat set yang aktif; `restrictOnDelete` |
| `superseded_at` | `dateTime` | ✓ | | `null` = baris aktif; terisi = diganti penyimpanan berikutnya pada waktu itu (UTC), dipertahankan sebagai riwayat, tidak dihapus [D-253, pola D-179] |
| timestamps | | | | |

Index: `(visit_id, superseded_at)` (baca baris aktif satu kunjungan dan penandaan penggantian), `(patient_id, tooth_number)`. Tidak ada unique `(visit_id, tooth_number, site)` di tabel: keunikan situs dalam satu kiriman dijaga validasi (`distinct`, maksimum enam situs per gigi), dan baris aktif per gigi dijaga Action.

Simpan per gigi (`App\Actions\Periodontal\SavePeriodontalTooth`): dalam satu transaksi, kunci `visits` lebih dulu, otorisasi ulang `updateOdontogram`, bandingkan set situs aktif gigi itu (urutan kanonik `PeriodontalSite`) dengan set kiriman; sama = tidak ada tulis dan tidak ada audit; berbeda = tandai baris aktif gigi itu `superseded_at = now()` lalu `insert()` set baru (`superseded_at` null) satu kali. Set kosong menandai baris aktif sebagai riwayat tanpa menulis baris baru. **Tidak ada penghapusan baris** (§1 butir 7). Pembaca hanya memakai baris aktif (scope `PeriodontalMeasurement::active()`, relasi `Visit::periodontalMeasurements()` memuat yang aktif, urut `tooth_number` lalu `id`). Jejak lama/baru ada di activitylog `medical-records`/`save_periodontal`.

#### 4.8.7b `patient_dentition_preferences` [D-253, D-258]

Jenis gigi pasien (Permanen/Susu/Campuran) yang dipilih manual oleh dokter; bagian rekam medis (D-258). Dibuat oleh migrasi `2026_11_20_120000_create_patient_dentition_preferences_table.php`.

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `patient_id` | `foreignId` → `patients` | | **unique** (satu baris per pasien); `restrictOnDelete` |
| `dentition` | `string(10)` | ✓ | `Dentition`; `null` = kembali ke saran otomatis |
| `set_by_user_id` | `foreignId` → `users` | | Penyimpan terakhir; `restrictOnDelete` |
| timestamps | | | |

Tanpa indeks tambahan selain unique `patient_id` dan indeks FK. Baris dibuat pada penyimpanan pertama dan seterusnya diubah (tanpa hapus); mengembalikan ke otomatis menyimpan `dentition = null` pada baris yang sama.

**Saran jenis gigi dari umur** (`App\Support\DentitionSuggestion::forVisit`, satu sumber aturan; tidak disimpan di kolom): umur dihitung dalam tahun kalender penuh antara tanggal lahir dan tanggal kunjungan di zona cabang kunjungan; **di bawah 6 = Susu, 6–12 = Campuran, 13 ke atas = Permanen** (konstanta bernama `MIXED_FROM_AGE` 6 dan `PERMANENT_FROM_AGE` 13). Tanggal lahir kosong = tidak ada saran (`null`). Nilai manual di baris ini mengalahkan saran.

**Kunci simpan** (`App\Actions\Periodontal\SetPatientDentition`): kunci `visits`, otorisasi `updateOdontogram`, lalu kunci **baris `patients`** pasien itu (bukan hanya baris preferensi, sehingga dua kunjungan berbeda milik pasien yang sama saling berurutan walau preferensi belum ada), membaca preferensi terkunci, menyimpan, dan menulis audit `patients`/`update_patient_dentition` `{old, new, visit_id}` dalam transaksi yang sama.

#### 4.8.8 `follow_ups` [PRD MED-07, DL-13]

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `patient_id` | `foreignId` → `patients` | | | |
| `visit_id` | `foreignId` → `visits` | | | |
| `doctor_id` | `foreignId` → `doctors` | | | |
| `due_on` | `date` | ✓ | | Tanggal kontrol (lokal cabang) |
| `note` | `text` | ✓ | | Saran kontrol |
| `status` | `string(20)` | | `scheduled` | `FollowUpStatus` |
| `created_by_user_id` | `foreignId` → `users` | | | |
| timestamps | | | | |

Index: `(patient_id, status, due_on)`.

Riwayat versi tindak lanjut (siapa, kapan, nilai lama/baru) [PRD MED-10] dicatat di activitylog log name `medical-records`, seperti catatan medis [D-28, DL-24]; tidak ada tabel revisi.

#### 4.8.9 Lampiran medis (Spatie `media`) [PRD FILE-*, DL-18]

- Model pemilik: `Visit`, collection `medical_files`, disk `medical` (private, root `storage/app/private/medical`).
- Visibilitas pasien disimpan di `custom_properties.visible_to_patient` (boolean, default `false`) — tabel `media_visibility` PRD tidak dibuat [DL-18].
- Uploader disimpan di `custom_properties.uploaded_by_user_id`.

### 4.9 Persetujuan data [PRD Q58, Q64]

#### `consent_texts`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `consent_type` | `string(30)` | | | `ConsentType` |
| `version` | `unsignedInteger` | | | |
| `title` | `string(200)` | | | |
| `body` | `longText` | | | Markdown sederhana |
| `is_active` | `boolean` | | `false` | Hanya satu aktif per `consent_type` (dijaga Action dalam transaksi) |
| `published_by_user_id` | `foreignId` → `users` | ✓ | | `null` untuk seed draf |
| `published_at` | `dateTime` | ✓ | | |
| timestamps | | | | |

Unique: `(consent_type, version)`. Seed versi 1 = draf PRD §12.7.

**Hasil MT-T8.3-03 bagian A [D-216] (14 Nov 2026):** tanpa perubahan schema/migration. Versi baru = `max(version)+1` per `consent_type` (`CreateConsentTextVersion`, dalam transaksi + `lockForUpdate`), `is_active=false`, `published_by_user_id/published_at` `null` sampai diaktifkan; baris versi tidak pernah diubah isinya atau dihapus (tidak ada route ubah/hapus; FK `consents.consent_text_id` `restrictOnDelete`). `PublishConsentText` menjaga "satu aktif per jenis" (kunci semua versi jenis itu urut id, nonaktifkan yang lain, aktifkan target, isi `published_by_user_id`/`published_at` = aktor/waktu aktivasi terakhir termasuk rollback ke versi lama). Batas `body` 20000 karakter ditegakkan di FormRequest (kolom `longText`).

#### `consents`

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `user_id` | `foreignId` → `users` | | |
| `consent_text_id` | `foreignId` → `consent_texts` | | Mengikat versi yang disetujui |
| `accepted_at` | `dateTime` | | |
| `ip_address` | `string(45)` | ✓ | IPv4/IPv6 |

Tanpa `timestamps()`. Unique: `(user_id, consent_text_id)`. Kolom PRD `consent_type` + `consent_text_version` diganti FK `consent_text_id` (lebih normal, tidak bisa tidak sinkron).

### 4.10 OTP & WhatsApp [PRD §5.7, §8.4]

#### `otp_challenges`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `user_id` | `foreignId` → `users` | | | Challenge hanya dibuat untuk nomor terdaftar; respons ke klien tetap netral |
| `phone` | `string(20)` | | | Tujuan kirim (ternormalisasi) |
| `otp_hash` | `string(255)` | | | `Hash::make(otp)`; OTP asli tidak disimpan |
| `expires_at` | `dateTime` | | | +5 menit |
| `attempt_count` | `unsignedTinyInteger` | | `0` | Maks 5 |
| `status` | `string(20)` | | `pending` | `OtpStatus` |
| `verified_at` | `dateTime` | ✓ | | |
| `reset_token_hash` | `char(64)` | ✓ | | SHA-256 token reset sekali pakai |
| `reset_token_expires_at` | `dateTime` | ✓ | | |
| `used_at` | `dateTime` | ✓ | | |
| timestamps | | | | |

Index: `(phone, created_at)`, `reset_token_hash`. Kolom PRD `request_count` diganti Laravel `RateLimiter` (cache) [DL-28]. FK `user_id` = `restrictOnDelete` dan model menyembunyikan `otp_hash` serta `reset_token_hash` dari serialisasi [D-197].

#### `whatsapp_delivery_attempts`

| Kolom | Tipe | Null | Keterangan |
|---|---|:-:|---|
| `id` | `id()` | | |
| `otp_challenge_id` | `foreignId` → `otp_challenges` | | |
| `request_id` | `uuid` | | Idempotency key; sama untuk semua percobaan satu challenge |
| `attempt_number` | `unsignedTinyInteger` | | 1 = kirim pertama, maks 3 (1 + 2 retry) |
| `delivery_state` | `string(30)` | | `WhatsappDeliveryState` |
| `error_code` | `string(50)` | ✓ | Tanpa isi OTP |
| timestamps | | | |

Unique: `(request_id, attempt_number)`. FK `otp_challenge_id` = `restrictOnDelete` [D-197].

### 4.10a Reset password manual [D-24, D-36]

#### `manual_password_resets`

Satu baris = satu kode reset yang dibuat petugas/Superadmin untuk satu akun. Isian "cara verifikasi" + "alasan" disimpan di activitylog `auth` [D-24], tidak di tabel ini.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|:-:|---|---|
| `id` | `id()` | | | |
| `user_id` | `foreignId` → `users` | | | Akun yang direset |
| `issued_by_user_id` | `foreignId` → `users` | | | Dokter/asisten/Superadmin yang mereset |
| `code_hash` | `char(64)` | | | SHA-256 kode reset 8 karakter; kode asli tidak disimpan |
| `expires_at` | `dateTime` | | | Dibuat + `config('clinic.manual_reset_valid_minutes')` (15) |
| `attempt_count` | `unsignedTinyInteger` | | `0` | Maks `config('clinic.manual_reset_max_attempts')` (5), lalu kode tidak berlaku |
| `used_at` | `dateTime` | ✓ | | Diisi saat password baru disimpan |
| `revoked_at` | `dateTime` | ✓ | | Diisi saat kode baru dibuat untuk akun yang sama sebelum kode ini dipakai |
| timestamps | | | | |

**Catatan keputusan [D-204, MT-T7.5-01]:** migration `2026_11_13_100000_create_manual_password_resets_table.php`; kedua FK ke `users` = `restrictOnDelete` (§1 butir 8); model `ManualPasswordReset` (`#[Hidden(['code_hash'])]`, cast `datetime` untuk `expires_at`/`used_at`/`revoked_at`, relasi `user()` dan `issuer()`), factory default = kode aktif 15 menit. Kode lama dibatalkan dengan UPDATE `revoked_at` (tanpa hapus baris). Pencarian saat verifikasi: user (nomor, `Active`) → kode aktif terbaru, lalu `hash_equals` terhadap `code_hash` (indeks `code_hash` tetap sesuai schema).

Index: `(user_id, used_at)`, `code_hash`. Kode berlaku bila `used_at` dan `revoked_at` kosong, `expires_at` belum lewat, dan `attempt_count` < batas. Alfabet kode: huruf besar + angka tanpa karakter mirip (`0/O`, `1/I/L`), dibangkitkan `random_int`.

### 4.11 FK sirkular

`appointment_sessions.current_appointment_id` → `appointments.id` dan `appointments.appointment_session_id` → `appointment_sessions.id` saling merujuk. Urutan migration:
1. `create_appointment_sessions_table` (kolom `current_appointment_id` dibuat sebagai `unsignedBigInteger` nullable **tanpa** FK),
2. `create_appointments_table`,
3. `add_current_appointment_foreign_key_to_appointment_sessions_table` (`->foreign('current_appointment_id')->references('id')->on('appointments')->nullOnDelete()`).

### 4.12 `system_settings` [PRD OPS-07]

| Kolom | Tipe | Keterangan |
|---|---|---|
| `key` | `string(100)` **primary** | Model memakai key string non-incrementing tanpa cast enum karena Laravel melarang cast primary key; validasi lewat `SystemSettingKey` dilakukan di fitur pengaturan [D-52] |
| `value` | `json` | |
| `updated_by_user_id` | `foreignId` → `users`, nullable | |
| timestamps | | |

Key yang diizinkan (divalidasi lewat enum `SystemSettingKey`):

| Key | Seed | Validasi |
|---|---|---|
| `default_session_capacity` | `5` | integer ≥ 1 [PRD SCHED-07] |

Aturan bisnis yang **tetap** (bukan setting UI) ada di `config/clinic.php` [D-36 butir 6g]. Daftar lengkap:

| Key `config('clinic.…')` | Nilai | Sumber |
|---|---|---|
| `pilot_branch_name` | env `CLINIC_PILOT_BRANCH_NAME`, default `Cabang Utama` | TRD §5, D-53; nama cabang pilot untuk seeder |
| `timezone` | `Asia/Jakarta` (tetap, tanpa env) | D-56; zona waktu klinik untuk tahun No. RM |
| `booking_horizon_months` | 12 | PRD Q46 |
| `self_cancellation_cutoff_minutes` | 60 | PRD BR-04 |
| `temporary_password_changes_per_minute` | 5 (POST ganti password sementara, per user) | D-62; security §2.1 |
| `settings_password_changes_per_minute` | 6 (PUT ganti password pengaturan, per user) | D-73; security §2 |
| `otp_valid_minutes` | 5 | PRD AUTH-11, security §3 |
| `otp_max_attempts` | 5 | security §3 |
| `otp_resend_seconds` | 60 | security §3 |
| `otp_requests_per_hour` | 5 (per nomor dan per IP) | security §3, DL-28 |
| `otp_reset_token_valid_minutes` | 15 | security §3 |
| `manual_reset_valid_minutes` | 15 | D-24, D-36 |
| `manual_reset_max_attempts` | 5 | D-36 |
| `manual_reset_code_requests_per_minute` | 5 (per IP + nomor, halaman `auth/reset-code`) | D-37 |
| `medical_file_max_kilobytes` | 10240 | PRD FILE-01 |
| `invite_valid_days_default` / `invite_valid_days_min` / `invite_valid_days_max` | 7 / 1 / 30 | D-23, D-35 |
| `invite_max_uses` | 1 | D-23, D-33 |
| `alternative_sessions_max` | 5 | system design §5 (DL-42) |
| `notification_panel_limit` | 20 | system design §9, D-19 |
| `polling_requests_per_minute` | 120 | system design §7 |
| `assistant_invite_accepts_per_minute` | 5 (per akun, `POST staff/assistant-invites/accept`) | D-238 butir 1, D-249 |
| `login_attempts_per_minute` | 5 (per nomor ternormalisasi + IP, limiter `login`, `POST login`; `FortifyServiceProvider`) | AUTH-13, D-60, D-278 butir 5c |

Password sementara `12345678` **bukan** key config: nilainya hanya di konstanta `App\Support\TemporaryPassword::VALUE` [D-36, security §2.1]. Reset manual tidak punya config pengunci (on/off) [D-24]. Menambah key baru wajib update tabel ini.

## 5. Aturan konsistensi transaksional

### 5.1 Kuota & pendaftaran ganda [PRD BOOK-03/04, BR-01/03, DL-07]

Semua perubahan yang memengaruhi kuota atau antrean satu sesi (buat, setujui, tolak, batal, reschedule, check-in, reorder, ubah kapasitas) **wajib**:

```php
DB::transaction(function () use ($sessionId) {
    $session = AppointmentSession::query()->lockForUpdate()->findOrFail($sessionId);
    // 1. validasi state & waktu sesi
    // 2. hitung appointment yang memakai kuota (AppointmentStatus::capacityConsumingValues())
    // 3. cek pasien belum punya appointment aktif di sesi ini
    // 4. tulis perubahan + appointment_events
    // 5. $session->increment('queue_version')
});
```

Karena baris sesi dikunci, semua penulis pada sesi yang sama berjalan berurutan → tidak ada overbooking/duplikat. **Reschedule** mengunci **dua** sesi; kunci selalu dalam urutan `id` menaik untuk mencegah deadlock.

### 5.2 Penomoran

No. RM, referensi pendaftaran: `ReserveNextNumber` dalam transaksi yang sama dengan insert. Nomor antrean: `max(queue_number) + 1` pada sesi yang sudah dikunci (§5.1).

Kontrak `ReserveNextNumber::handle(string $key): int` [D-55, diubah D-57]: wajib dipanggil dalam transaksi pemanggil (tanpa transaksi baru di Action), menolak pemanggilan di luar transaksi dengan `LogicException('ReserveNextNumber must be called within a transaction.')` sebelum query/tulisan. Satu upsert MySQL membuat baris awal `last_number = 1` beserta timestamps atau menjalankan `last_number = last_number + 1` dan memperbarui `updated_at`, lalu membaca dan mengembalikan angka pada baris itu dalam transaksi yang sama. `INSERT ... ON DUPLICATE KEY UPDATE` mengambil kunci eksklusif pada duplikat, menghindari deadlock peningkatan shared lock dari algoritme `insertOrIgnore` + `lockForUpdate` sebelumnya; `CreatePatient` tidak memakai retry [D-57].

`App\Actions\Patients\CreatePatient::handle(array $attributes, ?User $actor = null, ?AppointmentSession $session = null): Patient` (dua argumen terakhir opsional untuk jalur petugas) menerima atribut pasien tervalidasi dan menjalankan reservasi serta insert pasien dalam satu `DB::transaction` [D-56]. Tahun dihitung dari jam klinik WIB melalui `ClinicClock::toBranchTimezone(now(), config('clinic.timezone'))->year`, key urutan `medical_record:YYYY`, dan No. RM `RM-YYYY-NNNNN` (minimal lima digit urut, bertambah bila terlampaui). No. RM masukan selalu diganti hasil generator; kegagalan insert membatalkan reservasi nomor.

### 5.3 Perubahan kapasitas [PRD SCHED-09, OQ-06]

Kapasitas baru < jumlah appointment yang memakai kuota → **ditolak** (HTTP 422) dengan pesan jumlah pendaftar saat ini. Tidak ada penghapusan otomatis.

## 6. Seeder

| Seeder | Isi |
|---|---|
| `RoleAndPermissionSeeder` | Role & permission persis seperti `11-glossary.md` §3–4. **[diubah D-242 butir 2, D-244 butir 2]:** role `admin` mendapat **paket 10 izin** — 7 operasional (`appointments.manage`, `patients.manage`, `patients.move-account`, `schedules.manage`, `queue.manage`, `reports.view`, `reports.export`) + `branches.manage` (MT-T10.4-01) + `audit-log.view` (MT-T10.4-04) + `users.manage` (MT-T10.4-03), dipasang bertahap bersama lingkupnya; total izin tetap 19, `role_has_permissions` 35 → 42 (T10.1-02) → 43 → 44 → 45 → **47** [D-250, MT-T11.8-01: `audit-log.view` kini juga di role `doctor` dan `assistant` (lingkup praktik, ditentukan role); jumlah izin tetap 19]; idempoten dan mempertahankan izin manual di luar paket pada role |
| `ClinicSeeder` | 1 klinik + 1 cabang pilot (nama cabang dari `.env` `CLINIC_PILOT_BRANCH_NAME`, default "Cabang Utama") |
| `ToothConditionSeeder` | 15 kondisi glossary §6.2 |
| `ConsentTextSeeder` | Versi 1 draf PRD §12.7, `is_active = true` |
| `SystemSettingSeeder` | `default_session_capacity = 5` |
| `DemoDataSeeder` (local/testing saja **[diperluas D-394: local/testing/staging]**) | Dokter, asisten, pasien **fiktif** [PRD §15.3] — tidak pernah dijalankan di produksi; dibuat di tiket T2.8 [D-28, D-88]. **[diubah D-393]:** nama tanpa awalan `Demo Fiktif ` (penanda = nomor HP D-88), pasien demo berisi NIK fiktif, tanggal lahir, jenis kelamin, dan alamat. **[ditambah D-244, MT-T10.1-02]:** satu **Admin demo** `6280000000401` terhubung ke cabang pilot (memanggil `ClinicSeeder`, sehingga `clinics`/`branches` 1 baris dan `admin_branches` 1 baris) |
| `NearNowScheduleSeeder` (local/testing saja **[diperluas D-394: local/testing/staging]**) | Alat uji visual, bukan fitur aplikasi, dijalankan manual dan **tidak** dipanggil `DatabaseSeeder` [D-233, D-235, D-274]: jadwal dan sesi dengan jam dekat jam sekarang untuk setiap dokter aktif, ~~jadwal penuh 08:00–16:00 untuk 6 hari berikutnya~~ **[diganti D-393: pola mingguan per dokter (pagi/sore/keduanya, hari libur) untuk 6 hari berikutnya; sesi 60 menit kapasitas 1, maksimal 5 sesi per dokter per hari termasuk hari ini; pasien uji bernama seperti asli dengan identitas lengkap; kunjungan Selesai dengan rekam medis lengkap dan odontogram; rincian `08-testing.md` §2.3a]**, dan — bila ada akun pasien aktif — pendaftaran hari ini serta kunjungan riwayat uji per dokter; di luar local/testing tidak mengubah apa pun |

**Kontrak/rencana T2.8 [D-88]:** `DemoDataSeeder::run()` membuat 2 dokter, 2 asisten, 5 pasien fiktif dengan 11 akun aktif (termasuk 1 Superadmin demo, D-206, dan 1 Admin demo, D-244) berpassword sementara dari `TemporaryPassword::VALUE`, wajib ganti saat login pertama, tanpa bukti consent otomatis. ~~Nama akun/pasien diawali `Demo Fiktif ` dan nama Faker `id_ID`~~ **[diganti D-393: nama Faker `id_ID` tanpa awalan, nama pasien sesuai jenis kelaminnya; 11 nama ditarik lebih dulu sesuai urutan nomor]**; dokter memiliki `display_name = drg. ` + nama akun, aktif, speciality/toleransi null. Setiap pasien memiliki akun role patient dan satu profil self melalui `CreatePatient`, HP sama dengan akun; ~~NIK/tanggal lahir/gender/alamat/pembuat null~~ **[diganti D-393: NIK fiktif 16 digit berformat benar, tanggal lahir umur 25–60, jenis kelamin bergantian perempuan/laki-laki menurut urutan nomor, alamat Faker `id_ID`; pembuat tetap null]**. Nomor dummy tetap: dokter `6280000000101`–`6280000000102`, asisten `6280000000201`–`6280000000202`, pasien `6280000000301`–`6280000000305`, Superadmin demo `6280000000001` (nama ~~diawali `Demo Fiktif `~~ seperti asli [D-393], role superadmin, tanpa profil dokter/pasien, ditandai Superadmin utama; D-206, D-220), Admin demo `6280000000401` (nama ~~diawali `Demo Fiktif `~~ seperti asli [D-393], role admin, terhubung ke cabang pilot lewat `admin_branches`, tanpa profil dokter/pasien; D-244); semuanya harus lolos normalisasi/form login dan tidak boleh dikirimi WhatsApp (catatan M7). Nomor fixture bukan klaim rentang telekomunikasi resmi. Nomor sudah ada → akun beserta profil/role/consent/password dilewati tanpa perubahan (kecuali Superadmin demo yang sudah ada tetapi belum bertanda Superadmin utama: penandanya diisi, D-220 butir 1 dan D-221 b); output hanya jumlah dibuat/dilewati. Role doctor/assistant/patient/superadmin/admin guard web menjadi prasyarat; galat jelas bila belum tersedia, tanpa memanggil seeder role. Di luar local/testing langsung kembali tanpa query/perubahan/output; `DatabaseSeeder` memanggil demo setelah lima seeder dasar hanya local/testing. Tidak membuat doctor_branches/jadwal/assignment/pendaftaran/medis/delegasi; klinik dan cabang pilot hanya lewat `ClinicSeeder` untuk Admin demo. Rencana verifikasi: Feature test merah dulu (isi, lokal/testing, production/environment lain, Faker, login, idempotensi/bentrok, prasyarat role) → implementasi → test hijau/F2 → satu kali perintah bukti `php artisan db:seed --class=DemoDataSeeder` ke dev setelah persetujuan manual.

**Hasil VERIFIKASI MT-T2.8-01 (8–9 Nov 2026):** Feature terarah 16/16 (383 assertion) dan F2 lulus (Pest 1.448/1.448, 7.582 assertion; Vitest 95/95); guard di production/staging/preview tidak menjalankan query, dan akun demo dapat login menuju gerbang password sementara. Percobaan demo pertama ke dev menemukan role belum tersedia dan berhenti sebelum membuat akun. Atas izin user 9 Nov, `RoleAndPermissionSeeder` lalu `DemoDataSeeder` dijalankan masing-masing satu kali ke dev; keduanya exit 0, demo membuat 9 dan melewati 0. Keluaran lengkap tercatat di testing §4. (hasil saat itu, sebelum D-206; sejak D-206 demo membuat 10 akun; sejak Admin demo D-244 membuat 11 akun)

Superadmin awal di luar local/testing tidak dibuat oleh seeder **[diperluas D-394: staging memakai aturan yang sama dengan local/testing; production tetap tidak]**; dibuat lewat perintah `php artisan app:create-superadmin` yang meminta nomor HP dan password secara interaktif [PRD §4.1, ACCESS-02]. Di local/testing `DemoDataSeeder` juga membuat satu Superadmin demo `6280000000001` (D-206), ditandai Superadmin utama (D-220 butir 1).

Command meminta `Nama lengkap`, `Nomor HP`, `Password`, dan `Konfirmasi password` (dua terakhir tersembunyi), lalu membuat akun aktif ber-role `superadmin` dengan `must_change_password = true`, nomor ternormalisasi dan unique, serta password ter-hash. Bila belum ada Superadmin utama, akun ini juga ditandai `is_primary_superadmin = true` (diisi eksplisit lewat `forceFill`, bukan `#[Fillable]`) [D-220 butir 1, D-221 c] [D-54].
