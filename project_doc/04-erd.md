# 04 — ERD (Entity Relationship Diagram)

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026 |
| Penyelarasan | 24 Nov 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276] |
| Sumber | PRD §9.2 (konseptual), detail kolom di `05-backend-schema.md` |
| Aturan | Diagram ini **harus** sama dengan `05-backend-schema.md`. Jika berbeda, schema yang benar dan diagram diperbaiki. |

Tabel bawaan paket (`roles`, `permissions`, `notifications`, `sessions`, `jobs`, `cache`) tidak digambar agar diagram fokus pada domain. `activity_log` (paket) digambar hanya sebagai induk tabel penghubung audit `activity_log_branches` dan `activity_log_practices` (05 §3.9–§3.10). `media` digambar karena terhubung ke kunjungan. Kolom audit ke users bernama `<peran>_user_id` (mis. `created_by_user_id`, `approved_by_user_id`, `updated_by_user_id`) umumnya tidak digambar sebagai garis agar diagram ringkas; daftar lengkap per tabel ada di 05-backend-schema.md.

## 1. Akun, pasien, organisasi

```mermaid
erDiagram
    USERS ||--o{ PATIENTS : "mengelola (akun keluarga)"
    USERS ||--o| DOCTORS : "profil dokter"
    USERS ||--o{ CONSENTS : menyetujui
    CONSENT_TEXTS ||--o{ CONSENTS : "versi disetujui"
    CLINICS ||--o{ BRANCHES : memiliki
    DOCTORS ||--o{ DOCTOR_BRANCHES : "praktik di"
    BRANCHES ||--o{ DOCTOR_BRANCHES : "ditempati"
    DOCTORS ||--o{ DOCTOR_ASSISTANT_INVITES : membuat
    BRANCHES ||--o{ DOCTOR_ASSISTANT_INVITES : "untuk cabang"
    DOCTORS ||--o{ DOCTOR_ASSISTANT_ASSIGNMENTS : "punya asisten"
    USERS ||--o{ DOCTOR_ASSISTANT_ASSIGNMENTS : "sebagai asisten"
    BRANCHES ||--o{ DOCTOR_ASSISTANT_ASSIGNMENTS : konteks
    DOCTOR_ASSISTANT_INVITES |o--o{ DOCTOR_ASSISTANT_ASSIGNMENTS : "dipakai oleh"
    USERS ||--o{ ADMIN_BRANCHES : "admin cabang"
    BRANCHES ||--o{ ADMIN_BRANCHES : "dikelola admin"
    ACTIVITY_LOG ||--o{ ACTIVITY_LOG_BRANCHES : "dipetakan ke cabang"
    BRANCHES ||--o{ ACTIVITY_LOG_BRANCHES : "audit cabang"
    ACTIVITY_LOG ||--o{ ACTIVITY_LOG_PRACTICES : "dipetakan ke praktik"
    DOCTORS ||--o{ ACTIVITY_LOG_PRACTICES : "audit praktik dokter"
    BRANCHES |o--o{ ACTIVITY_LOG_PRACTICES : "audit praktik cabang"
    USERS ||--o{ OTP_CHALLENGES : "minta OTP"
    OTP_CHALLENGES ||--o{ WHATSAPP_DELIVERY_ATTEMPTS : "percobaan kirim"
    USERS ||--o{ MANUAL_PASSWORD_RESETS : "akun direset"
    USERS ||--o{ MANUAL_PASSWORD_RESETS : "dibuat oleh (issued_by)"

    USERS {
        bigint id PK
        string name
        string phone UK
        string password
        boolean must_change_password
        string account_status
    }
    MANUAL_PASSWORD_RESETS {
        bigint id PK
        bigint user_id FK
        bigint issued_by_user_id FK
        char code_hash "SHA-256"
        datetime expires_at
        tinyint attempt_count
        datetime used_at "nullable"
        datetime revoked_at "nullable"
    }
    PATIENTS {
        bigint id PK
        bigint account_user_id FK "nullable"
        string medical_record_number UK
        string name
        string phone "nullable"
        string relationship_to_account "nullable"
    }
    DOCTORS {
        bigint id PK
        bigint user_id FK,UK
        string display_name
        smallint late_after_minutes "nullable"
        boolean is_active
    }
    DOCTOR_ASSISTANT_ASSIGNMENTS {
        bigint id PK
        bigint doctor_id FK
        bigint assistant_user_id FK
        bigint branch_id FK
        string status
        datetime configured_at "nullable"
    }
    ADMIN_BRANCHES {
        bigint id PK
        bigint admin_user_id FK "unik bersama branch_id"
        bigint branch_id FK
    }
    ACTIVITY_LOG {
        bigint id PK
    }
    ACTIVITY_LOG_BRANCHES {
        bigint id PK
        bigint activity_log_id FK "cascade"
        bigint branch_id FK
    }
    ACTIVITY_LOG_PRACTICES {
        bigint id PK
        bigint activity_log_id FK "cascade"
        bigint doctor_id FK
        bigint branch_id FK "nullable = semua cabang dokter"
    }
    NUMBER_SEQUENCES {
        string key PK
        int last_number
    }
    SYSTEM_SETTINGS {
        string key PK
        json value
        bigint updated_by_user_id FK "nullable"
    }
    CONSENT_TEXTS {
        bigint id PK
        string consent_type
        int version
        boolean is_active
    }
    CONSENTS {
        bigint id PK
        bigint user_id FK
        bigint consent_text_id FK
        datetime accepted_at
    }
```

