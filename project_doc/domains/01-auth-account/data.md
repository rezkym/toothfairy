# Data akun dan identitas pasien

| Kunci | Isi |
|---|---|
| Tujuan | Menjelaskan skema, relasi, dan transaksi yang menjaga konsistensi akun serta pasien. |
| Sumber kebenaran | `database/migrations/`, `app/Models/{User,Patient,Consent,OtpChallenge,ManualPasswordReset}.php`, `app/Actions/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Spesifikasi](spec.md), [Backend](backend.md), [Model data umum](../../03-data-model.md) |

## 1. Tabel milik domain

Kolom wajib dan tanpa default kecuali dinyatakan lain. Kolom `id` bertipe BIGINT UNSIGNED auto-increment dan menjadi primary key kecuali disebut lain. `timestamps()` menambahkan `created_at` dan `updated_at` nullable.

| Tabel | Kolom dan default | Indeks dan relasi |
|---|---|---|
| `users` | `id`, `name` VARCHAR(150), `phone` VARCHAR(20), `password` VARCHAR(255), `remember_token` VARCHAR(100) nullable, `must_change_password` BOOLEAN default false, `account_status` VARCHAR(20) default `active`, `is_primary_superadmin` BOOLEAN default false, `created_for_branch_id` BIGINT UNSIGNED nullable (FK `branches.id`, restrict), `last_login_at` TIMESTAMP nullable, timestamps. | Unik `phone`. Indeks nonunik `created_for_branch_id` (indeks bawaan FK ke `branches.id`, `restrictOnDelete`). Aturan tanda Superadmin utama dan penanda cabang pembuat akun asisten (D-627) di [akses dan organisasi](../02-access-organization/data.md#19-kolom-users-yang-dipakai-domain-ini-tabel-milik-domain-01). |
| `patients` | `id`, `account_user_id` BIGINT UNSIGNED nullable, `medical_record_number` VARCHAR(20), `name` VARCHAR(150), `phone` VARCHAR(20) nullable, `relationship_to_account` VARCHAR(20) nullable, `nik` CHAR(16) nullable, `birth_date` DATE nullable, `gender` VARCHAR(10) nullable, `address` TEXT nullable, `created_by_user_id` BIGINT UNSIGNED nullable, timestamps. | Unik No. RM dan NIK (`patients_nik_unique`), indeks nonunik pada nama dan HP. Kedua FK ke `users.id` memakai `restrictOnDelete`. |
| `consents` | `id`, `user_id` BIGINT UNSIGNED, `consent_text_id` BIGINT UNSIGNED, `accepted_at` DATETIME, `ip_address` VARCHAR(45) nullable. | Unik gabungan `user_id, consent_text_id`. Kedua FK ke `users.id` dan `consent_texts.id` memakai `restrictOnDelete`. Versi dan status aktif teks ada di [pengaturan admin](../11-admin-settings/data.md). |
| `otp_challenges` | `id`, `user_id` BIGINT UNSIGNED, `phone` VARCHAR(20), `otp_hash` VARCHAR(255), `expires_at` DATETIME, `attempt_count` TINYINT UNSIGNED default 0, `status` VARCHAR(20) default `pending`, `verified_at` DATETIME nullable, `reset_token_hash` CHAR(64) nullable, `reset_token_expires_at` DATETIME nullable, `used_at` DATETIME nullable, timestamps. | FK `user_id` ke `users.id` memakai `restrictOnDelete`. Indeks pada `phone, created_at` dan `reset_token_hash`. Relasi percobaan kirim dijelaskan di [layanan WhatsApp](../12-whatsapp-service/data.md). |
| `manual_password_resets` | `id`, `user_id` dan `issued_by_user_id` BIGINT UNSIGNED, `code_hash` CHAR(64), `expires_at` DATETIME, `attempt_count` TINYINT UNSIGNED default 0, `used_at` dan `revoked_at` DATETIME nullable, timestamps. | Kedua FK ke `users.id` memakai `restrictOnDelete`. Indeks pada `user_id, used_at` dan `code_hash`. |
| `sessions` | `id` VARCHAR(255) primary key, `user_id` BIGINT UNSIGNED nullable, `ip_address` VARCHAR(45) nullable, `user_agent` TEXT nullable, `payload` LONGTEXT, `last_activity` INT. | Indeks pada `user_id` dan `last_activity`. `user_id` tanpa FK. |

**NIK unik.** NIK unik bila diisi dan boleh kosong ([spec §4](spec.md#pasien-yang-mirip-dan-nik-unik)). Penjaganya indeks unik `patients_nik_unique` pada kolom nullable; MySQL mengizinkan banyak baris `NULL` pada indeks unik, sehingga pasien tanpa NIK tidak saling menghalangi. Migration `2026_12_17_100000_make_patients_nik_unique.php` mencari NIK ganda lebih dulu (`nik IS NOT NULL`, termasuk string kosong). Bila ada, migration berhenti tanpa mengubah data dan menampilkan NIK tersamar (4 digit terakhir), ID, dan No. RM tiap pasiennya; petugas merapikan data itu sebelum migration dijalankan lagi.

**Tabel `sessions`.** Driver sesi aplikasi adalah `database` (`config/session.php:21`), sehingga setiap permintaan menulis ulang baris sesinya tanpa kunci. Pada permintaan paralel, flash dapat hilang. Data medis tidak disimpan di tabel ini dan tidak terdampak. Frekuensi kejadian belum diukur; tidak ada perubahan kode sekarang ([OQ-111](../../09-open-items.md#oq-111), lihat [spec §8](spec.md#8-hal-terbuka)).

Migrasi skema terdapat pada `0001_01_01_000000_create_users_table.php`, `2026_11_07_151910_update_users_table.php`, `2026_11_07_152835_create_patients_table.php`, `2026_11_07_153653_create_consents_table.php`, `2026_11_08_000000_drop_email_from_users_table.php`, `2026_11_13_090000_create_otp_challenges_table.php`, `2026_11_13_100000_create_manual_password_resets_table.php`, `2026_11_14_090000_add_is_primary_superadmin_to_users_table.php`, `2026_12_15_120000_add_created_for_branch_id_to_users_table.php`, dan `2026_12_17_100000_make_patients_nik_unique.php`, di `database/migrations/`.

## 2. Invarian

- `users.phone` adalah nomor login unik global. `patients.phone` terpisah dan boleh kosong. NIK dipakai untuk identifikasi, unik bila diisi, dan boleh kosong (§1).
- `account_user_id=null` menunjukkan pasien offline. Satu pasien tetap memiliki satu ID dan satu No. RM saat kepemilikannya berpindah. Riwayat merujuk ID pasien. Pemeriksaan maksimum satu `self` per akun tujuan dilakukan di Action pemindahan/penautan.
- Bukti persetujuan berisi waktu penerimaan dan IP yang tersedia saat pertama menerima pasangan akun dan teks. Pengaturan satu versi aktif per jenis dimiliki [domain pengaturan](../11-admin-settings/data.md).
- Model `User` memakai cast sandi `hashed`. Model `OtpChallenge` memakai cast enum untuk status dan cast waktu untuk bidang kedaluwarsa, verifikasi, kedaluwarsa token dan pemakaian. Tantangan menyimpan hash kode dan hash SHA-256 token. Reset manual menyimpan hash SHA-256 kode dan masa berlaku.
- Perilaku aplikasi dan aturan sinkronisasi nama yang disepakati dicatat di [spesifikasi §4](spec.md#4-aturan-bisnis).

## 3. Transaksi & locking

| Operasi | Unit perubahan |
|---|---|
| Registrasi | `RegisterPatientAccount` menulis akun, role, pasien diri sendiri, alokasi No. RM dan bukti persetujuan dalam satu transaksi. `AcceptConsent` memakai `firstOrCreate` pada pasangan akun dan versi. |
| Membuat pasien | `CreatePatient` mengalokasikan No. RM di transaksi yang sama dengan pasien. Aksi walk-in terkait mengunci sesi dan memeriksa ulang otorisasi. Jalur tambah anggota walk-in juga mengunci akun tujuan. |
| Ubah identitas pasien | `UpdatePatientIdentity` mengunci baris pasien. Penulisan bidang terpilih dan audit perubahan petugas berada dalam satu transaksi. |
| Pindah dan tautkan | `AssignsPatientAccount` mengunci pasien lalu akun tujuan lama yang dipilih atau membuat akun baru dalam transaksi. Action memeriksa ulang kebijakan dan keabsahan tujuan. Audit merekam perubahan pemilik dan hubungan serta alasan pindah atau pemeriksaan identitas untuk tautkan. Pindah ke akun baru mengikutkan audit pembuatan dan pemberian peran di transaksi yang sama. |
| Ubah nama Profil | `ChangeProfileName` menulis nama akun dan nama pasien diri sendiri dalam satu transaksi, tanpa audit. Urutan kunci: pasien, lalu akun (`WriteAccountWithSelfPatients`). |
| Ubah nomor HP | `ChangePhone` menulis HP akun, HP pasien diri sendiri dan audit dalam satu transaksi. Urutan kunci: pasien, lalu akun (`WriteAccountWithSelfPatients`). Jalur penggantian nomor akun nonaktif dimiliki [akses dan organisasi](../02-access-organization/backend.md). |
| Ubah sandi dari akun sesi | `ChangePassword` atau `ChangeTemporaryPassword` menulis sandi, menghapus sesi lain dan mencatat audit dalam transaksi. |
| Minta dan verifikasi OTP | `RequestPasswordResetOtp` mengunci akun aktif, mengakhiri tantangan `pending` dan `verified` lama, membuat tantangan baru dan audit. Pesan Kode OTP masuk antrean layanan setelah transaksi selesai, sehingga antrean yang menolak tidak membatalkan tantangan. `VerifyPasswordResetOtp` memakai `lockForUpdate` pada tantangan pending terbaru dan menyimpan perubahan status atau penghitung sebelum melempar galat validasi. |
| Pakai token reset OTP | `ResetPasswordWithToken` mengunci tantangan terverifikasi dan akun. Sesudah pemeriksaan ulang, sandi berubah, flag sementara dibersihkan, tantangan ditandai terpakai, sesi lain dihapus dan aksi diaudit. |
| Terbitkan kode reset manual | `IssueManualPasswordReset` mengunci akun tujuan, menandai kode lama yang masih belum terpakai dan belum dicabut, menyimpan hash baru dan audit. Notifikasi dikirim seusai commit. |
| Verifikasi dan pakai kode reset manual | `VerifyManualResetCode` mengunci kode terbaru yang masih memenuhi syarat seleksi dan menyimpan upaya gagal sebelum mengembalikan galat. `ResetPasswordWithManualCode` mengunci kode dan akun, memeriksa ulang masa berlaku dan batas salah, menulis sandi, menandai pemakaian, menghapus sesi lain dan mengaudit. |

Ubah nama Profil, ubah nomor HP, dan ganti nomor HP akun nonaktif memakai `WriteAccountWithSelfPatients`. Urutan kuncinya pasien lalu akun, sama dengan pendaftaran online serta pindah dan tautkan akun:

1. Id pasien diri sendiri dibaca sebelum transaksi.
2. Pasien itu dikunci dengan id utama, urut id. Kunci lewat pemilik ikut mengunci celah indeks, sehingga saling menunggu dengan tambah anggota keluarga oleh petugas.
3. Akun dikunci.
4. Daftar pasien diri sendiri dibaca ulang. Bila ada pasien yang baru ditautkan di sela, transaksi dibatalkan dan diulang satu kali; bila terjadi lagi, `SelfPatientLinkedMeanwhile` dilempar tanpa menulis apa pun. Pasien yang sudah pindah tidak ditulis.

`WriteAccountWithSelfPatients` tidak boleh dipanggil di dalam transaksi lain. Test: `tests/Concurrency/ParallelAccountLockOrderTest.php` dan `tests/Feature/Settings/SelfPatientLinkedDuringSaveTest.php`.

## 4. ERD mermaid domain

```mermaid
erDiagram
    USERS o|--o{ PATIENTS : "pemilik akun"
    USERS o|--o{ PATIENTS : "pembuat"
    USERS ||--o{ CONSENTS : "menerima"
    CONSENT_TEXTS ||--o{ CONSENTS : "versi teks"
    USERS ||--o{ OTP_CHALLENGES : "meminta"
    USERS ||--o{ MANUAL_PASSWORD_RESETS : "akun sasaran"
    USERS ||--o{ MANUAL_PASSWORD_RESETS : "petugas penerbit"
    USERS o|..o{ SESSIONS : "akun sesi tanpa FK"
```

Indeks unik NIK pada `PATIENTS` tidak tampak di diagram (§1).

Relasi ke pendaftaran, kunjungan dan percobaan kirim ada di [model data lintas domain](../../03-data-model.md).

## 5. Seeder/factory terkait

- `DemoDataSeeder` dibatasi ke local, testing dan staging. Data demo memakai nomor fixture serta identitas fiktif untuk NIK, tanggal lahir, jenis kelamin dan alamat. Cara pemasangan dijelaskan di [lingkungan](../../07-environments.md). Akun Superadmin pertama dibuat lewat `app:create-superadmin` sesuai [akses dan organisasi](../02-access-organization/backend.md).
- `UserFactory` menyediakan akun dengan sandi sementara dan pemilik profil pasien. Pembuatan pemilik akun tidak otomatis menjadi bukti persetujuan. `PatientFactory` menyediakan pasien berakun atau offline dan nomor yang terpisah dari alokasi generator.
- `ConsentFactory` membuat bukti untuk pengguna dan teks. `OtpChallengeFactory` membuat tantangan pending dengan HP akun, hash uji dan waktu berlaku sesuai konfigurasi. `ManualPasswordResetFactory` menyiapkan catatan reset manual.
