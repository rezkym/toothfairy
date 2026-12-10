# 07-odontogram — data

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: tabel, kolom, aksi hapus FK, invarian, penguncian, dan seeder apa yang dimiliki domain odontogram. |
| Sumber kebenaran | `database/migrations/2026_11_12_013013_create_tooth_conditions_table.php`, `…_013014_create_odontogram_entries_table.php`, `2026_11_12_150000_add_superseded_at_to_odontogram_entries_table.php`, `2026_11_20_100000_create_periodontal_measurements_table.php`, `2026_11_20_120000_create_patient_dentition_preferences_table.php`; `app/Models/{ToothCondition,OdontogramEntry,PeriodontalMeasurement,PatientDentitionPreference}.php`; `database/seeders/ToothConditionSeeder.php`; `database/factories/{ToothCondition,OdontogramEntry,PeriodontalMeasurement}Factory.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) · [backend.md](backend.md) · [../06-clinical-records/data.md](../06-clinical-records/data.md) §1 Tabel milik domain (`visits`, catatan medis) · [../01-auth-account/data.md](../01-auth-account/data.md) §1 Tabel milik domain (`patients`) · [../../03-data-model.md](../../03-data-model.md) §Aturan DB umum |

## 1. Tabel milik domain

Empat tabel. Semua kunci asing memakai `restrictOnDelete`: baris induk (kunjungan, pasien, pengguna, kondisi) tidak bisa dihapus selama masih punya baris di tabel ini, dan tidak ada penghapusan berantai. Tidak ada kode aplikasi yang menghapus baris di keempat tabel ini (lihat §2).

### 1.1 `tooth_conditions` (katalog kondisi gigi)

Sumber: `…_013013_create_tooth_conditions_table.php:11–20`.

| Kolom | Tipe | Null | Default | Indeks / FK | Catatan |
|---|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | auto | PK | |
| `code` | string(40) | tidak | — | UNIQUE | Kode stabil. Dibuat server dari label saat tambah; tidak pernah diubah (lihat [backend.md](backend.md) §3). |
| `label` | string(100) | tidak | — | tanpa indeks | Keunikan dijaga aturan validasi aplikasi, bukan indeks (lihat §2.4). |
| `symbol` | string(10) | ya | — | — | Singkatan di grafik. Validasi aplikasi membatasi 4 karakter (`StoreToothConditionRequest.php:21`); kolom lebih lebar dari batas validasi. |
| `color` | string(20) | ya | — | — | Hanya `#RRGGBB` yang lolos validasi (`ToothCondition::COLOR_PATTERN`, `ToothCondition.php:17`); disimpan huruf besar (`CreateToothCondition.php:29`). |
| `sort_order` | unsigned smallint | tidak | 0 | — | Urutan tampil. Diisi server: maks + 1 saat tambah; tidak diubah dari antarmuka. |
| `is_active` | boolean | tidak | true | — | Nonaktif = tidak bisa dipilih untuk catatan baru; entri lama tetap tampil. |
| `created_at`, `updated_at` | timestamp | ya | — | — | |

Aksi hapus: tabel ini adalah induk; `odontogram_entries.tooth_condition_id` memakai `restrictOnDelete`, jadi kondisi yang sudah dipakai entri tidak bisa dihapus. Tidak ada route hapus.

### 1.2 `odontogram_entries` (entri odontogram per kunjungan)

Sumber: `…_013014_create_odontogram_entries_table.php:11–24` dan `…_150000_add_superseded_at_to_odontogram_entries_table.php:11–15`.