## 2. Jadwal, pendaftaran, antrean

```mermaid
erDiagram
    DOCTORS ||--o{ PRACTICE_SCHEDULES : memiliki
    BRANCHES ||--o{ PRACTICE_SCHEDULES : lokasi
    DOCTORS ||--o{ SCHEDULE_EXCEPTIONS : libur
    BRANCHES ||--o{ SCHEDULE_EXCEPTIONS : lokasi
    PRACTICE_SCHEDULES |o--o{ APPOINTMENT_SESSIONS : membangkitkan
    DOCTORS ||--o{ APPOINTMENT_SESSIONS : praktik
    BRANCHES ||--o{ APPOINTMENT_SESSIONS : lokasi
    APPOINTMENT_SESSIONS ||--o{ APPOINTMENTS : menampung
    PATIENTS ||--o{ APPOINTMENTS : didaftarkan
    APPOINTMENTS |o--o{ APPOINTMENTS : "reschedule dari"
    APPOINTMENTS ||--o{ APPOINTMENT_EVENTS : riwayat
    APPOINTMENT_SESSIONS |o--o| APPOINTMENTS : "sedang dilayani"

    PRACTICE_SCHEDULES {
        bigint id PK
        bigint doctor_id FK
        bigint branch_id FK
        tinyint day_of_week
        time start_time
        time end_time
        smallint session_duration_minutes
        smallint default_capacity
    }
    APPOINTMENT_SESSIONS {
        bigint id PK
        bigint doctor_id FK
        bigint branch_id FK
        bigint practice_schedule_id FK "nullable"
        datetime starts_at
        datetime ends_at
        smallint capacity
        string state
        bigint current_appointment_id FK "nullable"
        int queue_version
    }
    APPOINTMENTS {
        bigint id PK
        string reference_number UK
        bigint patient_id FK
        bigint appointment_session_id FK
        string source
        string status
        datetime approved_at "nullable"
        smallint queue_number "nullable"
        smallint sort_order "nullable"
        bigint rescheduled_from_appointment_id FK "nullable"
    }
    APPOINTMENT_EVENTS {
        bigint id PK
        bigint appointment_id FK
        string event_type
        string from_status
        string to_status
        bigint actor_user_id FK "nullable = sistem"
        datetime occurred_at
    }
```

## 3. Klinis

