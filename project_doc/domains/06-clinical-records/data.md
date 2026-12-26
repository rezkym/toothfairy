# 06 Rekam medis — data

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: tabel, kolom, indeks, relasi (beserta aksi hapus), invarian, urutan penguncian, dan seeder/factory milik domain rekam medis. |
| Sumber kebenaran | `database/migrations/2026_11_11_090000_create_visits_table.php`, `2026_11_12_013010`, `013011`, `013012`, `013015` (rekam medis, visibilitas, permintaan perubahan, tindak lanjut), `2026_11_08_063002_create_medical_edit_delegations_table.php`, `2026_11_12_130000_create_medical_edit_delegation_requests_table.php`, `2026_11_07_112312_create_media_table.php`, `2026_12_24_200000_create_treatments_table.php`, `2026_12_24_400000_create_medical_record_treatments_table.php`, `2026_12_24_100000_add_odontogram_version_to_visits_table.php`, `2026_12_24_100100_add_version_to_follow_ups_table.php`, `app/Models/Treatment.php`, `app/Models/{Visit,MedicalRecord,MedicalRecordTreatment,MedicalRecordVisibility,MedicalChangeRequest,MedicalEditDelegation,MedicalEditDelegationRequest,FollowUp}.php`, `database/factories/`, `database/seeders/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) · [spec-bank-tindakan.md](spec-bank-tindakan.md) · [backend.md](backend.md) · [tests.md](tests.md) · [../07-odontogram/data.md](../07-odontogram/data.md) · [../01-auth-account/data.md](../01-auth-account/data.md) · [../05-queue/data.md](../05-queue/data.md) · [../02-access-organization/data.md](../02-access-organization/data.md) · [../../03-data-model.md](../../03-data-model.md) |

Aturan umum DB (tipe waktu, enum sebagai string, `restrictOnDelete`) ada di [03-data-model](../../03-data-model.md#1-aturan-db-umum). File ini hanya memuat yang khusus domain rekam medis.

## 1. Tabel milik domain

Semua kolom waktu bertipe `datetime` (UTC), kecuali `created_at`, `updated_at`, dan `medical_record_treatments.superseded_at` yang bertipe `timestamp`. Semua FK tabel di bawah memakai `restrictOnDelete`: baris induk tidak dapat dihapus selama masih punya baris anak. Tidak ada FK `cascade` atau `nullOnDelete` di domain ini. Selain migrasi pembuatnya, hanya dua migrasi yang mengubah tabel-tabel ini: `2026_12_24_100000_add_odontogram_version_to_visits_table.php` (`visits.odontogram_version`) dan `2026_12_24_100100_add_version_to_follow_ups_table.php` (`follow_ups.version`).

### 1.1 `visits`

Satu kunjungan lahir dari satu pendaftaran (pembuatannya milik [05-queue](../05-queue/spec.md)).

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned PK | tidak | | |
| `appointment_id` | bigint unsigned | tidak | | unik |
| `patient_id` | bigint unsigned | tidak | | |
| `doctor_id` | bigint unsigned | tidak | | dokter pemilik kunjungan |
| `branch_id` | bigint unsigned | tidak | | |
| `started_at` | datetime | tidak | | UTC; diisi saat pasien dipanggil |
| `finished_at` | datetime | ya | `null` | UTC; kosong berarti sedang berlangsung |
| `odontogram_version` | int unsigned | tidak | 0 | versi odontogram kunjungan untuk cek versi ([07](../07-odontogram/spec.md#411-simpanan-yang-tertimpa-penguncian-versi)) |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks: unik `appointment_id`; `(patient_id, started_at)`; `(doctor_id, started_at)`.

| FK | Ke | Aksi hapus |
|---|---|---|
| `appointment_id` | `appointments.id` | `restrictOnDelete` |
| `patient_id` | `patients.id` | `restrictOnDelete` |
| `doctor_id` | `doctors.id` | `restrictOnDelete` |
| `branch_id` | `branches.id` | `restrictOnDelete` |

Model `Visit` mengimplementasikan `HasMedia` (koleksi `medical_files`, disk `medical`; lihat §1.8) dan punya relasi `appointment`, `patient`, `doctor`, `branch`, `odontogramEntries()` (hanya entri aktif) dan `periodontalMeasurements()` (hanya yang aktif); dua relasi terakhir dan `periodontalToothVersions()` milik [07](../07-odontogram/data.md).

### 1.2 `medical_records`

Catatan medis satu kunjungan.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned PK | tidak | | |
| `visit_id` | bigint unsigned | tidak | | unik |
| `complaint`, `findings`, `diagnosis`, `treatment`, `medication`, `summary`, `recommendation`, `internal_note` | text | ya | `null` | delapan field teks bebas, tanpa batas panjang bisnis |
| `version` | unsigned int | tidak | `1` | naik satu per perubahan nyata; dasar cek versi simpanan klinis ([spec.md §4.18](spec.md#418-cek-versi-pada-simpanan-klinis)) |
| `updated_by_user_id` | bigint unsigned | ya | `null` | penyimpan terakhir |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks: unik `visit_id`. Tanggal dan saran kontrol tidak ada di tabel ini; keduanya di `follow_ups` (§1.7).

| FK | Ke | Aksi hapus |
|---|---|---|
| `visit_id` | `visits.id` | `restrictOnDelete` |
| `updated_by_user_id` | `users.id` | `restrictOnDelete` |

### 1.3 `medical_record_visibilities`

Penimpa visibilitas per bagian catatan ke pasien. Tanpa baris, berlaku nilai bawaan enum (§2).

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned PK | tidak | | |
| `medical_record_id` | bigint unsigned | tidak | | |
| `field_key` | varchar(30) | tidak | | nilai `MedicalRecordField` selain `internal_note` |
| `is_visible_to_patient` | boolean | tidak | | |
| `changed_by_user_id` | bigint unsigned | tidak | | pengubah terakhir |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks: unik `(medical_record_id, field_key)`.

| FK | Ke | Aksi hapus |
|---|---|---|
| `medical_record_id` | `medical_records.id` | `restrictOnDelete` |
| `changed_by_user_id` | `users.id` | `restrictOnDelete` |

### 1.4 `medical_change_requests`

Usulan perubahan catatan oleh asisten.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned PK | tidak | | |
| `medical_record_id` | bigint unsigned | tidak | | |
| `requested_by_user_id` | bigint unsigned | tidak | | pengaju (asisten) |
| `reviewed_by_user_id` | bigint unsigned | ya | `null` | |
| `base_version` | unsigned int | tidak | | `medical_records.version` saat diajukan |
| `before_values` | json | tidak | | nilai catatan saat diajukan, hanya field yang diusulkan; kunci `odontogram` berisi snapshot entri kunjungan, kunci `treatment_choices` pilihan tindakan yang berlaku (`treatment_id`, `treatment_name`) |
| `proposed_values` | json | tidak | | nilai usulan; kunci `odontogram` berisi daftar entri pengganti, kunci `treatment_choices` daftar pilihan pengganti dengan salinan nama |
| `reason` | text | tidak | | alasan pengaju |
| `status` | varchar(20) | tidak | `pending` | nilai `ChangeRequestStatus` |
| `review_note` | text | ya | `null` | wajib saat ditolak |
| `reviewed_at` | datetime | ya | `null` | |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks: `(medical_record_id, status)`. Tidak ada keunikan: beberapa permintaan `pending` untuk satu catatan diperbolehkan.

| FK | Ke | Aksi hapus |
|---|---|---|
| `medical_record_id` | `medical_records.id` | `restrictOnDelete` |
| `requested_by_user_id` | `users.id` | `restrictOnDelete` |
| `reviewed_by_user_id` | `users.id` | `restrictOnDelete` |

### 1.5 `medical_edit_delegations`

Izin edit dokter kepada asisten.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned PK | tidak | | |
| `doctor_id` | bigint unsigned | tidak | | dokter pemberi |
| `assistant_user_id` | bigint unsigned | tidak | | asisten penerima |
| `branch_id` | bigint unsigned | tidak | | |
| `allowed_fields` | json | tidak | | daftar nilai `MedicalRecordField` tanpa `internal_note`; boleh `[]` hanya bila `can_manage_visibility` benar |
| `can_manage_visibility` | boolean | tidak | `false` | izin mengatur visibilitas catatan |
| `valid_until` | datetime | tidak | | wajib; UTC |
| `status` | varchar(20) | tidak | `active` | nilai `DelegationStatus` |
| `revoked_at` | datetime | ya | `null` | diisi saat dicabut |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks: `(assistant_user_id, doctor_id, status)` bernama `medical_edit_delegations_assistant_doctor_status_index`.

| FK | Ke | Aksi hapus |
|---|---|---|
| `doctor_id` | `doctors.id` | `restrictOnDelete` |
| `assistant_user_id` | `users.id` | `restrictOnDelete` |
| `branch_id` | `branches.id` | `restrictOnDelete` |

Batas `valid_until`: paling lama 30 hari dari `created_at` ([spec.md §4.7](spec.md#47-delegasi-edit-medis)). Batas itu dijaga `GrantMedicalEditDelegationRequest` (bukan kendala basis data).

Pencabutan penugasan asisten (aksi `RevokeAssignment`, milik [02](../02-access-organization/spec.md)) mengubah status delegasi aktif pada pasangan itu menjadi `revoked` dalam transaksi yang sama; baris tidak dihapus.

### 1.6 `medical_edit_delegation_requests`

Permintaan asisten kepada dokter untuk mendapat delegasi.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned PK | tidak | | |
| `doctor_id` | bigint unsigned | tidak | | dokter yang diminta |
| `assistant_user_id` | bigint unsigned | tidak | | pengaju |
| `branch_id` | bigint unsigned | tidak | | |
| `requested_fields` | json | tidak | | aturan isi sama dengan `allowed_fields` |
| `requested_valid_until` | datetime | tidak | | wajib; UTC |
| `can_manage_visibility` | boolean | tidak | `false` | |
| `reason` | text | tidak | | alasan pengaju |
| `status` | varchar(20) | tidak | `pending` | nilai `DelegationRequestStatus` |
| `reviewed_by_user_id` | bigint unsigned | ya | `null` | |
| `review_note` | text | ya | `null` | wajib saat ditolak |
| `reviewed_at` | datetime | ya | `null` | |
| `medical_edit_delegation_id` | bigint unsigned | ya | `null` | delegasi yang terbentuk saat disetujui |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks: `(doctor_id, status)` bernama `medical_delegation_requests_doctor_status_index`; `(assistant_user_id, status)` bernama `medical_delegation_requests_assistant_status_index`. Nama FK `medical_edit_delegation_id` dipendekkan menjadi `medical_delegation_requests_delegation_foreign` (batas panjang nama MySQL). Tidak ada keunikan di basis data: dua baris `pending` untuk (asisten, dokter, cabang) yang sama dapat ada. Aturan yang diputuskan menolak permintaan baru bila masih ada yang `pending` untuk tiga kolom itu ([spec.md §4.8](spec.md#48-permintaan-delegasi-asisten)); batas `requested_valid_until`: paling lama 30 hari dari `created_at`. Aplikasi belum mengikuti kedua aturan ini; pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).

| FK | Ke | Aksi hapus |
|---|---|---|
| `doctor_id` | `doctors.id` | `restrictOnDelete` |
| `assistant_user_id` | `users.id` | `restrictOnDelete` |
| `branch_id` | `branches.id` | `restrictOnDelete` |
| `reviewed_by_user_id` | `users.id` | `restrictOnDelete` |
| `medical_edit_delegation_id` | `medical_edit_delegations.id` | `restrictOnDelete` |

### 1.7 `follow_ups`

Kontrol/tindak lanjut.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned PK | tidak | | |
| `patient_id` | bigint unsigned | tidak | | disalin dari kunjungan |
| `visit_id` | bigint unsigned | tidak | | tidak unik: banyak tindak lanjut per kunjungan |
| `doctor_id` | bigint unsigned | tidak | | disalin dari kunjungan |
| `due_on` | date | ya | `null` | tanggal kontrol |
| `note` | text | ya | `null` | saran kontrol |
| `status` | varchar(20) | tidak | `scheduled` | nilai `FollowUpStatus` |
| `created_by_user_id` | bigint unsigned | tidak | | pembuat (dokter pemilik) |
| `version` | int unsigned | tidak | 1 | naik satu tiap perubahan isi atau status ([spec.md §4.18](spec.md#418-cek-versi-pada-simpanan-klinis)) |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks: `(patient_id, status, due_on)`.

| FK | Ke | Aksi hapus |
|---|---|---|
| `patient_id` | `patients.id` | `restrictOnDelete` |
| `visit_id` | `visits.id` | `restrictOnDelete` |
| `doctor_id` | `doctors.id` | `restrictOnDelete` |
| `created_by_user_id` | `users.id` | `restrictOnDelete` |

### 1.8 Lampiran medis (`media`, milik paket Spatie Media Library)

Lampiran tidak punya tabel sendiri; memakai tabel `media` bawaan paket (`2026_11_07_112312_create_media_table.php`).

- Pemilik polimorfik: `model_type` = kelas `Visit`, `model_id` = `visits.id`. Tabel `media` tidak punya FK ke `visits` (kolom morf biasa, indeks `model_type, model_id`).
- Koleksi `collection_name = medical_files`, disk `medical` (`config/filesystems.php`: driver `local`, akar `storage/app/private/medical`, `visibility = private`, `serve = false`, `throw = true`). Tidak ada URL publik dan tidak ditautkan lewat `storage:link`.
- Kolom yang dipakai domain: `name` (nama asli tersanitasi, tanpa ekstensi), `file_name` (40 karakter acak + ekstensi dari isi file), `mime_type`, `size` (byte), `created_at`, `custom_properties`.
- `custom_properties` memuat `uploaded_by_user_id` (int) dan `visible_to_patient` (boolean; `false` saat diunggah). Visibilitas lampiran hanya satu kolom ini; tidak ada tabel visibilitas lampiran.
- Lampiran tidak pernah dihapus oleh aplikasi; tidak ada route hapus.

### 1.9 Kolom milik domain lain yang dipakai

| Kolom / tabel | Pemilik | Catatan |
|---|---|---|
| `patients.medical_record_number` | [01-auth-account](../01-auth-account/data.md) | `varchar(20)`, unik; format `RM-YYYY-NNNNN`; diisi `CreatePatient` (§3) |
| `number_sequences` | [03-data-model](../../03-data-model.md#5-transaksi--locking) (kolom dan pengecualian kepemilikan ditulis di sana) | kunci domain ini: `medical_record:{tahun}` |
| `odontogram_entries`, `periodontal_measurements`, `patient_dentition_preferences` | [07-odontogram](../07-odontogram/data.md) | aksi hapus FK-nya ditulis di data.md 07 |
| `activity_log` | [10-reports-audit](../10-reports-audit/data.md) | kelompok dan aksi audit domain ini: [spec.md §4.14](spec.md#414-audit-dan-jejak-medis) |

### 1.10 `medical_record_treatments`

Tindakan dari [bank](#6-bank-tindakan) yang dipilih pada catatan medis. Satu baris per pilihan; baris yang dilepas tetap ada.

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | bigint unsigned PK | tidak | | urutan pilihan |
| `medical_record_id` | bigint unsigned | tidak | | |
| `treatment_id` | bigint unsigned | tidak | | |
| `treatment_name` | `varchar(100)` | tidak | | salinan nama tindakan saat dipilih |
| `recorded_by_user_id` | bigint unsigned | tidak | | penyimpan pilihan |
| `superseded_at` | timestamp | ya | `null` | kosong = masih dipilih; terisi = sudah dilepas |
| `created_at`, `updated_at` | timestamp | ya | | |

Indeks: `(medical_record_id, superseded_at)`, di luar indeks bawaan FK. Tanpa indeks unik: ketunggalan pilihan berlaku dijaga kunci kunjungan (§3).

| FK | Ke | Aksi hapus |
|---|---|---|
| `medical_record_id` | `medical_records.id` | `restrictOnDelete` |
| `treatment_id` | `treatments.id` | `restrictOnDelete` |
| `recorded_by_user_id` | `users.id` | `restrictOnDelete` |

Model `MedicalRecordTreatment`; pilihan berlaku dibaca lewat `MedicalRecord::currentTreatments()` (`superseded_at` kosong, urut `id`).

## 2. Invarian

- Satu pendaftaran paling banyak satu kunjungan (`visits.appointment_id` unik). Satu kunjungan paling banyak satu catatan medis (`medical_records.visit_id` unik).
- `visits.patient_id`, `doctor_id`, `branch_id` disalin dari pendaftaran dan sesinya saat kunjungan dibuat dan tidak berubah. `follow_ups.patient_id` dan `doctor_id` disalin dari kunjungan.
- `medical_records.version` mulai 1 dan hanya naik satu per perubahan nyata; tidak pernah turun. Riwayat versi (nilai lama dan baru) ada di audit `medical-records`, bukan di tabel. Simpanan yang membawa versi berbeda ditolak ([spec.md §4.18](spec.md#418-cek-versi-pada-simpanan-klinis)).
- Satu catatan paling banyak punya satu pilihan berlaku per tindakan. Pilihan hanya ditambah atau ditandai `superseded_at`, tidak pernah dihapus; yang tetap terpilih tidak ditulis ulang, sehingga `treatment_name`, `recorded_by_user_id`, dan waktunya tetap. Tindakan yang dilepas lalu dipilih lagi menjadi baris baru dengan nama saat itu.
- `follow_ups.version` dan `visits.odontogram_version` juga hanya naik, tidak pernah turun.
- `medical_record_visibilities` unik per `(medical_record_id, field_key)`; baris hanya di-upsert, tidak pernah dihapus. `field_key = internal_note` tidak pernah disimpan. Bila tidak ada baris, berlaku bawaan enum: hanya `summary` dan `recommendation` terlihat pasien.
- `allowed_fields` dan `requested_fields` tidak memuat `internal_note`, tidak punya nilai ganda, dan boleh kosong hanya bila `can_manage_visibility` benar. `valid_until` dan `requested_valid_until` wajib (bukan null), harus di masa depan saat delegasi dibuat atau permintaan disetujui, dan paling lama 30 hari dari saat dibuat (dijaga FormRequest, bukan kendala basis data).
- Kedaluwarsa delegasi dihitung dari `valid_until`, tidak disimpan sebagai status. Tepat pada `valid_until` delegasi masih berlaku.
- Tidak ada keunikan di basis data pada permintaan `pending` (perubahan medis maupun delegasi) dan pada tindak lanjut per kunjungan. Permintaan perubahan medis `pending` ganda untuk satu catatan diperbolehkan. Permintaan delegasi `pending` ganda untuk (asisten, dokter, cabang) yang sama ditolak oleh `RequestMedicalEditDelegation` setelah kunci penugasan ([spec.md §4.8](spec.md#48-permintaan-delegasi-asisten)).
- Status `approved`, `rejected`, `conflict` (permintaan perubahan), `approved`, `rejected` (permintaan delegasi), `completed`, `cancelled` (tindak lanjut) terminal; `revoked` (delegasi) terminal.
- Semua kolom `status` bertipe string, bukan enum database; nilai sah dijaga enum aplikasi ([spec.md §6](spec.md#6-istilah--enum)).
- Data klinis tidak pernah dihapus permanen: semua FK `restrictOnDelete`, tidak ada route hapus untuk lampiran, tindak lanjut dibatalkan lewat status.
- Lampiran: `custom_properties.visible_to_patient` hanya `true` atau `false`; nilai selain `true` dianggap tersembunyi.
- No. RM unik di seluruh klinik, tidak berubah, tidak dipakai ulang. Nomor dipesan di transaksi pembuatan pasien; bila transaksi gagal, kenaikan nomor ikut dibatalkan.

## 3. Transaksi & locking

Semua aksi tulis domain berjalan dalam `DB::transaction`; audit ditulis di transaksi yang sama, notifikasi dikirim lewat `DB::afterCommit`.

Urutan kunci untuk aksi yang mengubah catatan medis (disamakan agar tidak deadlock dan agar versi dibaca setelah menunggu kunci):

1. `visits` baris kunjungan (`lockForUpdate`).
2. `medical_records` baris catatan (`lockForUpdate`), untuk aksi ajukan, setujui, tolak, dan atur visibilitas. Simpan langsung (`SaveMedicalRecord`) membaca catatan tanpa kunci baris: semua penulis catatan memegang kunci kunjungan, sedangkan mengunci catatan yang belum ada mengambil gap lock yang dapat membuat deadlock antar-kunjungan.
3. `medical_change_requests` baris permintaan (`lockForUpdate`, hanya aksi setujui/tolak).
4. Delegasi terkait (`medical_edit_delegations`, `lockForUpdate`, urut `id`) dibaca ulang setelah kunci di atas bila pelaku asisten.

Pada simpan langsung, kunci kunjungan harus tetap query pertama di transaksi: bacaan biasa sebelumnya membekukan snapshot REPEATABLE READ, sehingga versi lama dapat menimpa. `NearNowScheduleSeeder` membungkus Action ini dalam transaksinya sendiri; itu aman karena kunjungannya dibuat di transaksi yang sama dan belum terlihat proses lain.

Pilihan tindakan dan bank ditulis tanpa mengunci `clinics` maupun baris `treatments` secara eksplisit, supaya simpanan antar-dokter tidak saling menunggu. Pilihan yang sedang berlaku dan bank dibaca tanpa kunci; urutan tulisnya: catatan, penandaan `superseded_at` (hanya bila ada yang dilepas, menurut `id` baris), satu `INSERT` berisi semua pilihan baru menurut urutan kiriman, lalu audit. `INSERT` itu mengambil kunci bersama pada baris `treatments` yang dirujuk (pemeriksaan FK), menurut urutan pilihan, sedangkan penulis bank memindai `treatments` menurut `id` dengan kunci eksklusif (§6.3). Keduanya bisa saling menunggu (galat 1213); MySQL membatalkan transaksi yang paling ringan menurut baris yang sudah ditulis ditambah struktur kuncinya, yaitu penulis bank pada bank kecil dan simpanan rekam medis pada bank besar (terukur pada 1.000 tindakan bernama panjang). Persetujuan permintaan perubahan menulis pilihan dengan urutan yang sama, setelah memeriksa tanpa kunci bahwa tindakan yang ditambahkan masih aktif. Karena itu `SaveMedicalRecord`, `ApproveMedicalChangeRequest`, dan ketiga penulis bank menjalankan transaksinya paling banyak `DeadlockRetry::ATTEMPTS` (3) kali. Isi tiap transaksi membaca ulang semuanya, sehingga percobaan ulang tidak membawa sisa percobaan sebelumnya, audit dan notifikasi tetap satu, simpanan rekam medis yang keduluan simpanan lain ditolak pada cek versi, dan persetujuan yang keduluan membaca lagi status permintaan dan versi. Laravel hanya mengulang transaksi terluar: di dalam `NearNowScheduleSeeder` tidak ada ulangan. `RequestMedicalRecordChange` tidak diulang: ia membaca bank tanpa kunci dan menyimpan pilihan sebagai JSON tanpa FK ke `treatments`, sehingga tidak ikut dalam deadlock itu.

| Aksi | Kunci | Catatan |
|---|---|---|
| Simpan catatan (`SaveMedicalRecord`) | kunjungan → delegasi (bila asisten) | izin diperiksa ulang setelah kunci kunjungan; catatan dan pilihan tindakan dibaca tanpa kunci baris; versi dibandingkan sesudah catatan dibaca, sebelum delegasi; ketersediaan tindakan diperiksa sesudah delegasi; transaksi diulang bila deadlock |
| Atur visibilitas catatan (`UpdateMedicalRecordVisibility`) | kunjungan → catatan → baris visibilitas → delegasi ber-izin tampilan (bila asisten) | |
| Ajukan perubahan (`RequestMedicalRecordChange`) | kunjungan → catatan → delegasi (membaca cakupan) | |
| Setujui atau tolak perubahan | kunjungan → catatan → permintaan | induk ditentukan sebelum transaksi, relasi diperiksa ulang setelah semua kunci; persetujuan memeriksa kondisi gigi dan tindakan sebelum menulis apa pun, dan transaksinya diulang bila deadlock |
| Simpan tindak lanjut (`SaveFollowUp`) | kunjungan → baris tindak lanjut (bila mengubah) | versi dibandingkan setelah kedua kunci (bila mengubah) |
| Unggah lampiran (`UploadMedicalFile`) | kunjungan | seluruh file dan audit satu transaksi; file fisik yang sempat ditulis dibersihkan bila transaksi gagal |
| Atur visibilitas lampiran | kunjungan → baris `media` | |
| Beri delegasi (`GrantMedicalEditDelegation`) | baris penugasan asisten aktif (dikunci) | agar pencabutan penugasan serentak menunggu |
| Cabut delegasi | baris delegasi | |
| Ajukan permintaan delegasi | baris penugasan asisten aktif (dikunci) | |
| Setujui permintaan delegasi | permintaan → (di dalam `Grant`) penugasan | `Grant` dipakai apa adanya dalam transaksi luar; masa berlaku diperiksa lagi sesudah `Grant`; bila gagal semuanya rollback |
| Tolak permintaan delegasi | permintaan | |
| Cabut penugasan asisten (milik 02) | dokter (kunci bersama) → penugasan → delegasi aktif pada pasangan itu (urut `id`) | |
| Cetak PDF (`PrintVisitSummary`) | tanpa kunci baris | PDF dibuat lebih dulu; lalu audit baca lintas dokter (bila perlu) dan `print_visit_summary` satu transaksi |

Nomor RM: `CreatePatient` membuka transaksi lalu memanggil `GenerateMedicalRecordNumber`, yang menghitung `tahun` menurut zona klinik (`config('clinic.timezone')`), memanggil `ReserveNextNumber` dengan kunci `medical_record:{tahun}`, dan mengembalikan `RM-{tahun}-{nomor 5 digit}` (`sprintf('RM-%d-%05d')`); `CreatePatient` membuat pasien dengan nomor itu. `PatientFactory` memakai Action yang sama. `ReserveNextNumber` melempar `LogicException` bila dipanggil di luar transaksi; ia melakukan upsert atomik pada `number_sequences` (kunci eksklusif langsung, tanpa kenaikan dari shared lock) lalu membaca `last_number`. Aturan penomoran lintas domain: [03-data-model](../../03-data-model.md#5-transaksi--locking).

## 4. ERD mermaid domain

Hanya PK, FK, dan unik. Entitas di luar domain digambar seperlunya.

```mermaid
erDiagram
    APPOINTMENTS ||--o| VISITS : "appointment_id unik"
    PATIENTS ||--o{ VISITS : patient_id
    DOCTORS ||--o{ VISITS : doctor_id
    BRANCHES ||--o{ VISITS : branch_id
    VISITS ||--o| MEDICAL_RECORDS : "visit_id unik"
    MEDICAL_RECORDS ||--o{ MEDICAL_RECORD_VISIBILITIES : "unik (record, field_key)"
    MEDICAL_RECORDS ||--o{ MEDICAL_CHANGE_REQUESTS : medical_record_id
    MEDICAL_RECORDS ||--o{ MEDICAL_RECORD_TREATMENTS : medical_record_id
    TREATMENTS ||--o{ MEDICAL_RECORD_TREATMENTS : treatment_id
    USERS ||--o{ MEDICAL_RECORD_TREATMENTS : recorded_by_user_id
    VISITS ||--o{ FOLLOW_UPS : visit_id
    PATIENTS ||--o{ FOLLOW_UPS : patient_id
    DOCTORS ||--o{ FOLLOW_UPS : doctor_id
    VISITS ||--o{ MEDIA : "morf model_type/model_id (medical_files)"
    DOCTORS ||--o{ MEDICAL_EDIT_DELEGATIONS : doctor_id
    USERS ||--o{ MEDICAL_EDIT_DELEGATIONS : assistant_user_id
    BRANCHES ||--o{ MEDICAL_EDIT_DELEGATIONS : branch_id
    DOCTORS ||--o{ MEDICAL_EDIT_DELEGATION_REQUESTS : doctor_id
    USERS ||--o{ MEDICAL_EDIT_DELEGATION_REQUESTS : assistant_user_id
    BRANCHES ||--o{ MEDICAL_EDIT_DELEGATION_REQUESTS : branch_id
    MEDICAL_EDIT_DELEGATIONS |o--o{ MEDICAL_EDIT_DELEGATION_REQUESTS : medical_edit_delegation_id
    USERS ||--o{ MEDICAL_RECORDS : updated_by_user_id
    USERS ||--o{ MEDICAL_RECORD_VISIBILITIES : changed_by_user_id
    USERS ||--o{ MEDICAL_CHANGE_REQUESTS : "requested_by / reviewed_by"
    USERS ||--o{ FOLLOW_UPS : created_by_user_id
    USERS ||--o{ MEDICAL_EDIT_DELEGATION_REQUESTS : reviewed_by_user_id
```

Relasi ke `odontogram_entries` dan `periodontal_measurements` (`visit_id`) digambar di [data.md 07](../07-odontogram/data.md). ERD lintas domain: [03-data-model](../../03-data-model.md#3-erd-ringkas-lintas-domain).

## 5. Seeder/factory terkait

Factory (`database/factories/`):

| Factory | Bawaan penting |
|---|---|
| `VisitFactory` | membuat `Appointment` lalu menyalin `patient_id`, `doctor_id`, `branch_id` dari pendaftaran dan sesinya; `started_at = now UTC`, `finished_at = null` |
| `MedicalRecordFactory` | membuat `Visit`; semua field teks `null`; `version = 1`; tidak membuat baris visibilitas |
| `MedicalRecordVisibilityFactory` | `field_key = diagnosis`, `is_visible_to_patient = false` |
| `MedicalRecordTreatmentFactory` | membuat `MedicalRecord`, `Treatment`, dan pencatat; `treatment_name` disalin dari tindakannya; `superseded_at` kosong |
| `MedicalChangeRequestFactory` | `status = pending`; `base_version` diambil dari catatan; `before_values` dan `proposed_values` contoh field `diagnosis` |
| `MedicalEditDelegationFactory` | `allowed_fields = [diagnosis]`, `can_manage_visibility = false`, `valid_until = now + 1 hari`, `status = active` |
| `MedicalEditDelegationRequestFactory` | `requested_fields = [diagnosis]`, `requested_valid_until = now + 1 hari`, `status = pending` |
| `FollowUpFactory` | membuat `Visit`; `patient_id` dan `doctor_id` disalin dari kunjungan; `status = scheduled` |
| `PatientFactory` (milik 01) | `medical_record_number` memakai penomoran aplikasi yang sama (`GenerateMedicalRecordNumber`, kunci `medical_record:{tahun}`), dipesan saat pasien disimpan; `make()` dan `raw()` belum bernomor; nomor yang diberi test dipakai apa adanya |

Seeder:

- `DatabaseSeeder` memanggil seeder dasar (peran dan permission, klinik, kondisi gigi, [bank tindakan](#64-seeder-dan-factory), teks persetujuan, pengaturan sistem) dan, hanya di lingkungan `local`, `testing`, `staging`, `DemoDataSeeder` (identitas demo; bukan data klinis). Seeder demo tidak berjalan di production.
- `NearNowScheduleSeeder` (dijalankan manual, bukan dari `DatabaseSeeder`; hanya `local`, `testing`, `staging`) memuat data uji jadwal dekat sekarang. Bagian klinisnya: `NearNowVisitHistory` membuat riwayat per dokter aktif: sampai 4 kunjungan Selesai (`VISITS_PER_DOCTOR = 4`) dengan catatan medis lengkap dan odontogram, ditambah 1 pendaftaran Tidak Hadir tanpa kunjungan (`NO_SHOWS_PER_DOCTOR = 1`). Untuk kunjungan riwayat, `NearNowAppointmentFlow` menyimpan catatan medis dan odontogram lewat `SaveMedicalRecord` dan `SaveOdontogram` dengan isi dari `NearNowMedicalCases`, termasuk pilihan tindakan bawaan yang disiapkan lewat `TreatmentSeeder`. Seeder berhenti tanpa membuat jadwal, sesi, atau pendaftaran bila tindakan bawaan yang dipakainya nonaktif. Jam buka cabang yang baru diisi tetap tersimpan. Pemilik seeder: [03-schedule-sessions](../03-schedule-sessions/data.md) dan [04-booking](../04-booking/data.md); bagian klinis ditautkan dari sini.
- Pola factory dan fixture umum: [06-testing-konvensi](../../06-testing-konvensi.md#factory-dan-data-uji). Pola uji khusus domain (No. RM paralel): [tests.md §3](tests.md#3-pola-khusus-domain).

## 6. Bank tindakan

Aturan bisnis: [spec-bank-tindakan.md](spec-bank-tindakan.md).

### 6.1 Tabel `treatments`

| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint | PK |
| `code` | `varchar(40)`, boleh kosong | unik; kode tetap tindakan bawaan |
| `branch_id` | boleh kosong | FK `branches`, `restrictOnDelete`; kosong = berlaku di semua cabang |
| `name` | `varchar(100)` | collation `utf8mb4_unicode_ci` |
| `sort_order` | `unsignedSmallInteger` | urutan tampil |
| `is_active` | boolean | bawaan `true` |
| `active_scope` | `unsignedBigInteger`, boleh kosong | kolom virtual `case when is_active then coalesce(branch_id, 0) end`; hanya untuk indeks |
| `created_at`, `updated_at` | timestamp | |

Indeks: unik `code`; unik (`active_scope`, `name`); indeks FK `branch_id`. Model `Treatment`; asal (`TreatmentOrigin`: `built_in` bila `code` terisi, `superadmin` bila `code` dan `branch_id` kosong, `branch` bila `branch_id` terisi) diturunkan dari kolom, tidak disimpan. `active_scope` tidak diisi aplikasi dan tidak dikirim ke halaman atau catatan aktivitas.

### 6.2 Invarian

- Tidak ada dua baris aktif bernama sama (huruf besar dan kecil dianggap sama) pada lingkup yang sama: indeks unik (`active_scope`, `name`). Baris nonaktif bernilai `NULL` pada `active_scope` sehingga boleh bernama sama.
- Bentrok antar lingkup (tindakan semua cabang terhadap tindakan cabang) tidak terjangkau indeks; dijaga aplikasi di bawah kunci §6.3.
- `code` dan `branch_id` tidak berubah setelah baris dibuat. `name` baris ber-`code` tidak berubah.
- Baris tidak pernah dihapus; FK ke `branches` `restrictOnDelete`.

### 6.3 Transaksi & locking

Semua penulisan (`CreateTreatment`, `UpdateTreatment`, `SyncBuiltInTreatments`) berjalan dalam satu `DB::transaction` yang pernyataan pertamanya mengunci satu baris klinik (`clinics` urut `id`, `lockForUpdate`). Kunci ini membuat semua perubahan nama bergiliran; mengunci baris `treatments` saja tidak cukup saat belum ada baris. Sesudahnya `UpdateTreatment` membaca ulang barisnya dengan `lockForUpdate`, lalu pencarian bentrok membaca dengan kunci. Catatan aktivitas ditulis di transaksi yang sama.

Ketiga Action mengulang transaksinya paling banyak `DeadlockRetry::ATTEMPTS` (3) kali bila dibatalkan karena deadlock dengan simpanan rekam medis (§3). Laravel juga mengulang saat menunggu kunci terlalu lama (galat 1205), dan tiap percobaan bisa menunggu selama `innodb_lock_wait_timeout`, sehingga angkanya tidak dibuat lebih besar. `TreatmentSeeder` yang dipanggil dari `NearNowScheduleSeeder` berada di dalam transaksi seeder itu, sehingga tidak diulang.

### 6.4 Seeder dan factory

- `TreatmentSeeder` membaca `database/seeders/data/treatments.json` dan termasuk data inti `DatabaseSeeder`, setelah `ToothConditionSeeder`. Pada instalasi baru `sort_order` bernilai 0 sampai 24.
- `TreatmentFactory`: bawaan = tindakan tambahan Superadmin (tanpa `code` dan `branch_id`, aktif); keadaan `builtIn()`, `forBranch()`, `inactive()`.