| Kolom | Tipe | Null | Default | Indeks / FK (aksi hapus) | Catatan |
|---|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | auto | PK | |
| `visit_id` | bigint unsigned | tidak | — | FK → `visits.id`, **restrict**; indeks `visit_id`; indeks gabungan `(visit_id, superseded_at)` | |
| `patient_id` | bigint unsigned | tidak | — | FK → `patients.id`, **restrict**; indeks gabungan `(patient_id, tooth_number)` | Disalin dari kunjungan saat simpan (`SaveOdontogram.php:53`). |
| `tooth_number` | unsigned tinyint | tidak | — | (lihat indeks `patient_id`) | Nomor FDI (§2.1). |
| `surface` | string(20) | ya | — | — | `null` = seluruh gigi. Nilai: kelima `ToothSurface` atau kelima `AdditionalToothSurface` ([spec.md](spec.md) §6). Cast `ToothSurfaceCast`. |
| `tooth_condition_id` | bigint unsigned | tidak | — | FK → `tooth_conditions.id`, **restrict** | |
| `note` | string(255) | ya | — | — | Catatan singkat per entri; kosong disimpan `null`. |
| `recorded_by_user_id` | bigint unsigned | tidak | — | FK → `users.id`, **restrict** | Pengguna yang menyimpan set ini (dokter atau asisten berdelegasi, atau dokter yang menyetujui permintaan perubahan). |
| `superseded_at` | datetime | ya | — | bagian indeks `(visit_id, superseded_at)` | `null` = aktif. Terisi = sudah diganti simpan berikutnya, tetap tersimpan sebagai riwayat. |
| `created_at`, `updated_at` | timestamp | ya | — | — | |

### 1.3 `periodontal_measurements` (ukuran periodontal per situs)

Sumber: `2026_11_20_100000_create_periodontal_measurements_table.php:11–29`.

| Kolom | Tipe | Null | Default | Indeks / FK (aksi hapus) | Catatan |
|---|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | auto | PK | |
| `visit_id` | bigint unsigned | tidak | — | FK → `visits.id`, **restrict**; indeks gabungan `(visit_id, superseded_at)` | |
| `patient_id` | bigint unsigned | tidak | — | FK → `patients.id`, **restrict**; indeks gabungan `(patient_id, tooth_number)` | |
| `tooth_number` | unsigned tinyint | tidak | — | — | Nomor FDI. |
| `site` | string(20) | tidak | — | — | Nilai `PeriodontalSite` ([spec.md](spec.md) §6). |
| `probing_depth_mm` | unsigned tinyint | ya | — | — | 0–12; **13** = pilihan ">12 mm"; `null` = belum diukur. |
| `recession_mm` | tinyint (bertanda) | ya | — | — | −5 sampai 12; `null` = belum diukur. |
| `bleeding`, `plaque`, `pus`, `tartar` | boolean | tidak | false | — | Penanda ya/tidak per situs. |
| `recorded_by_user_id` | bigint unsigned | tidak | — | FK → `users.id`, **restrict** | |
| `superseded_at` | datetime | ya | — | bagian indeks `(visit_id, superseded_at)` | `null` = aktif. |
| `created_at`, `updated_at` | timestamp | ya | — | — | |

### 1.4 `patient_dentition_preferences` (pilihan jenis gigi per pasien)

Sumber: `2026_11_20_120000_create_patient_dentition_preferences_table.php:11–17`.

| Kolom | Tipe | Null | Default | Indeks / FK (aksi hapus) | Catatan |
|---|---|---|---|---|---|
| `id` | bigint unsigned (PK) | tidak | auto | PK | |
| `patient_id` | bigint unsigned | tidak | — | **UNIQUE**; FK → `patients.id`, **restrict** | Satu baris per pasien. |
| `dentition` | string(10) | ya | — | — | `permanent` / `primary` / `mixed`; `null` = otomatis (pilihan manual dicabut). |
| `set_by_user_id` | bigint unsigned | tidak | — | FK → `users.id`, **restrict** | Penyetel terakhir; diperbarui pada setiap simpan, termasuk bila nilainya sama. |
| `created_at`, `updated_at` | timestamp | ya | — | — | |

### 1.5 Tabel milik domain lain yang dirujuk

| Tabel | Pemilik | Dipakai untuk |
|---|---|---|
| `visits` | [06-clinical-records](../06-clinical-records/data.md) | Kunjungan induk entri odontogram dan ukuran periodontal. |
| `medical_records`, `medical_record_visibilities`, `medical_edit_delegations`, `medical_change_requests` | [06-clinical-records](../06-clinical-records/data.md) | Visibilitas bagi pasien, hak edit asisten, dan permintaan perubahan odontogram. |
| `patients` | [01-auth-account](../01-auth-account/data.md) | Identitas pasien; tanggal lahir untuk saran jenis gigi. |
| `users` | [01-auth-account](../01-auth-account/data.md) / [02-access-organization](../02-access-organization/data.md) | Pencatat dan penyetel. |
| `activity_log` | [10-reports-audit](../10-reports-audit/data.md) | Jejak audit (kelompok log di [spec.md](spec.md) §4.8). |

## 2. Invarian