```mermaid
erDiagram
    APPOINTMENTS ||--o| VISITS : menghasilkan
    PATIENTS ||--o{ VISITS : riwayat
    DOCTORS ||--o{ VISITS : menangani
    VISITS ||--o| MEDICAL_RECORDS : dicatat
    MEDICAL_RECORDS ||--o{ MEDICAL_RECORD_VISIBILITIES : "atur tampil"
    MEDICAL_RECORDS ||--o{ MEDICAL_CHANGE_REQUESTS : "usulan asisten"
    BRANCHES ||--o{ VISITS : "tempat kunjungan"
    DOCTORS ||--o{ MEDICAL_EDIT_DELEGATIONS : memberi
    USERS ||--o{ MEDICAL_EDIT_DELEGATIONS : "asisten penerima"
    BRANCHES ||--o{ MEDICAL_EDIT_DELEGATIONS : "berlaku di cabang"
    DOCTORS ||--o{ MEDICAL_EDIT_DELEGATION_REQUESTS : "diminta"
    USERS ||--o{ MEDICAL_EDIT_DELEGATION_REQUESTS : "asisten pengaju / dokter peninjau"
    BRANCHES ||--o{ MEDICAL_EDIT_DELEGATION_REQUESTS : "cabang assignment"
    MEDICAL_EDIT_DELEGATION_REQUESTS |o--o| MEDICAL_EDIT_DELEGATIONS : "membentuk (disetujui)"
    VISITS ||--o{ ODONTOGRAM_ENTRIES : odontogram
    PATIENTS ||--o{ ODONTOGRAM_ENTRIES : "kondisi gigi"
    TOOTH_CONDITIONS ||--o{ ODONTOGRAM_ENTRIES : kondisi
    VISITS ||--o{ PERIODONTAL_MEASUREMENTS : "ukuran periodontal"
    PATIENTS ||--o{ PERIODONTAL_MEASUREMENTS : "ukuran per pasien"
    USERS ||--o{ PERIODONTAL_MEASUREMENTS : "pencatat"
    PATIENTS ||--o| PATIENT_DENTITION_PREFERENCES : "jenis gigi pilihan"
    USERS ||--o{ PATIENT_DENTITION_PREFERENCES : "penyimpan"
    VISITS ||--o{ FOLLOW_UPS : "tindak lanjut"
    PATIENTS ||--o{ FOLLOW_UPS : kontrol
    DOCTORS ||--o{ FOLLOW_UPS : "dokter pemberi saran"
    VISITS ||--o{ MEDIA : "lampiran (polimorfik)"

    VISITS {
        bigint id PK
        bigint appointment_id FK,UK
        bigint patient_id FK
        bigint doctor_id FK
        bigint branch_id FK
        datetime started_at
        datetime finished_at "nullable"
    }
    MEDICAL_RECORDS {
        bigint id PK
        bigint visit_id FK,UK
        text summary
        text recommendation
        text internal_note
        int version
    }
    ODONTOGRAM_ENTRIES {
        bigint id PK
        bigint visit_id FK
        bigint patient_id FK
        tinyint tooth_number
        string surface "nullable"
        bigint tooth_condition_id FK
        datetime superseded_at "nullable; null = aktif [D-179]"
    }
    PERIODONTAL_MEASUREMENTS {
        bigint id PK
        bigint visit_id FK
        bigint patient_id FK
        tinyint tooth_number
        string site "PeriodontalSite"
        tinyint probing_depth_mm "nullable; 13 = lebih dari 12"
        tinyint recession_mm "nullable; bertanda"
        boolean bleeding
        boolean plaque
        boolean pus
        boolean tartar
        bigint recorded_by_user_id FK
        datetime superseded_at "nullable; null = aktif [D-253]"
    }
    PATIENT_DENTITION_PREFERENCES {
        bigint id PK
        bigint patient_id FK,UK
        string dentition "nullable; Dentition"
        bigint set_by_user_id FK
    }
    MEDICAL_EDIT_DELEGATIONS {
        bigint id PK
        bigint doctor_id FK
        bigint assistant_user_id FK
        bigint branch_id FK
        json allowed_fields "tanpa internal_note"
        boolean can_manage_visibility
        datetime valid_until "wajib (D-38)"
        string status
    }
    MEDICAL_EDIT_DELEGATION_REQUESTS {
        bigint id PK
        bigint doctor_id FK
        bigint assistant_user_id FK
        bigint branch_id FK
        json requested_fields "tanpa internal_note"
        boolean can_manage_visibility
        text reason
        string status
        bigint reviewed_by_user_id FK "nullable"
        bigint medical_edit_delegation_id FK "nullable"
    }
    MEDICAL_CHANGE_REQUESTS {
        bigint id PK
        bigint medical_record_id FK
        int base_version
        json proposed_values
        string status
    }
    FOLLOW_UPS {
        bigint id PK
        bigint visit_id FK
        bigint patient_id FK
        bigint doctor_id FK
        date due_on "nullable"
        string status
    }
```

## 4. Penjelasan relasi kunci

