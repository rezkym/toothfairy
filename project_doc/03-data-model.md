# Model data

| Kunci | Isi |
|---|---|
| Tujuan | Menetapkan aturan database yang berlaku untuk semua tabel, menunjuk domain pemilik tiap tabel, memberi gambaran relasi lintas domain, dan menjelaskan FK sirkular serta pola transaksi dan locking bersama. |
| Sumber kebenaran | `database/migrations/`, `config/database.php`, `app/Models/`, `app/Actions/Numbering/ReserveNextNumber.php`, `app/Actions/**` (pola transaksi dan kunci) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Arsitektur](02-architecture.md), [Keamanan dan privasi](04-security-privacy.md), [Gaya kode](05-code-style.md), [Hal terbuka](09-open-items.md#oq) |

Berkas ini tidak memuat kolom tabel, kecuali satu pengecualian: `number_sequences` ([bagian 1, Pengecualian kepemilikan tabel penomoran](#pengecualian-kepemilikan-tabel-penomoran)). Kolom, tipe, indeks, dan invarian tabel lain ada di `data.md` domain pemilik (indeks di [bagian 2](#2-indeks-tabel--domain-pemilik)). Di sini hanya aturan umum, peta kepemilikan, dan relasi tingkat entitas.

## 1. Aturan DB umum
<a id="aturan-db-umum"></a>

### Mesin dan karakter

- Database: MySQL 8.4 (Docker `toothfairy-mysql` untuk pengembangan). Koneksi default dibaca dari `DB_CONNECTION` (`config/database.php`).
- Karakter dan urutan: `utf8mb4` dan `utf8mb4_unicode_ci` (pencarian tidak membedakan huruf besar kecil dan aksen).
- Nama database: pengembangan `toothfairy_poli_gigi`, test otomatis `toothfairy_poli_gigi_testing`. Nama database staging dan produksi dari variabel lingkungan; nilai `.env` tidak ditulis di dokumen.

### Penamaan dan tipe

- Tabel jamak snake_case (`appointment_sessions`), kolom snake_case. Primary key `id` BIGINT UNSIGNED auto-increment, kecuali tabel yang menyebut kunci lain (mis. `number_sequences.key`, `sessions.id`).
- FK bernama `{model}_id`; FK ke `users` yang menyebut peran memakai nama peran (`created_by_user_id`, `actor_user_id`, `assistant_user_id`).
- `created_at` dan `updated_at` dibuat dengan `timestamps()` (nullable).
- Enum PHP disimpan sebagai string (`VARCHAR`), bukan `ENUM` MySQL, sehingga nilai baru tidak memerlukan `ALTER TABLE`. Nilai dan label enum dimiliki spec domain pemilik.
- Status aktif atau nonaktif yang hanya punya dua kondisi memakai kolom boolean `is_active`, bukan kolom `status` string.
- Kolom `string` pada migrasi aplikasi ditulis dengan panjang eksplisit agar indeks efisien. Migrasi bawaan framework dan paket (mis. `notifications`, `activity_log`, `media`) memakai panjang bawaan.
- Tidak ada `SoftDeletes` pada model mana pun.

### Waktu

- Semua waktu disimpan dalam UTC. Zona aplikasi `UTC` ditetapkan langsung di `config/app.php`; zona cabang dan zona klinik dipakai untuk tampilan, jam sesi, dan penomoran. Tiga sumber zona dan kegunaannya: [02-architecture §Zona waktu](02-architecture.md#zona-waktu).
- Kolom waktu bertipe `DATETIME` atau `TIMESTAMP` (`timestamps()` dan `timestamp()` menghasilkan `TIMESTAMP`), keduanya tanpa zona dan berisi UTC. Konversi dari dan ke zona cabang dipusatkan di `App\Support\ClinicClock`; kode lain tidak menghitung zona sendiri.

### Aturan FK

- Bawaan semua FK: `restrictOnDelete`. Menghapus baris induk yang masih dirujuk ditolak oleh database.
- `cascadeOnDelete` hanya dipakai pada:
  - tabel pivot paket role dan izin (`model_has_permissions`, `model_has_roles`, `role_has_permissions`);
  - `activity_log_branches.activity_log_id` dan `activity_log_practices.activity_log_id` (baris pelabelan ikut hilang bersama baris catatan aktivitasnya).
- `nullOnDelete` hanya dipakai pada `appointment_sessions.current_appointment_id` (FK sirkular: [bagian 4](#4-fk-sirkular)).
- `sessions.user_id` hanya berindeks dan bukan FK.
- Aturan hapus per tabel ada di `data.md` domain pemilik; aturan di atas adalah ringkasan umum.

### Hapus permanen

- Data medis tidak pernah dihapus permanen. Perubahan dilakukan dengan menambah versi, riwayat, atau status, bukan menghapus baris.
- Hapus permanen hanya berlaku untuk data bukan medis:
  - catatan aktivitas yang melewati masa simpan per kelompok (perintah `activitylog:clean`; empat kelompok terkunci `medical-records`, `medical-files`, `medical-edit-rights`, `system-settings` dikecualikan dari pembersihan oleh `CleanAuditLogs::RETAINED_LOG_NAMES`);
  - catatan pengiriman WhatsApp (`whatsapp_delivery_attempts`, OTP dan pemberitahuan) yang melewati masa simpan baris "Pengiriman WhatsApp" (perintah `app:clean-whatsapp-delivery-attempts`, harian 03.00 zona klinik; aturan di [12-whatsapp-service/data §1.A, bagian "Masa simpan catatan pengiriman"](domains/12-whatsapp-service/data.md));
  - baris `sessions` yang kedaluwarsa dan sesi lain milik pengguna yang mengganti sandi (`InvalidateOtherSessions`).
  - baris pengecualian jam buka cabang yang dihapus Admin atau Superadmin, dan baris jam buka mingguan untuk hari yang ditandai tutup saat jam buka disimpan; aturannya di [jam buka cabang](domains/02-access-organization/spec-aturan-operasional.md#414-jam-buka-cabang).
- Keadaan sekarang untuk masa simpan catatan aktivitas: kode memakai masa simpan per kelompok (bawaan 365 hari, diatur lewat kunci `audit_retention` di `system_settings`). Aturan dan keadaan aplikasi ada di [keamanan §Kelompok dan masa simpan](04-security-privacy.md#kelompok-dan-masa-simpan).
- Perintah destruktif database (mis. `migrate:fresh`) dilarang di production (`DB::prohibitDestructiveCommands`); staging masih mengizinkannya untuk mengisi ulang database demo (seeder demo berjalan di local, testing, dan staging, tidak di production). Lihat [02-architecture §Perilaku bawaan aplikasi](02-architecture.md#perilaku-bawaan-aplikasi).

### Migrasi

- Migrasi dan `data.md` domain pemilik adalah kontrak skema: tabel atau kolom baru wajib memperbarui `data.md` domain pemilik dan [indeks tabel](#2-indeks-tabel--domain-pemilik).
- Satu migrasi aplikasi membuat satu tabel. FK sirkular ditambahkan oleh migrasi tersendiri ([bagian 4](#4-fk-sirkular)). Migrasi bawaan framework dan paket dikecualikan karena membuat beberapa tabel sekaligus: `0001_01_01_000000_create_users_table.php` (`users` dan `sessions`), `0001_01_01_000001_create_cache_table.php` (`cache`, `cache_locks`), `0001_01_01_000002_create_jobs_table.php` (`jobs`, `job_batches`, `failed_jobs`), dan `2026_11_07_111409_create_permission_tables.php` (lima tabel role dan izin).
- Migrasi yang sudah dijalankan di lingkungan bersama tidak diedit; perubahan skema memakai migrasi baru. Aturan gaya migrasi lain: [05-code-style](05-code-style.md).
- Tahap pengembangan: tidak ada migrasi data lama. Database development, testing, dan staging diisi ulang dari migrasi dan seeder, dan semua seeder wajib patuh aturan data yang diputuskan (aturan yang diputuskan dan belum diikuti aplikasi; rincian di [02-architecture §Data lama dan seeder](02-architecture.md#data-lama-dan-seeder) dan [03-schedule-sessions/data §5](domains/03-schedule-sessions/data.md#5-seederfactory-terkait)).

### Tabel bawaan framework

Lima tabel bawaan framework tidak dimiliki domain mana pun. Kolomnya standar Laravel. Tabel `users` dan `sessions` juga dibuat oleh migrasi bawaan (`0001_01_01_000000_create_users_table.php`) tetapi dimiliki domain 01.

| Tabel | Dipakai untuk | Migrasi |
|---|---|---|
| `cache`, `cache_locks` | Penyimpanan cache dan kunci cache (driver `database`; dipakai juga oleh pembatas laju). | `0001_01_01_000001_create_cache_table.php` |
| `jobs`, `job_batches`, `failed_jobs` | Antrean `database`, batch, dan job gagal. Antrean yang dipakai: [02-architecture §Queue](02-architecture.md#queue). | `0001_01_01_000002_create_jobs_table.php` |

Tabel `sessions` (sesi login) dimiliki domain Auth: kolomnya di [01-auth-account/data](domains/01-auth-account/data.md). Risiko tulis ulang sesi pada permintaan paralel: [02-architecture §Alur request](02-architecture.md#alur-request) butir 9 ([OQ-111](09-open-items.md#oq-111)).

### Pengecualian kepemilikan tabel penomoran

Aturan umum "kolom tabel hanya di `data.md` domain pemilik" punya satu pengecualian: kolom `number_sequences` ditulis di berkas ini ([bagian 5](#5-transaksi--locking)). Alasannya, tabel itu infrastruktur penomoran lintas domain dan tidak punya domain pemilik tunggal: pemakainya nomor rekam medis pasien (`patients`, domain 01; format dan aturan di 06) dan nomor referensi pendaftaran (04). Aturan bisnis tiap nomor tetap dimiliki domain pemakai; berkas ini hanya memiliki tabel, kunci deret, dan pola pemesanan nomor. Domain [04-booking](domains/04-booking/data.md) dan [06-clinical-records](domains/06-clinical-records/data.md) menautkan ke bagian 5, tidak menyalin kolomnya.

## 2. Indeks tabel → domain pemilik
<a id="indeks-tabel"></a>

Satu baris per tabel (57 tabel di aplikasi, termasuk lima tabel paket role dan izin). Satu tabel dimiliki satu domain; domain lain menautkan, tidak menyalin kolomnya. Satu pengecualian: `number_sequences` ([bagian 1](#pengecualian-kepemilikan-tabel-penomoran)).

| Tabel | Domain pemilik | Berkas kolom | Catatan lintas domain |
|---|---|---|---|
| `users` | 01 Auth dan akun | [01-auth-account/data](domains/01-auth-account/data.md) | Dirujuk hampir semua tabel lewat FK pembuat, aktor, atau penanggung jawab. `created_for_branch_id` ke `branches` (cabang pembuat akun asisten). |
| `patients` | 01 Auth dan akun | [01-auth-account/data](domains/01-auth-account/data.md) | `account_user_id` ke `users`. Dirujuk `appointments`, `visits`, `follow_ups`, `odontogram_entries`, `periodontal_measurements`, `patient_dentition_preferences`. Nomor rekam medis dari `number_sequences`. |
| `consents` | 01 Auth dan akun | [01-auth-account/data](domains/01-auth-account/data.md) | Merujuk `users` dan `consent_texts` (teks dimiliki 11). |
| `otp_challenges` | 01 Auth dan akun | [01-auth-account/data](domains/01-auth-account/data.md) | Dirujuk `whatsapp_delivery_attempts` (12). |
| `manual_password_resets` | 01 Auth dan akun | [01-auth-account/data](domains/01-auth-account/data.md) | Dua FK ke `users` (pemilik akun dan pemberi kode). |
| `sessions` | 01 Auth dan akun | [01-auth-account/data](domains/01-auth-account/data.md) | Sesi login (driver `database`). `user_id` berindeks tanpa FK. Risiko tulis ulang pada permintaan paralel: [OQ-111](09-open-items.md#oq-111) ([hal terbuka](#7-hal-terbuka)). |
| `clinics` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Induk `branches`. |
| `branches` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Dirujuk jadwal, sesi, kunjungan, penugasan, dan pelabelan audit. Menyimpan zona waktu cabang. |
| `doctors` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Satu baris per akun dokter (`user_id` unik). Dirujuk jadwal, sesi, kunjungan, tindak lanjut, delegasi, dan pelabelan audit. |
| `doctor_branches` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Pivot dokter dan cabang. |
| `doctor_assistant_invites` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Undangan asisten per dokter dan cabang. |
| `doctor_assistant_assignments` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Penugasan asisten; merujuk undangan asalnya. Dipakai gerbang onboarding asisten ([02-architecture §Gerbang middleware](02-architecture.md#gerbang-middleware)). |
| `admin_branches` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Pivot Admin dan cabang yang dikelola. |
| `roles` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Tabel paket `spatie/laravel-permission`. |
| `permissions` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Tabel paket `spatie/laravel-permission`. |
| `model_has_roles` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Pivot paket `spatie/laravel-permission`; memakai `cascadeOnDelete`. |
| `model_has_permissions` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Pivot paket `spatie/laravel-permission`; memakai `cascadeOnDelete`. |
| `role_has_permissions` | 02 Akses dan organisasi | [02-access-organization/data](domains/02-access-organization/data.md) | Pivot paket `spatie/laravel-permission`; memakai `cascadeOnDelete`. |
| `practice_schedules` | 03 Jadwal dan sesi | [03-schedule-sessions/data](domains/03-schedule-sessions/data.md) | Merujuk `doctors` dan `branches`. Sumber penerbitan sesi. |
| `schedule_exceptions` | 03 Jadwal dan sesi | [03-schedule-sessions/data](domains/03-schedule-sessions/data.md) | Pengecualian jadwal per dokter dan cabang. |
| `appointment_sessions` | 03 Jadwal dan sesi | [03-schedule-sessions/data](domains/03-schedule-sessions/data.md) | Sesi praktik dan kuota. Dirujuk `appointments`; menyimpan `current_appointment_id` (FK sirkular, [bagian 4](#4-fk-sirkular)). Kunci pada baris ini mengatur antrean ([bagian 5](#5-transaksi--locking)). Aturan indeks unik sesi dan slot yang sudah terbit ada di [03-schedule-sessions/data](domains/03-schedule-sessions/data.md). Kolom `attention_reason` menandai sesi berpasien yang tidak lagi sesuai jadwal atau jam buka (D-686). |
| `appointments` | 04 Pendaftaran | [04-booking/data](domains/04-booking/data.md) | Merujuk `patients`, `appointment_sessions`, dan `users`; pendaftaran pengganti merujuk pendaftaran asal. Nomor referensi dari `number_sequences`. Status antrean dikelola domain 05 ([05-queue/data](domains/05-queue/data.md)). |
| `appointment_events` | 04 Pendaftaran | [04-booking/data](domains/04-booking/data.md) | Riwayat perubahan pendaftaran dan antrean (aktor kosong untuk perubahan oleh sistem). Aturan event antrean: [05-queue/data](domains/05-queue/data.md). |
| `visits` | 06 Rekam klinis | [06-clinical-records/data](domains/06-clinical-records/data.md) | Satu kunjungan per pendaftaran (`appointment_id` unik). Merujuk `patients`, `doctors`, `branches`. |
| `medical_records` | 06 Rekam klinis | [06-clinical-records/data](domains/06-clinical-records/data.md) | Satu rekam per kunjungan. |
| `medical_record_visibilities` | 06 Rekam klinis | [06-clinical-records/data](domains/06-clinical-records/data.md) | Pengaturan tampil ke pasien per bagian rekam. |
| `medical_record_treatments` | 06 Rekam klinis | [06-clinical-records/data](domains/06-clinical-records/data.md#110-medical_record_treatments) | Tindakan dari bank yang dipilih pada rekam; yang dilepas ditandai, tidak dihapus. |
| `medical_edit_delegations` | 06 Rekam klinis | [06-clinical-records/data](domains/06-clinical-records/data.md) | Izin tetap asisten mengedit rekam dokter di cabang tertentu. |
| `medical_edit_delegation_requests` | 06 Rekam klinis | [06-clinical-records/data](domains/06-clinical-records/data.md) | Permintaan delegasi; merujuk delegasi hasil persetujuan. |
| `medical_change_requests` | 06 Rekam klinis | [06-clinical-records/data](domains/06-clinical-records/data.md) | Permintaan perubahan rekam yang sudah dikunci. |
| `follow_ups` | 06 Rekam klinis | [06-clinical-records/data](domains/06-clinical-records/data.md) | Tindak lanjut per kunjungan. |
| `media` | 06 Rekam klinis | [06-clinical-records/data](domains/06-clinical-records/data.md) | Tabel paket `spatie/laravel-medialibrary`; dipakai untuk lampiran kunjungan (collection `medical_files`, relasi polimorfik ke `visits`). Berkas disimpan di disk privat. |
| `treatments` | 06 Rekam klinis | [06-clinical-records/data](domains/06-clinical-records/data.md#6-bank-tindakan) | Bank tindakan; merujuk `branches` (kosong = semua cabang). |
| `tooth_conditions` | 07 Odontogram dan periodontal | [07-odontogram/data](domains/07-odontogram/data.md) | Master kondisi gigi. |
| `odontogram_entries` | 07 Odontogram dan periodontal | [07-odontogram/data](domains/07-odontogram/data.md) | Merujuk `visits`, `patients`, `tooth_conditions`, `users`. |
| `periodontal_measurements` | 07 Odontogram dan periodontal | [07-odontogram/data](domains/07-odontogram/data.md) | Merujuk `visits`, `patients`, `users`. |
| `periodontal_tooth_versions` | 07 Odontogram dan periodontal | [07-odontogram/data](domains/07-odontogram/data.md) | Penanda versi periodontal per kunjungan dan gigi; merujuk `visits`. |
| `patient_dentition_preferences` | 07 Odontogram dan periodontal | [07-odontogram/data](domains/07-odontogram/data.md) | Satu baris per pasien (`patient_id` unik). |
| `notifications` | 09 Notifikasi | [09-notifications/data](domains/09-notifications/data.md) | Tabel notifikasi bawaan Laravel (kanal `database`); penerima polimorfik. |
| `activity_log` | 10 Laporan dan audit | [10-reports-audit/data](domains/10-reports-audit/data.md) | Tabel paket `spatie/laravel-activitylog`; subjek dan pelaku polimorfik. Pembersihan terjadwal: [02-architecture §Scheduler](02-architecture.md#scheduler). |
| `activity_log_branches` | 10 Laporan dan audit | [10-reports-audit/data](domains/10-reports-audit/data.md) | Label cabang per catatan aktivitas. Merujuk `activity_log` (cascade) dan `branches`. |
| `activity_log_practices` | 10 Laporan dan audit | [10-reports-audit/data](domains/10-reports-audit/data.md) | Label praktik (dokter dan cabang) per catatan aktivitas. Merujuk `activity_log` (cascade), `doctors`, `branches`. |
| `consent_texts` | 11 Admin dan pengaturan | [11-admin-settings/data](domains/11-admin-settings/data.md) | Versi teks persetujuan. Dirujuk `consents` (01). |
| `branch_session_quotas` | 11 Admin dan pengaturan | [11-admin-settings/data §1.A](domains/11-admin-settings/data.md) | Kuota awal dan batas maksimal sesi per cabang (satu baris per cabang, `branch_id` unik); `updated_by_user_id` ke `users`. |
| `system_settings` | 11 Admin dan pengaturan | [11-admin-settings/data](domains/11-admin-settings/data.md) | Pasangan kunci dan nilai pengaturan; `updated_by_user_id` ke `users`. |
| `branch_opening_hours` | 02 Akses dan organisasi | [02-access-organization/data §1.10](domains/02-access-organization/data.md#110-jam-buka-cabang) | Sudah ada di aplikasi. Jam buka mingguan per cabang; merujuk `branches`. Kolom hanya di data 02. Hari tanpa baris berarti tutup dan cabang tanpa baris berstatus "belum diatur" (aturan di data 02 §1.10). Mengubahnya membatalkan sesi kosong mendatang di luar jam buka baru dan menandai yang berpasien ([03-schedule-sessions/spec](domains/03-schedule-sessions/spec.md#jam-buka-cabang-dan-horizon-sesi)). |
| `branch_opening_exceptions` | 02 Akses dan organisasi | [02-access-organization/data §1.10](domains/02-access-organization/data.md#110-jam-buka-cabang) | Sudah ada di aplikasi. Pengecualian jam buka per tanggal per cabang; merujuk `branches` dan `users`. Aturan "semua sesi di dalam jam buka" dimiliki [03-schedule-sessions](domains/03-schedule-sessions/spec.md#jam-buka-cabang-dan-horizon-sesi) dan sudah diterapkan aplikasi. Pengecualian boleh diubah atau dihapus selama tanggal belum lewat (aturan di data 02 §1.10). |
| `session_delay_histories` | 03 Jadwal dan sesi | [03-schedule-sessions/data](domains/03-schedule-sessions/data.md#1-tabel-milik-domain) | Riwayat pasang, ubah, dan hapus jadwal mundur per sesi (tanpa hard delete); kolom hanya di data 03. Data domain sesi, bukan catatan aktivitas: tidak ikut pembersihan otomatis dan tidak dihapus permanen (aturan di data 03). |
| `whatsapp_connection_alerts` | 12 Service WhatsApp | [12-whatsapp-service/data](domains/12-whatsapp-service/data.md) | Satu kejadian gangguan terbuka per kunci, yaitu tiap sesi dan layanan, tanpa foreign key. |
| `whatsapp_delivery_attempts` | 12 Service WhatsApp | [12-whatsapp-service/data](domains/12-whatsapp-service/data.md) | Satu baris per laporan hasil akhir pesan dari service (OTP maupun pemberitahuan, tanpa `otp_challenge_id`, nomor tujuan tersamar). |
| `appointment_whatsapp_messages` | 09 Notifikasi | [09-notifications/data §1.2](domains/09-notifications/data.md) | Kaitan satu pesan WhatsApp pemberitahuan: `request_id` → pendaftaran, jenis perubahan, peran penerima, nomor tersamar, peminta, potret status dan jadwal (D-841), serta menit jadwal mundur dan riwayat pemicunya untuk jenis jadwal mundur. Tanpa isi pesan dan nomor lengkap; disimpan selamanya dan tidak ikut pembersihan masa simpan (D-851). |
| `number_sequences` | Lintas domain | [Bagian 5 berkas ini](#5-transaksi--locking) | Satu-satunya tabel yang didefinisikan di berkas ini (pengecualian kepemilikan: [bagian 1](#pengecualian-kepemilikan-tabel-penomoran)). Dipakai nomor rekam medis pasien (`patients.medical_record_number`, tabel milik 01; format dan aturan di 06) dan nomor referensi pendaftaran (04). |
| `cache` | Bawaan framework | Bagian 1 berkas ini | Tidak dimiliki domain. |
| `cache_locks` | Bawaan framework | Bagian 1 berkas ini | Tidak dimiliki domain. |
| `jobs` | Bawaan framework | Bagian 1 berkas ini | Tidak dimiliki domain. |
| `job_batches` | Bawaan framework | Bagian 1 berkas ini | Tidak dimiliki domain. |
| `failed_jobs` | Bawaan framework | Bagian 1 berkas ini | Tidak dimiliki domain. |

Service WhatsApp memiliki database sendiri (terpisah dari database aplikasi) dengan skema yang dimiliki [12-whatsapp-service/data](domains/12-whatsapp-service/data.md); tabelnya tidak termasuk dalam indeks ini. Skemanya dibuat service sendiri, bukan migrasi Laravel. Antreannya menerima OTP lupa sandi dan pemberitahuan pendaftaran dari aplikasi.

## 3. ERD ringkas lintas domain

Hanya entitas dan relasi; kolom ada di `data.md` tiap domain. Tabel pivot, tabel paket, dan tabel bawaan framework tidak digambar kecuali bila perlu untuk relasi. Garis putus-putus menandai FK yang diisi sesudah baris lain ada ([FK sirkular](#4-fk-sirkular)). Diagram harus sama dengan `data.md` domain; bila berbeda, `data.md` domain yang benar dan diagram diperbaiki.

```mermaid
erDiagram
    clinics ||--o{ branches : memiliki
    users ||--o| doctors : "akun dokter"
    doctors }o--o{ branches : "doctor_branches"
    users }o--o{ branches : "admin_branches"
    branches |o--o{ users : "cabang pembuat akun asisten"
    doctors ||--o{ doctor_assistant_invites : mengundang
    doctors ||--o{ doctor_assistant_assignments : "menugaskan"
    users ||--o{ doctor_assistant_assignments : "asisten"
    branches ||--o{ doctor_assistant_assignments : "di cabang"
    doctor_assistant_invites ||--o| doctor_assistant_assignments : "menjadi"

    users ||--o{ patients : "akun penanggung jawab"
    users ||--o{ consents : menyetujui
    consent_texts ||--o{ consents : "versi teks"
    users ||--o{ otp_challenges : meminta
    otp_challenges |o--o{ whatsapp_delivery_attempts : "percobaan kirim (opsional)"
    users ||--o{ manual_password_resets : "kode manual"

    doctors ||--o{ practice_schedules : memiliki
    branches ||--o{ practice_schedules : "di cabang"
    doctors ||--o{ schedule_exceptions : memiliki
    branches ||--o{ schedule_exceptions : "di cabang"
    practice_schedules ||--o{ appointment_sessions : "menerbitkan"
    doctors ||--o{ appointment_sessions : memiliki
    branches ||--o{ appointment_sessions : "di cabang"

    patients ||--o{ appointments : mendaftar
    appointment_sessions ||--o{ appointments : "berisi"
    appointment_sessions |o..o| appointments : "current_appointment_id"
    appointments |o--o{ appointments : "pengganti dari"
    appointments ||--o{ appointment_events : "riwayat"
    users ||--o{ appointment_events : "aktor"

    appointments ||--o| visits : "menjadi"
    patients ||--o{ visits : "kunjungan"
    doctors ||--o{ visits : "menangani"
    branches ||--o{ visits : "di cabang"
    visits ||--o| medical_records : "rekam"
    medical_records ||--o{ medical_record_visibilities : "tampil ke pasien"
    medical_records ||--o{ medical_change_requests : "permintaan ubah"
    medical_records ||--o{ medical_record_treatments : "tindakan dipilih"
    treatments ||--o{ medical_record_treatments : "dipakai di rekam"
    visits ||--o{ follow_ups : "tindak lanjut"
    branches |o--o{ treatments : "tindakan cabang"
    visits ||--o{ media : "lampiran"
    doctors ||--o{ medical_edit_delegations : "didelegasikan"
    users ||--o{ medical_edit_delegations : "asisten"
    medical_edit_delegations ||--o| medical_edit_delegation_requests : "hasil persetujuan"

    visits ||--o{ odontogram_entries : "odontogram"
    tooth_conditions ||--o{ odontogram_entries : "kondisi"
    visits ||--o{ periodontal_measurements : "periodontal"
    visits ||--o{ periodontal_tooth_versions : "versi gigi"
    patients ||--o{ odontogram_entries : "pasien"
    patients ||--o{ periodontal_measurements : "pasien"
    patients ||--o| patient_dentition_preferences : "pilihan gigi"

    users ||--o{ notifications : "penerima"
    activity_log ||--o{ activity_log_branches : "label cabang"
    activity_log ||--o{ activity_log_practices : "label praktik"
    branches ||--o{ activity_log_branches : "cabang"
    doctors ||--o{ activity_log_practices : "dokter"
```

Catatan membaca:

- Relasi ke `users` untuk pembuat, penyetuju, peninjau, pembatal, dan aktor ada di banyak tabel dan tidak digambar satu per satu (daftar tabel per FK ada di `data.md` domain).
- `notifications`, `activity_log`, dan `media` memakai relasi polimorfik; garis di diagram adalah penerima atau subjek yang umum dipakai.
- `number_sequences`, tabel pembuat nomor, tidak punya FK dan tidak digambar.
- Tabel `sessions`, `cache`, `jobs`, dan tabel paket role dan izin tidak digambar.
- Tabel `branch_opening_hours` dan `branch_opening_exceptions` belum digambar; relasinya ke `branches` ada di [data 02 §1.10](domains/02-access-organization/data.md#110-jam-buka-cabang).

## 4. FK sirkular
<a id="fk-sirkular"></a>

Satu-satunya FK sirkular adalah `appointment_sessions.current_appointment_id` yang merujuk `appointments.id`, sementara `appointments.appointment_session_id` merujuk `appointment_sessions.id`.

- Tabel `appointment_sessions` dibuat pertama tanpa FK pada `current_appointment_id`; kolomnya nullable. Tabel `appointments` dibuat kemudian. FK `current_appointment_id` ditambahkan oleh migrasi tersendiri sesudah kedua tabel ada: `2026_11_09_080002_add_current_appointment_foreign_key_to_appointment_sessions_table.php`.
- Aturan hapus: `nullOnDelete`. Ini satu-satunya `nullOnDelete` di database ([bagian 1](#1-aturan-db-umum)). Pendaftaran tidak dihapus permanen, sehingga aturan ini adalah pengaman, bukan jalur yang dipakai aplikasi.
- Migrasi baru yang menambah tabel dengan FK saling merujuk wajib memakai pola yang sama: buat kedua tabel dulu, tambahkan FK kedua dalam migrasi terpisah.
- Pemilik kolom dan aturan isinya (siapa yang boleh mengubah `current_appointment_id`, kapan dikosongkan): [03-schedule-sessions/data](domains/03-schedule-sessions/data.md) dan [05-queue/data](domains/05-queue/data.md).

## 5. Transaksi & locking
<a id="transaksi--locking"></a>

### Pola umum

- Setiap Action yang menulis lebih dari satu baris, atau yang membaca lalu menulis berdasarkan hasil bacaan, berjalan dalam `DB::transaction`. Efek ke luar database (notifikasi) dijalankan setelah commit (`DB::afterCommit`). Aturan Action: [02-architecture §Lapisan](02-architecture.md#lapisan-routerequestactionmodelresourcepage).
- Kunci baris memakai `lockForUpdate()` dan model dibaca ulang setelah kunci didapat, bukan memakai salinan yang dibaca sebelum transaksi.
- Baris `appointment_sessions` adalah kunci untuk semua perubahan pendaftaran dan antrean pada sesi itu. Semua Action antrean (panggil, check-in, mulai, selesai, tandai tidak hadir, urutkan ulang, pulihkan) dan Action pendaftaran yang menyentuh kuota atau nomor antrean mengunci baris sesi yang sama lebih dulu. Nomor antrean baru dihitung sebagai nomor tertinggi pada sesi ditambah satu, di dalam kunci itu. Urutan kunci global untuk jalur yang mengunci lebih dari satu jenis baris: dokter, lalu cabang, praktik, penugasan, sesi, pasien, dan akun; tiap jalur hanya mengambil yang diperlukannya. Urutan itu berlaku untuk kunci yang diambil langsung oleh Action (`lockForUpdate` dan `sharedLock`) pada baris yang sudah ada; kunci yang diambil MySQL lewat kunci asing saat menyisipkan catatan aktivitas atau pendaftaran tidak termasuk. Pengecualian yang ada di kode: terima undangan mengunci undangan lebih dulu; ubah role atau cabang Admin mengunci akun sebelum cabang dan penugasan; tambah anggota keluarga oleh petugas mengunci akun lalu menyisipkan pasien baru, sehingga tidak mengunci baris pasien yang sudah ada (`AddFamilyMember::createForStaff`). Aturan dan alasannya dimiliki [01/data](domains/01-auth-account/data.md#3-transaksi--locking), [02/data](domains/02-access-organization/data.md#3-transaksi--locking), [04-booking/data](domains/04-booking/data.md#3-transaksi--locking), dan [03-schedule-sessions/data](domains/03-schedule-sessions/data.md). Jalur jadwal dan sesi yang membaca jam buka menyisipkan kunci bersama baris `branches` tepat sesudah kunci dokter, sehingga urutannya dokter → cabang → jadwal atau pengecualian → sesi (urut id) → pasien (D-680). Batal pendaftaran, ubah jadwal, dan setujui pengganti yang punya pendaftaran asal mengunci dokter dan cabang sesinya dengan kunci bersama sebelum sesi, karena catatan aktivitasnya meminta kunci itu lewat FK (D-691; [04-booking/data](domains/04-booking/data.md#3-transaksi--locking) butir 8). Jalur yang membatalkan atau menandai sesi karena jadwal atau jam buka berubah mengunci sesi tanpa menunggu dan mengulang transaksinya (D-688; [03-schedule-sessions/data](domains/03-schedule-sessions/data.md#3-transaksi--locking)).
- Setiap perubahan yang memengaruhi kuota atau antrean menaikkan `appointment_sessions.queue_version` dalam transaksi yang sama. Perubahan yang menyentuh dua sesi (mis. pindah jadwal) mengunci kedua baris sesi dalam satu SELECT berurutan id menaik. Rincian: [04-booking/data](domains/04-booking/data.md#3-transaksi--locking).
- Pelanggaran kuota di dalam kunci dilempar sebagai `AppointmentCapacityExceeded` atau `ValidationException`; lihat [04-booking/backend](domains/04-booking/backend.md).
- Pembersihan dan penandaan massal oleh scheduler memakai pola yang sama per baris sesi atau pendaftaran, sehingga aman bila dua proses berjalan bersamaan.
- Kirim ulang WhatsApp mengunci sesi lalu pendaftaran sesuai [12-whatsapp-service/backend.md](domains/12-whatsapp-service/backend.md) §6.
- Aturan kunci dan isolasi per domain (urutan kunci, pasangan Action yang saling mengecualikan) ada di bagian "Transaksi & locking" `data.md` domain: [01](domains/01-auth-account/data.md), [02](domains/02-access-organization/data.md), [03](domains/03-schedule-sessions/data.md), [04](domains/04-booking/data.md#3-transaksi--locking), [05](domains/05-queue/data.md), [06](domains/06-clinical-records/data.md#3-transaksi--locking).

### Tabel `number_sequences`

Pembuat nomor urut berkunci untuk nomor yang harus unik, berurutan, dan tidak boleh dipakai ganda.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `key` | VARCHAR(50), primary key | Nama deret ditambah penanda periode. |
| `last_number` | INT UNSIGNED | Nomor terakhir yang dikeluarkan untuk deret itu. |
| `created_at`, `updated_at` | TIMESTAMP nullable | Dari `timestamps()`. |

Tanpa FK dan tanpa kolom lain. Migrasi: `2026_11_07_152834_create_number_sequences_table.php`.

Kunci deret yang dipakai:

| Pola kunci | Periode | Format nomor | Pemakai |
|---|---|---|---|
| `medical_record:{tahun}` | Tahun menurut zona klinik | `RM-YYYY-NNNNN` | Pembuatan pasien (`CreatePatient` lewat `GenerateMedicalRecordNumber`, juga `PatientFactory`), disimpan di `patients.medical_record_number`. Pemilik format dan aturan nomor rekam medis: [06-clinical-records/spec](domains/06-clinical-records/spec.md#413-nomor-rekam-medis-no-rm). |
| `appointment_reference:{YYYYMMDD}` | Tanggal menurut zona cabang sesi | `BK-YYYYMMDD-NNNN` | Pembuatan nomor referensi pendaftaran (`GenerateAppointmentReference`, juga `AppointmentFactory`). Pemilik format: [04-booking/spec](domains/04-booking/spec.md). |

Pola kerja `App\Actions\Numbering\ReserveNextNumber::handle(string $key): int`:

1. Wajib dipanggil di dalam transaksi. Pemanggilan di luar transaksi (`transactionLevel() === 0`) melempar `LogicException`.
2. Satu pernyataan upsert: baris dibuat dengan `last_number = 1` bila belum ada, atau `last_number` dinaikkan satu bila sudah ada. Pernyataan ini mengambil kunci eksklusif langsung.
3. Nomor dibaca ulang dengan `findOrFail($key)` dan dikembalikan.

Aturan:

- Jangan mengganti upsert ini dengan `insertOrIgnore` yang diikuti `lockForUpdate`; kombinasi itu menimbulkan deadlock saat dua transaksi memesan nomor pada kunci baru bersamaan.
- Upsert berjalan di dalam transaksi pemanggil: bila transaksi pemanggil dibatalkan, kenaikan nomornya ikut dibatalkan. Aturan bisnis nomor (format, unik, kapan dikeluarkan) dimiliki spec domain pemakai, bukan berkas ini.
- Kunci baru ditambahkan dengan pola `{nama}:{periode}`; periode dihitung dengan zona yang tertulis di tabel di atas, bukan zona server.

## 6. Keputusan & alasan

Format: `D-xx — alasan`. "Alasan tidak tertulis" berarti sumber keputusan tidak menyebut alasan.

- DL-04 — Enum PHP disimpan sebagai string, bukan `ENUM` MySQL, agar nilai baru tidak memerlukan `ALTER TABLE`.
- DL-15 — Nomor rekam medis dan nomor referensi pendaftaran memakai satu mekanisme `number_sequences` dan `ReserveNextNumber`, agar tidak ada duplikasi.
- D-55 — `ReserveNextNumber` punya satu method publik `handle(string $key): int`, memakai transaksi pemanggil dan menolak dipanggil tanpa transaksi dengan `LogicException`; alasan tidak tertulis.
- D-57 — Pemesanan nomor memakai satu upsert yang langsung mengambil kunci eksklusif, karena kombinasi `insertOrIgnore` dan `lockForUpdate` menimbulkan deadlock pada uji konkurensi.
- PRD §9.3 — Waktu disimpan dalam UTC dan data medis tidak pernah dihapus permanen; alasan tidak tertulis.
- D-473 — Hapus permanen hanya untuk data bukan medis (catatan aktivitas sesuai masa simpan per kelompok dan sesi login kedaluwarsa); alasan tidak tertulis.
- D-451 — Masa simpan catatan aktivitas ditetapkan per kelompok; aturan per kelompok ada di [keamanan §Kelompok dan masa simpan](04-security-privacy.md#kelompok-dan-masa-simpan).
- D-394 — Staging masih mengizinkan pengisian ulang database demo; alasan tidak tertulis. Perilaku staging lain: [07-environments](07-environments.md).
- D-443 — Aturan hapus FK ditulis per blok tabel di `data.md` domain; berkas ini hanya menyimpan aturan umum dan tautan.
- D-469 — Tiga sumber zona waktu ditulis, UTC ditetapkan langsung di `config/app.php`, dan indeks tabel ke domain pemilik ditambahkan; keputusan user agar tidak salah tafsir saat menambah cabang atau tabel.
- D-483 — Service WhatsApp memiliki database sendiri; skemanya tidak digabung ke database aplikasi.
- D-474 — Satu pemilik per topik: kolom tabel hanya di `data.md` domain, berkas ini hanya menunjuk pemilik.
- Pengecualian kepemilikan `number_sequences` — kolomnya disetujui tetap di berkas ini (disetujui pada penyusunan dokumentasi), karena tabel itu infrastruktur penomoran lintas domain tanpa pemilik tunggal; 04-booking dan 06 hanya menautkan.
- D-526 — Riwayat jadwal mundur dan jam mulai praktik sebenarnya dimiliki domain 03 dan hanya diindeks di sini, karena yang diminta user hanyalah pencatatan data tanpa pengolahan.
- D-544 — Riwayat jadwal mundur diindeks di sini sebagai data domain sesi, bukan catatan aktivitas, sehingga tidak ikut pembersihan otomatis; alasan: masa simpan bawaan akan menghapusnya sebelum terpakai untuk perkiraan.
- D-503 — Tabel jam buka cabang (rancangan fitur baru yang disetujui user) dimiliki domain 02-access-organization dan diindeks di sini; kolomnya hanya di `data.md` domain itu.
- D-508 — Tidak ada migrasi data lama pada tahap pengembangan; database diisi ulang dari migrasi dan seeder, karena belum ada data produksi.
- D-510 — Risiko sesi `database` pada permintaan paralel dicatat sebagai [OQ-111](09-open-items.md#oq-111) dan diukur dulu; data medis tidak terdampak.

## 7. Hal terbuka

- [OQ-10](09-open-items.md#oq-10) — Kebijakan retensi data nyata (lama simpan data pasien dan rekam medis): [09-open-items](09-open-items.md#oq).
- [OQ-111](09-open-items.md#oq-111) — Risiko sesi `database` pada permintaan paralel (dua permintaan bersamaan dari satu sesi dapat saling menimpa data sesi karena tidak ada kunci pada baca-ubah-tulis sesi; ukur frekuensinya dulu, lalu putuskan): [09-open-items](09-open-items.md#oq).
- Pekerjaan kode terpisah yang menyentuh berkas ini (tercatat di [09-open-items](09-open-items.md#pekerjaan-kode-terpisah)): pengisian ulang database development, testing, dan staging (PK-57) belum dilakukan dan menunggu izin user. Kepatuhan seeder data contoh dijelaskan di [Data jadwal dan sesi §5](domains/03-schedule-sessions/data.md#pengisian-ulang-dan-kepatuhan-seeder).