### 2.1 Nomor gigi dan permukaan
- `tooth_number` harus nomor FDI sah: 32 gigi permanen (11–18, 21–28, 31–38, 41–48) dan 20 gigi susu (51–55, 61–65, 71–75, 81–85) (`app/Support/FdiTooth.php:11–23,41–44`). Gigi depan = digit satuan ≤ 3 (`FdiTooth.php:52–55`).
- `surface` hanya nilai enum ([spec.md](spec.md) §6) atau `null`. Permukaan `class_four_mesial` dan `class_four_distal` hanya untuk gigi depan; simpan ditolak (422) untuk gigi belakang (`AdditionalToothSurface::appliesTo`, `AdditionalToothSurface.php:31–34`).
- Pasangan (`tooth_number`, `surface`) tidak boleh ganda dalam satu kiriman. Keunikan dijaga validasi (`OdontogramEntries::addEntryErrors`, `OdontogramEntries.php:46–74`), bukan indeks unik database.

### 2.2 Baris aktif dan riwayat
- Baris aktif = `superseded_at IS NULL`. Scope `active()` di `OdontogramEntry.php:35–38` dan `PeriodontalMeasurement.php:44–47` mengualifikasi kolom agar aman bersama join.
- Semua pembaca isi odontogram dan ukuran periodontal wajib lewat baris aktif. Relasi `Visit::odontogramEntries()` hanya memuat entri aktif (`app/Models/Visit.php:120–123`); `Visit::periodontalMeasurements()` hanya ukuran aktif, urut `tooth_number` lalu `id` (`Visit.php:126–129`).
- Simpan = ganti set: baris aktif lama diberi `superseded_at` dan `updated_at` = waktu simpan, lalu baris baru ditulis (`SaveOdontogram.php:50–55`; periodontal `SavePeriodontalTooth.php:35–46`). Tidak ada `DELETE` pada keempat tabel.
- Kiriman yang sama dengan set aktif (urutan diabaikan) tidak menulis apa pun dan tidak mengaudit (`SaveOdontogram.php:44–48`; `SavePeriodontalTooth.php:28–30`). Pengecualian: simpan jenis gigi selalu menulis dan mengaudit (§2.5).
- Set kosong (`[]`) sah: semua baris aktif ditandai diganti tanpa baris baru. Untuk periodontal, set kosong per gigi mengakhiri ukuran aktif gigi itu.
- Riwayat odontogram dan periodontal tidak dihapus oleh aplikasi dan tidak dibersihkan; data medis tidak pernah di-hard-delete.

### 2.3 Batas nilai periodontal
`probing_depth_mm` 0–12 atau 13 (">12 mm"); `recession_mm` −5 sampai 12 (`app/Support/PeriodontalMeasurements.php:15–24`). Tiap kiriman maksimal enam situs dan tiap situs hanya sekali (`distinct`) (`SavePeriodontalToothRequest.php:26–28`).

### 2.4 Keunikan label kondisi dan collation
- `tooth_conditions.code` dijaga indeks UNIQUE. `label` dijaga aturan `Rule::unique('tooth_conditions', 'label')` di `StoreToothConditionRequest.php:20` dan `UpdateToothConditionRequest.php:24` (mengabaikan baris sendiri), tanpa indeks unik di database.
- Perbandingan huruf besar/kecil ditentukan collation kolom, bukan kode. Kolom `label` tidak mendeklarasikan collation; yang berlaku adalah collation bawaan tabel/database. Konfigurasi koneksi MySQL memakai `DB_COLLATION` dengan bawaan `utf8mb4_unicode_ci` (`config/database.php:57,77`), yang tidak membedakan huruf besar/kecil. Aturan "label unik tanpa membedakan huruf besar/kecil" hanya benar bila collation tabel yang berlaku tidak peka huruf.
- Collation yang dibutuhkan: collation tidak peka huruf (mis. `utf8mb4_unicode_ci`) pada kolom `label`. Database dengan collation peka huruf akan menerima pasangan label yang ditolak pada skema bawaan.
- Pemeriksaan collation database tiap lingkungan (lokal, staging, produksi) ditulis di [07-environments.md](../../07-environments.md) §Lokal, §Docker staging dan §Produksi (sebelum data nyata). `[VERIFIKASI]` collation aktual pada setiap lingkungan belum dicek untuk dokumen ini.