| Relasi | Kardinalitas | Aturan penting | Sumber |
|---|---|---|---|
| `users` → `patients` | 1 : 0..N | Akun keluarga. Pasien offline punya `account_user_id = null`. Pindah akun = ubah `account_user_id`; No. RM & riwayat ikut karena semua data klinis menempel ke `patient_id`, bukan ke akun | PRD Q48, Q62 |
| `users` → `doctors` | 1 : 0..1 | User ber-role `doctor` punya tepat satu profil dokter | PRD §4.1 |
| `doctors` ↔ `branches` | N : M via `doctor_branches` | Unique `(doctor_id, branch_id)`; aktif/nonaktif per pasangan | Schema §3.5, D-74 |
| `doctors` ↔ `users` (asisten) | N : M via `doctor_assistant_assignments` | Per cabang; unique `(doctor, assistant, branch)` | PRD Q37, ACCESS-04 |
| `users` (role admin) ↔ `branches` | N : M via `admin_branches` | Unique `(admin_user_id, branch_id)`; tanpa `is_active`; hanya akun ber-role `admin` | Schema §3.8; D-242, D-244 |
| `activity_log` ↔ `branches` | N : M via `activity_log_branches` | Unique `(activity_log_id, branch_id)`; baris ikut terhapus lewat FK cascade saat `activity_log` dihapus; log `medical-*` tidak diberi baris | Schema §3.9; D-244 |
| `activity_log` ↔ `doctors` × `branches` | N : M via `activity_log_practices` | `branch_id` NULL = semua cabang dokter (UNIQUE tidak mencegah duplikat saat NULL); baris ikut terhapus lewat FK cascade | Schema §3.10; D-250 |
| `practice_schedules` → `appointment_sessions` | 1 : N (opsional) | Sesi manual tidak punya jadwal induk | PRD SCHED-05, DL-12 |
| `appointment_sessions` → `appointments` | 1 : N | Jumlah appointment yang memakai kuota ≤ `capacity` | PRD BR-03 |
| `patients` → `appointments` | 1 : N | Maksimal satu appointment aktif per `(patient, session)` | PRD BR-01 |
| `appointments` → `visits` | 1 : 0..1 | Visit dibuat saat status `in_service` | PRD MED-01 |
| `visits` → `medical_records` | 1 : 0..1 | Dibuat saat dokter pertama kali menyimpan catatan | PRD MED-01 |
| `visits` → `odontogram_entries` | 1 : N | Odontogram melekat pada kunjungan | PRD ODONTO-04 |
| `visits` → `periodontal_measurements` | 1 : N | Enam situs per gigi per kunjungan; baris yang diganti ditandai `superseded_at`, tidak dihapus; semua FK `restrictOnDelete`. `patient_id` disalin dari kunjungan | D-253; schema §4.8.7a |
| `patients` → `periodontal_measurements` | 1 : N | Untuk membaca ukuran satu pasien lintas kunjungan; indeks `(patient_id, tooth_number)` | D-253 |
| `users` → `periodontal_measurements` | 1 : N | Pencatat (`recorded_by_user_id`) | D-253 |
| `patients` → `patient_dentition_preferences` | 1 : 0..1 | Jenis gigi pilihan dokter; unique `patient_id`; `dentition = null` = kembali ke saran otomatis dari umur | D-253, D-258; schema §4.8.7b |
| `users` → `patient_dentition_preferences` | 1 : N | Penyimpan terakhir (`set_by_user_id`) | D-253 |
| `users` → `manual_password_resets` | 1 : 0..N | Kode reset manual; kode baru membatalkan kode lama yang belum dipakai | D-24, D-36 |
| `medical_edit_delegation_requests` → `medical_edit_delegations` | 0..1 : 0..1 | Permintaan yang disetujui membentuk tepat satu delegasi dengan isi persis permintaan (dijaga aplikasi: permintaan hanya dapat ditinjau sekali di dalam transaksi terkunci; kolom medical_edit_delegation_id tidak unique di database, 05 §4.8.4a) | D-32 |
| `appointment_sessions.current_appointment_id` | 0..1 | Menunjuk appointment `in_service`; FK sirkular (lihat schema §4.11) | DL-10 |

Kontrak model MT-T2.1-01 [D-74]: `User::doctor(): HasOne`, `Doctor::user(): BelongsTo`; `Doctor::branches()` dan `Branch::doctors(): BelongsToMany` melalui tabel `doctor_branches`, memuat pivot `id`, `is_active`, `created_at`, `updated_at` tanpa menyaring praktik nonaktif. `DoctorBranch` adalah model biasa dengan relasi `doctor()` dan `branch(): BelongsTo` serta cast boolean `is_active`. Relasi many-to-many memakai `withTimestamps()` agar waktu pivot terisi saat pasangan dibuat melalui relasi. Rujukan: [relasi many-to-many Laravel 13](https://laravel.com/docs/13.x/eloquent-relationships#retrieving-intermediate-table-columns).