### 2.5 Preferensi jenis gigi
- Satu baris per pasien (`patient_id` UNIQUE). `dentition = null` berarti otomatis.
- Setiap simpan jenis gigi menulis baris preferensi (membuat atau memperbarui `set_by_user_id`) dan satu catatan audit, termasuk saat nilai lama dan baru sama (`SetPatientDentition.php:29–35`). Pembaca audit tidak boleh menafsirkan tiap catatan sebagai perubahan nilai; bandingkan `old` dan `new`.
- Pilihan manual berlaku untuk semua kunjungan pasien itu (kunjungan berbeda berbagi satu baris).

### 2.6 Audit dan retensi
- Simpan odontogram: log `medical-records`, aksi `save_odontogram`, properti `old`, `new`, `method` (`direct`, `delegation` + `delegation_ids` + `giver_user_id`, atau `approval` + `change_request_id`) (`SaveOdontogram.php:56–58`).
- Simpan periodontal: log `medical-records`, aksi `save_periodontal` (`SavePeriodontalTooth.php:48–50`).
- Simpan jenis gigi: log `patients`, aksi `update_patient_dentition`, properti `old`, `new`, `visit_id` (`SetPatientDentition.php:33–35`).
- Kondisi gigi: log `tooth-conditions`, aksi `create_tooth_condition` dan `update_tooth_condition`, properti `code`, `before`, `after` (`CreateToothCondition.php:34–36`, `UpdateToothCondition.php:34–36`).
- Di tampilan audit, aksi `save_odontogram`, `save_periodontal`, dan `update_patient_dentition` bertanda terbatas (`restricted`): isi `old`/`new` tidak ditampilkan kepada pembaca yang tidak berhak, dan hanya properti info yang diizinkan yang tampil (`app/Http/Resources/AuditLogResource.php:50,56,57`); log `tooth-conditions` tampil dengan diff (`AuditLogResource.php:42`). Pembatasan tampilan dimiliki [10-reports-audit](../10-reports-audit/spec.md).
- Pembersihan audit lama tidak menghapus log `medical-records` dan `medical-files` (`app/Actions/Admin/CleanAuditLogs.php:16`); log `patients` ikut pembersihan umum.
- **Aturan yang disetujui:** riwayat perubahan jenis gigi disimpan di kelompok jejak medis yang tidak dibersihkan, termasuk penanganan jejak lama yang masih ada di kelompok biasa. **Keadaan kode sekarang:** aksi `update_patient_dentition` masih ditulis ke log `patients` (`SetPatientDentition.php:33`), yang tidak termasuk `RETAINED_LOG_NAMES` (`CleanAuditLogs.php:16`). Belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md). Aturan retensi dan kelompok log: [04-security-privacy.md](../../04-security-privacy.md) §Audit dan [10-reports-audit](../10-reports-audit/spec.md).

## 3. Transaksi & locking

| Operasi | Urutan kunci dalam `DB::transaction` | Sumber |
|---|---|---|
| Simpan odontogram | kunci baris `visits` (`lockForUpdate`) → otorisasi ulang `updateOdontogram` → untuk asisten, baca ulang delegasi berlaku dengan kunci (urut `id`) → ganti set → audit | `SaveOdontogram.php:22–31,68–81` |
| Simpan periodontal satu gigi | kunci `visits` → otorisasi ulang → bandingkan set aktif gigi itu → bila beda: tandai diganti, sisipkan, audit | `SavePeriodontalTooth.php:20–53` |
| Simpan jenis gigi | kunci `visits` → otorisasi ulang → kunci baris `patients` → untuk asisten, baca ulang delegasi → kunci baris preferensi (`firstOrNew`) → simpan → audit | `SetPatientDentition.php:19–36` |
| Tambah kondisi gigi | `lockForUpdate` pada `max(sort_order)` dan daftar `code` → buat → audit | `CreateToothCondition.php:22–39` |
| Ubah kondisi gigi | kunci baris kondisi → isi → bila tidak berubah: keluar tanpa tulis dan tanpa audit; bila berubah: simpan + audit | `UpdateToothCondition.php:20–39` |

- Urutan kunci seragam (kunjungan lebih dulu) mencegah deadlock antar jalur simpan langsung dan persetujuan permintaan perubahan ([../06-clinical-records/data.md](../06-clinical-records/data.md) §3 Transaksi & locking).
- Kunci baris `patients` pada jenis gigi membuat dua kunjungan berbeda milik pasien yang sama berbagi satu kunci, termasuk saat baris preferensi belum ada; hasilnya satu baris preferensi dan dua catatan audit berurutan.
- Gagal menulis audit membatalkan seluruh transaksi (perubahan dan audit satu transaksi).

## 4. ERD

Hanya kunci primer, kunci asing, dan kunci unik. Kolom lengkap ada di §1.

```mermaid
erDiagram
    VISITS ||--o{ ODONTOGRAM_ENTRIES : "visit_id (restrict)"
    PATIENTS ||--o{ ODONTOGRAM_ENTRIES : "patient_id (restrict)"
    TOOTH_CONDITIONS ||--o{ ODONTOGRAM_ENTRIES : "tooth_condition_id (restrict)"
    USERS ||--o{ ODONTOGRAM_ENTRIES : "recorded_by_user_id (restrict)"
    VISITS ||--o{ PERIODONTAL_MEASUREMENTS : "visit_id (restrict)"
    PATIENTS ||--o{ PERIODONTAL_MEASUREMENTS : "patient_id (restrict)"
    USERS ||--o{ PERIODONTAL_MEASUREMENTS : "recorded_by_user_id (restrict)"
    PATIENTS ||--o| PATIENT_DENTITION_PREFERENCES : "patient_id UNIQUE (restrict)"
    USERS ||--o{ PATIENT_DENTITION_PREFERENCES : "set_by_user_id (restrict)"

    TOOTH_CONDITIONS {
        bigint id PK
        string code UK
    }
    ODONTOGRAM_ENTRIES {
        bigint id PK
        bigint visit_id FK
        bigint patient_id FK
        bigint tooth_condition_id FK
        bigint recorded_by_user_id FK
    }
    PERIODONTAL_MEASUREMENTS {
        bigint id PK
        bigint visit_id FK
        bigint patient_id FK
        bigint recorded_by_user_id FK
    }
    PATIENT_DENTITION_PREFERENCES {
        bigint id PK
        bigint patient_id FK,UK
        bigint set_by_user_id FK
    }
```

Relasi lintas domain secara umum: [03-data-model.md](../../03-data-model.md) §ERD ringkas lintas domain.

## 5. Seeder/factory terkait

| Berkas | Isi | Catatan |
|---|---|---|
| `database/seeders/ToothConditionSeeder.php` | 15 kondisi bawaan (kode dan label di [spec.md](spec.md) §6.7), `symbol` dan `color` kosong, `sort_order` 0–14, `is_active` true. Idempoten: `firstOrCreate` per `code`, kondisi yang sudah ada (termasuk yang diubah klinik) tidak ditimpa (`ToothConditionSeeder.php:30–38`). | Dipanggil `DatabaseSeeder` (`database/seeders/DatabaseSeeder.php:17`) pada semua lingkungan, dan oleh `NearNowScheduleSeeder` (`NearNowScheduleSeeder.php:76`). Tes yang butuh kondisi memanggilnya sendiri ([tests.md](tests.md) §3). |
| `ToothConditionFactory` | `code` unik acak berawalan `condition_`, `label` fiktif, tanpa `symbol` dan `color`, `sort_order` 0, aktif. | Tidak menciptakan simbol atau warna rekaan. |
| `OdontogramEntryFactory` | Kunjungan, pasien kunjungan itu, nomor FDI acak, `surface` null, kondisi dan pencatat dibuat factory, `superseded_at` null. State `superseded(?DateTimeInterface $at)` mengisi `superseded_at`. | `OdontogramEntryFactory.php` |
| `PeriodontalMeasurementFactory` | Nomor gigi permanen acak, situs acak, nilai dalam batas, semua penanda false. State `superseded()`. | `PeriodontalMeasurementFactory.php` |
| Data demo (kunjungan Selesai) | Isi odontogram kunjungan demo disimpan lewat Action `SaveOdontogram` biasa, bukan penyisipan langsung; kasus gigi susu untuk anak di bawah 12 tahun. | Definisi tunggal seeder demo: [03-schedule-sessions/data.md](../03-schedule-sessions/data.md) §5 Seeder/factory terkait; tautan juga dari [06-clinical-records/data.md](../06-clinical-records/data.md) §5. Kode: `database/seeders/NearNow/NearNowAppointmentFlow.php`, `NearNowMedicalCases.php`. |
