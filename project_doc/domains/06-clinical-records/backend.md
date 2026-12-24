# 06 Rekam medis — backend

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: route, FormRequest, Action, Policy, props Inertia, notifikasi, kode galat, dan letak kode domain rekam medis. |
| Sumber kebenaran | `routes/staff.php`, `routes/web.php`, `routes/admin.php` (§9), `app/Http/Controllers/Admin/TreatmentController.php`, `app/Http/Controllers/Staff/{Visit,MedicalRecord,MedicalRecordVisibility,MedicalChangeRequest,MedicalFile,FollowUp,Delegation,DelegationRequest,VisitSummaryPdf,CalendarVisitHistory}Controller.php`, `app/Http/Controllers/{MedicalFileDownloadController,Patient/VisitHistoryController,Patient/FollowUpController}.php`, `app/Actions/MedicalRecords/`, `app/Actions/MedicalFiles/`, `app/Actions/Assistants/*MedicalEditDelegation*.php`, `app/Policies/`, `app/Http/Requests/Staff/`, `app/Http/Resources/`, `lang/id/{medical-records,medical-files,follow-ups,delegations}.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) · [spec-bank-tindakan.md](spec-bank-tindakan.md) · [data.md](data.md) · [ui.md](ui.md) · [tests.md](tests.md) · [../07-odontogram/backend.md](../07-odontogram/backend.md) · [../09-notifications/backend.md](../09-notifications/backend.md) · [../02-access-organization/backend.md](../02-access-organization/backend.md) · [../../02-architecture.md](../../02-architecture.md) · [../../04-security-privacy.md](../../04-security-privacy.md) |

Lapisan umum (route → FormRequest → Action → model → Resource → page), gerbang sandi/persetujuan/onboarding pada grup web, dan pola Inertia flash ada di [02-architecture](../../02-architecture.md#lapisan-routerequestactionmodelresourcepage). Dokumen ini hanya memuat yang khusus domain.

## 1. Route

Semua route di bawah memakai middleware `auth`. Gerbang global (ganti sandi sementara, persetujuan data, onboarding asisten) mengikuti [02-architecture](../../02-architecture.md#alur-request).

### 1.1 Petugas (`routes/staff.php`, awalan URL `/staff`, awalan nama `staff.`)

| Nama | Metode dan URL | Controller | Gerbang di route |
|---|---|---|---|
| `staff.visits.show` | GET `/staff/visits/{visit}` | `Staff\VisitController@show` | `can:view,visit` |
| `staff.visits.summary-pdf` | GET `/staff/visits/{visit}/summary.pdf` | `Staff\VisitSummaryPdfController` (invokable) | `can:view,visit` |
| `staff.visits.medical-record.update` | PATCH `/staff/visits/{visit}/medical-record` | `Staff\MedicalRecordController@update` | `can:updateMedicalRecord,visit` |
| `staff.visits.medical-record.visibility.update` | PUT `/staff/visits/{visit}/medical-record/visibility` | `Staff\MedicalRecordVisibilityController@update` | `can:updateVisibility,visit` |
| `staff.visits.follow-ups.store` | POST `/staff/visits/{visit}/follow-ups` | `Staff\FollowUpController@store` | `can:updateFollowUp,visit` |
| `staff.follow-ups.update` | PATCH `/staff/follow-ups/{followUp}` (`followUp` numerik) | `Staff\FollowUpController@update` | `can:update,followUp` |
| `staff.visits.files.store` | POST `/staff/visits/{visit}/files` | `Staff\MedicalFileController@store` | `can:uploadMedicalFile,visit` |
| `staff.files.visibility.update` | PUT `/staff/files/{media}/visibility` (`media` numerik) | `Staff\MedicalFileController@updateVisibility` | `can:updateVisibility,media` |
| `staff.visits.medical-record.change-requests.store` | POST `/staff/visits/{visit}/medical-record/change-requests` | `Staff\MedicalChangeRequestController@store` | tanpa `can` di route (Gate di FormRequest dan Action) |
| `staff.change-requests.index` | GET `/staff/change-requests` | `Staff\MedicalChangeRequestController@index` | Gate `viewAny` di FormRequest |
| `staff.change-requests.approve` | POST `/staff/change-requests/{changeRequest}/approve` | `Staff\MedicalChangeRequestController@approve` | Gate `approve` di FormRequest dan Action |
| `staff.change-requests.reject` | POST `/staff/change-requests/{changeRequest}/reject` | `Staff\MedicalChangeRequestController@reject` | Gate `reject` di FormRequest dan Action |
| `staff.delegations.index` | GET `/staff/delegations` | `Staff\DelegationController@index` | `Gate::authorize('viewAny')` di controller |
| `staff.delegations.store` | POST `/staff/delegations` | `Staff\DelegationController@store` | Gate `create` di FormRequest |
| `staff.delegations.destroy` | DELETE `/staff/delegations/{delegation}` | `Staff\DelegationController@destroy` | Gate `revoke` di FormRequest |
| `staff.delegation-requests.store` | POST `/staff/delegation-requests` | `Staff\DelegationRequestController@store` | Gate `create` di FormRequest |
| `staff.delegation-requests.approve` | POST `/staff/delegation-requests/{delegationRequest}/approve` | `Staff\DelegationRequestController@approve` | Gate `approve` di FormRequest dan Action |
| `staff.delegation-requests.reject` | POST `/staff/delegation-requests/{delegationRequest}/reject` | `Staff\DelegationRequestController@reject` | Gate `reject` di FormRequest dan Action |
| `staff.calendar.appointments.visit-history` | GET `/staff/calendar/appointments/{appointment}/visit-history` (JSON) | `Staff\CalendarVisitHistoryController@index` | `can:viewForStaff,appointment` dan `can:medical-records.view` |

Route odontogram, periodontal, dan jenis gigi pada prefiks yang sama (`staff.visits.odontogram.update`, `staff.visits.periodontal.update`, `staff.visits.dentition.update`) milik [07-odontogram](../07-odontogram/backend.md#1-route). Tab riwayat di profil pasien petugas (`staff.patients.show`, parameter `tab`) milik [01-auth-account](../01-auth-account/backend.md); isinya di §5.

### 1.2 Bersama dan pasien (`routes/web.php`, grup `auth`)

| Nama | Metode dan URL | Controller | Gerbang di route |
|---|---|---|---|
| `files.download` | GET `/files/{media}/download` (`media` numerik) | `MedicalFileDownloadController` (invokable) | `can:download,media` |
| `patient.follow-ups.index` | GET `/follow-ups` | `Patient\FollowUpController@index` | `can:viewAny,FollowUp` |
| `patient.visits.index` | GET `/visits` | `Patient\VisitHistoryController@index` | `can:viewAnyOwn,Visit` |
| `patient.visits.show` | GET `/visits/{visit}` | `Patient\VisitHistoryController@show` | `can:viewOwn,visit` |

Gerbang `can:` di route memicu 403 atau 404 sesuai `Response` Policy (§4). Notifikasi penanda dibaca dan lonceng: [09-notifications](../09-notifications/backend.md).

## 2. FormRequest

Semua di `app/Http/Requests/Staff/` kecuali disebut lain. `authorize()` memanggil Gate yang sama dengan Policy di §4.

| Kelas | Aturan |
|---|---|
| `SaveMedicalRecordRequest` | Gate `updateMedicalRecord`. Untuk setiap field catatan (delapan field teks): `sometimes`, `nullable`, `string`. `treatment_ids` (pilihan tindakan): `sometimes`, `array`, `list`; tiap isi `integer`, `distinct`; `null`, teks, atau larik berkunci ditolak; tanpa batas jumlah. `base_version`: aturan cek versi (§3.5). Key lain tidak divalidasi dan diabaikan Action. Route ini tanpa rate limit. |
| `UpdateMedicalRecordVisibilityRequest` | Gate `updateVisibility`. `field`: `bail`, `required`, enum `MedicalRecordField`. `is_visible_to_patient`: `required`, `boolean`. |
| `RequestMedicalRecordChangeRequest` | Gate `create` pada `MedicalChangeRequest` untuk kunjungan. `proposed_values`: `required`, `array`, kunci hanya delapan field teks, `odontogram`, atau `treatment_ids` (selain itu galat `change_request_invalid_field`). Tiap field teks `nullable`, `string`. `proposed_values.odontogram`: opsional, aturan dan pesan entri odontogram milik [07](../07-odontogram/backend.md#2-formrequest). `proposed_values.treatment_ids`: opsional, aturan bentuk sama dengan `SaveMedicalRecordRequest` (`array`, `list`, isi `integer`, `distinct`). `reason`: `required`, `string`. |
| `ApproveMedicalChangeRequest` | Gate `approve` pada permintaan; tanpa isian. |
| `RejectMedicalChangeRequest` | Gate `reject`; `review_note`: `required`, `string`. |
| `MedicalChangeRequestIndexRequest` | Gate `viewAny`. `status`: `sometimes`, `required`, `pending` atau `completed`; pencarian `q`, paginasi, dan urut kolom `patient`, `requester`, `created` (bawaan: terbaru dulu, tie id). |
| `StoreMedicalFilesRequest` | Gate `uploadMedicalFile`. `files`: `bail`, `required`, `array`, `min:1`. `files.*`: `bail`, `required`, `file`, `mimes:jpg,jpeg,png,pdf`, `mimetypes:image/jpeg,image/png,application/pdf`, `max:` `config('clinic.medical_file_max_kilobytes')` (10240). |
| `UpdateMedicalFileVisibilityRequest` | Gate `updateVisibility` pada media. `is_visible_to_patient`: `required`, `boolean`. |
| `StoreFollowUpRequest` | Gate `updateFollowUp`. `due_on`: `nullable`, `date_format:Y-m-d`. `note`: `nullable`, `string`. |
| `UpdateFollowUpRequest` | Gate `update` pada tindak lanjut. `due_on` dan `note`: `sometimes`, `nullable` (format sama). `status`: `sometimes`, `required`, enum `FollowUpStatus`; nama atribut galat "Status tindak lanjut". `base_version`: aturan cek versi (§3.5). |
| `GrantMedicalEditDelegationRequest` | Gate `create`. `assistant_user_id`, `branch_id`: `required`, `integer`. `allowed_fields`: `present`, `array`; tanpa duplikat; tiap nilai enum `MedicalRecordField`; berisi `internal_note` → `delegations.internal_note_not_allowed`; kosong tanpa `can_manage_visibility` → `delegations.fields_required`. `can_manage_visibility`: `sometimes`, `boolean`. `valid_until`: `required`, `date`, `after:` waktu sekarang, `before_or_equal:` `MedicalEditDelegation::maxValidUntil()` (paling lama 30 hari; teks `validation.custom.valid_until.before_or_equal`). |
| `RevokeMedicalEditDelegationRequest` | Gate `revoke`; tanpa isian. |
| `RequestMedicalEditDelegationRequest` | Gate `create` pada permintaan delegasi. `doctor_id`, `branch_id`: `required`, `integer`. `requested_fields`: aturan sama dengan `allowed_fields`. `requested_valid_until`: `required`, `date`, `after:` waktu sekarang (masa berlaku wajib), `before_or_equal:` `MedicalEditDelegation::maxValidUntil()` (teks `validation.custom.requested_valid_until.before_or_equal`). `can_manage_visibility`: `sometimes`, `boolean`. `reason`: `required`, `string`. |
| `ApproveMedicalEditDelegationRequest` | Gate `approve`; tanpa isian. |
| `RejectMedicalEditDelegationRequest` | Gate `reject`; `review_note`: `required`, `string`. |
| `DelegationIndexRequest` | Query `delegations_q`, `requests_q`, `my_delegations_q`, `my_requests_q` (pencarian per daftar), `*_per_page`, dan urut per daftar (`delegations_sort`/`_direction`, dst.; kolom `assistant` atau `doctor`, `branch`, `valid_until`; bawaan `id` turun). Izin diperiksa controller. |
| `Patient`: `PatientSearchListRequest` (daftar kunjungan dan kontrol pasien) | `q` dan `per_page` umum (milik daftar berpaginasi, lihat di bawah). |

Aturan umum daftar berpaginasi: jumlah baris dipilih dari `ListPagination::PER_PAGE_OPTIONS` (10, 20, 25, 30, 40, 50), bawaan 10; nilai di luar pilihan memakai bawaan, hanya nilai non-bilangan-bulat ditolak. Aturan lengkap milik [05-code-style](../../05-code-style.md) dan [design/04-components](../../design/04-components/README.md).

## 3. Action

Semua Action berjalan dalam transaksi (`SaveTreatmentChoices` memakai transaksi pemanggilnya); urutan kunci dan alasannya ada di [data.md §3](data.md#3-transaksi--locking). Setiap Action memeriksa ulang izin (Gate) setelah kunci.

### 3.1 Catatan medis dan visibilitas (`app/Actions/MedicalRecords/`)

| Action | Perilaku |
|---|---|
| `SaveMedicalRecord` | Menerima `base_version`. Kunci kunjungan, otorisasi ulang `updateMedicalRecord`, baca catatan dan pilihan tindakan berlaku tanpa kunci baris (atau catatan baru; [data.md §3](data.md#3-transaksi--locking)), lalu bandingkan versi (0 bila catatan belum ada, §3.5). Delapan field (`FIELDS`) diisi dari kiriman. `treatment_ids` yang tidak dikirim tidak mengubah pilihan; `[]` melepas semua; himpunan yang sama dengan urutan berbeda bukan perubahan. Pelaku yang bertindak sebagai asisten pada kunjungan ini (`VisitPolicy::actsAsAssistant`, §4.1) → `method = delegation`; selain itu `method = direct`. Jalur delegasi memakai `authorizeDelegatedChanges`: baca delegasi berlaku (kunci), tolak bila kosong (`AuthorizationException`), lalu tolak seluruh simpan dengan 422 `field_not_delegated` bila ada field berubah yang tidak tercakup gabungan delegasi (hanya `DELEGABLE_FIELDS`, tanpa `internal_note`); perubahan pilihan dihitung sebagai perubahan `treatment`. Catatan baru: field kosong dan pilihan kosong bukan perubahan. Sesudah itu ketersediaan tindakan yang baru dipilih diperiksa (`TreatmentChoices::choose`): aktif, serta berlaku di semua cabang atau di cabang kunjungan; yang sudah terpilih boleh dikirim ulang walau nonaktif. Pelanggaran menolak seluruh simpan (422 pada `treatment_ids`). Simpan bila catatan baru atau ada perubahan nyata: `version` = 1 (baru) atau +1, `updated_by_user_id`, pilihan lewat `SaveTreatmentChoices`, audit `save_medical_record`. Tanpa perubahan: tidak menulis dan tidak mengaudit. Transaksi diulang bila deadlock ([data.md §3](data.md#3-transaksi--locking)). |
| `SaveTreatmentChoices` | Menerima catatan, susunan pilihan `{treatment_id, treatment_name}`, dan pelaku. Menandai `superseded_at` baris yang dilepas (hanya bila ada) dan menambahkan yang baru dengan nama yang diberikan dalam satu `INSERT`; yang tetap tidak disentuh. Tanpa otorisasi, transaksi, atau audit sendiri. |
| `UpdateMedicalRecordVisibility` | Kunci kunjungan, otorisasi `updateVisibility`; `internal_note` ditolak (`visibility_internal_note`); catatan harus ada (`visibility_record_unavailable`); jalur delegasi membaca delegasi ber-`can_manage_visibility` (kunci); upsert baris visibilitas bila nilai efektif berbeda; audit `update_medical_record_visibility`. |
| `RequestMedicalRecordChange` | Kunci kunjungan dan catatan (catatan harus ada: `change_request_record_unavailable`). Memilih hanya field teks yang beda dari catatan; `odontogram` dibandingkan dengan entri kunjungan (bentuk kanonik) dan snapshot disimpan di `before_values`. Pilihan tindakan dibandingkan sebagai himpunan (`TreatmentChoices::differs`), dihitung sebagai bagian `treatment`, lalu disusun `TreatmentChoices::choose` (galat di `proposed_values.treatment_ids`) dan disimpan di `treatment_choices`. Tanpa beda: `change_request_no_changes`. Seluruhnya sudah tercakup delegasi (gabungan, hanya `DELEGABLE_FIELDS` dan `odontogram`): `change_request_delegated`. Membuat permintaan `pending` dengan `base_version`; notifikasi `MedicalChangeRequestSubmitted` ke pengguna dokter pemilik setelah commit. |
| `ApproveMedicalChangeRequest` | Menentukan `visit_id` sebelum transaksi; di transaksi: kunci kunjungan, catatan, permintaan; otorisasi `approve`; hanya `pending` (`change_request_already_reviewed`). Konflik bila `record.version != base_version` atau (ada `odontogram` di usulan dan entri kunjungan kini berbeda dari snapshot `before_values.odontogram`). Tanpa konflik: periksa dulu kondisi gigi dan tindakan yang ditambahkan (masih aktif, selain itu `change_request_treatment_unavailable`); terapkan teks dan pilihan tindakan lewat `SaveTreatmentChoices` (versi +1 satu kali, satu audit `save_medical_record`, `method = approval`, `change_request_id`) dan odontogram lewat `SaveOdontogram::replace` (kondisi gigi harus aktif, selain itu `change_request_condition_unavailable`); status `approved`. Konflik: status `conflict`, audit `conflict_medical_change_request`. Mengisi `reviewed_by_user_id`, `reviewed_at`; notifikasi `MedicalChangeRequestReviewed` ke pengaju. Transaksi diulang bila deadlock (`DeadlockRetry::ATTEMPTS`). |
| `RejectMedicalChangeRequest` | Kunci sama; otorisasi `reject`; hanya `pending`; `review_note` wajib; status `rejected`; audit `reject_medical_change_request`; notifikasi `MedicalChangeRequestReviewed`. |
| `SaveFollowUp` | Kunci kunjungan (dan baris tindak lanjut bila mengubah); otorisasi `updateFollowUp`. Saat mengubah, `base_version` dibandingkan dengan `follow_ups.version` sebelum pemeriksaan lain (§3.5); perubahan nyata menaikkan versi satu, tindak lanjut baru versi 1. Tindak lanjut baru: `due_on`, `note` saja, status `scheduled`, menyalin `patient_id` dan `doctor_id`, `created_by_user_id` = pelaku. Ubah: `due_on`, `note`, `status`. Tanpa beda nyata (untuk yang sudah ada): kembalikan tanpa tulis, audit, atau notifikasi. Validasi: yang sudah `completed` atau `cancelled` → `follow-ups.final`; `due_on` dan `note` kosong keduanya → `due_on_or_note_required`; `due_on` baru atau berubah lebih awal dari hari ini di zona cabang kunjungan → `due_on_past`. Audit `save_follow_up` (`method = direct`). Notifikasi `FollowUpScheduled` ke pemilik akun pasien setelah commit, kecuali status akhir `completed` atau tanpa akun pasien. |
| `LogCrossDoctorHistoryRead` | Hanya untuk pembaca berperan dokter yang tidak bertindak sebagai asisten pada kunjungan itu (`actsAsAssistant`). Menulis satu baris audit `view_cross_doctor_history` bila data dokter lain dibuka: di halaman kunjungan dan cetak PDF (`handle`) kunjungan milik dokter lain atau kondisi odontogram terakhir yang memuat entri dokter lain; di riwayat satu gigi (`forToothHistory`, [07](../07-odontogram/spec.md) §4.12) kunjungan dokter lain yang dikirim. Properti `patient_id`, `doctor_ids`, `sources` (`visit`, `odontogram_latest`, `tooth_history`). Tanpa isi klinis, tanpa deduplikasi. Tidak menulis untuk pembaca semua rekam medis (`readsAllClinicalRecords`). |
| `LogSuperadminMedicalRead` | Hanya untuk `readsAllClinicalRecords`; pembaca lain tanpa tulis. Menulis satu baris audit `view_medical_records` dengan subjek kunjungan, pasien, atau tanpa subjek, dan properti `source` (`MedicalReadSource`), `patient_id`, `visit_ids` (naik, tanpa duplikat). Tanpa isi klinis, tanpa deduplikasi. Controller memanggilnya sebelum merespons; halaman Inertia melewatinya hanya bila `NotificationOnlyReload::matches` (permintaan sebagian yang hanya meminta `notifications` tanpa `except`). |
| `PrintVisitSummary` | Membuat PDF (`pdf.visit-summary`, A4) lebih dulu, lalu dalam satu transaksi memanggil `LogCrossDoctorHistoryRead` (sumber `visit`; `latest` kosong) dan menulis `print_visit_summary` (properti `patient_id`). Data PDF dari `StaffVisitSummaryResource`; nilai bagian Tindakan adalah nama pilihan tindakan satu per baris lalu catatannya, `null` bila keduanya kosong. |
| `SaveOdontogram` | Milik [07](../07-odontogram/backend.md#3-action); domain ini memakainya dari `ApproveMedicalChangeRequest`. |

### 3.2 Lampiran (`app/Actions/MedicalFiles/`)

| Action | Perilaku |
|---|---|
| `UploadMedicalFile` | Satu transaksi: kunci kunjungan, otorisasi `uploadMedicalFile`, lalu per file: simpan lewat Media Library ke koleksi `medical_files` (nama disk 40 karakter acak + `guessExtension()`; nama asli tersanitasi, tanpa karakter kontrol, maksimal 255; `custom_properties`: `uploaded_by_user_id`, `visible_to_patient = false`) dan tulis audit `upload_medical_file` (`visit_id`, `name`, `size`, `mime_type`). Bila gagal, direktori file fisik yang sempat ditulis pada panggilan itu dihapus; lampiran yang sudah tersimpan tidak disentuh. |
| `DownloadMedicalFile` | Otorisasi `download` (media); bila berkas fisik tidak ada: 404 tanpa audit; selain itu audit `download_medical_file` (`visit_id`, `name`, `size`, `mime_type`). Pengiriman berkas ada di controller. |
| `UpdateMedicalFileVisibility` | Kunci kunjungan dan baris media; otorisasi `updateVisibility`; bila nilai efektif berbeda: ubah `custom_properties.visible_to_patient` dan audit `update_medical_file_visibility` (`visit_id`, `name`, `old`, `new`). |

### 3.3 Delegasi edit (`app/Actions/Assistants/`)

| Action | Perilaku |
|---|---|
| `GrantMedicalEditDelegation` | Pelaku = dokter (`actor->doctor()`). Memeriksa dengan kunci: penugasan asisten `Active` pada dokter dan cabang itu, dan `canOperatePractice` (praktik aktif); gagal → 422 generik `assistant_unavailable` (id pengguna tidak dapat diintip). Membuat delegasi `active` (`valid_until` ke UTC), audit `grant_medical_edit_delegation`. |
| `RevokeMedicalEditDelegation` | Kunci delegasi; sudah `revoked` → `already_revoked`; set `revoked_at`, status `revoked`; audit `revoke_medical_edit_delegation`. Delegasi kedaluwarsa tetap dapat dicabut. |
| `RequestMedicalEditDelegation` | Otorisasi `create`; periksa penugasan aktif dengan kunci (`request_assignment_unavailable`); lalu, masih dalam kunci itu, tolak bila sudah ada permintaan `pending` untuk asisten, dokter, dan cabang yang sama (`lockForUpdate`; 422 `doctor_id` `request_pending_exists`; tanpa audit dan notifikasi; D-598); permintaan `pending`; `ensureFutureValidity` (masa berlaku harus di masa depan); audit `request_medical_edit_delegation`; notifikasi `DelegationRequestSubmitted` ke pengguna dokter. |
| `ApproveMedicalEditDelegationRequest` | Kunci permintaan; otorisasi `approve`; `ensurePending`; `ensureFutureValidity`; memanggil `GrantMedicalEditDelegation` apa adanya (isi persis permintaan) dalam transaksi yang sama; galat penugasan `Grant` diterjemahkan ke `review_assignment_unavailable` dan semuanya dibatalkan; masa berlaku diperiksa lagi; status `approved`, `medical_edit_delegation_id` terisi; audit `approve_medical_edit_delegation_request`; notifikasi `DelegationRequestReviewed` ke asisten. |
| `RejectMedicalEditDelegationRequest` | Kunci permintaan; otorisasi `reject`; `ensurePending`; `review_note` wajib; status `rejected`; audit `reject_medical_edit_delegation_request`; notifikasi `DelegationRequestReviewed`. |
| `RevokeAssignment` | Milik [02](../02-access-organization/backend.md); mencabut semua delegasi aktif pada pasangan itu dan menulis `revoke_medical_edit_delegation` per delegasi dalam transaksi yang sama. |

### 3.4 Nomor RM

`CreatePatient`, `GenerateMedicalRecordNumber`, dan `ReserveNextNumber` ([app/Actions/Patients/CreatePatient.php](../01-auth-account/backend.md), `app/Actions/Patients/GenerateMedicalRecordNumber.php`, `app/Actions/Numbering/ReserveNextNumber.php`): lihat [data.md §3](data.md#3-transaksi--locking).

### 3.5 Cek versi simpanan klinis

`app/Support/ClinicalVersion.php` dipakai semua jalur simpan klinis (aturan: [spec.md §4.18](spec.md#418-cek-versi-pada-simpanan-klinis)):

- `rules()` dan `messages()`: `base_version` `required`, `integer`, `min:0`; ketiga pelanggaran memakai `medical-records.version_missing`.
- `ensureCurrent($currentVersion, $baseVersion)`: berbeda → `ValidationException` pada kunci `base_version` (`medical-records.version_conflict`).
- `flashSaved(...)`: flash Inertia `saved_version` setelah simpan berhasil, termasuk simpan tanpa perubahan; `version` diambil dari hasil Action. Simpan yang ditolak dan pembuatan tindak lanjut baru tidak mengirimnya.

Bentuk `saved_version` selalu lima kunci:

| Kunci | Isi |
|---|---|
| `kind` | `medical_record`, `odontogram`, `periodontal`, atau `follow_up` |
| `visit_id` | kunjungan yang disimpan |
| `tooth_number` | nomor gigi untuk `periodontal`; selain itu `null` |
| `follow_up_id` | id tindak lanjut untuk `follow_up`; selain itu `null` |
| `version` | versi sesudah simpan |

## 4. Policy & otorisasi

Aturan umum 403 (tanpa izin atau peran) dan 404 (di luar lingkup) ada di [04-security-privacy](../../04-security-privacy.md#otorisasi-berlapis). Di domain ini: tanpa izin atau peran → `Response::deny()` (403); kunjungan, permintaan, atau berkas di luar lingkup pelaku → `Response::denyAsNotFound()` (404).

### 4.1 `VisitPolicy` (`app/Policies/VisitPolicy.php`)

| Metode | Aturan |
|---|---|
| `view` | `readsAllClinicalRecords` → boleh. Selain itu dasar `inClinicalScope(medical-records.view)`: Superadmin tanpa permission itu, role selain dokter/asisten, atau tanpa permission → 403; dokter pemilik → boleh; pelaku berperan asisten (termasuk akun dokter sekaligus asisten): `canOperatePractice(dokter, cabang)` → boleh; selain itu 404. Perluasan: bila hasil 404 dan pelaku bertindak sebagai dokter yang punya paling sedikit satu kunjungan dengan pasien yang sama (`handledBy`) → boleh. |
| `actsAsAssistant` | Titik keputusan peran per kunjungan: `true` bila pelaku berperan asisten, bukan pemilik kunjungan, dan (tidak berperan dokter, atau `canOperatePractice(dokter, cabang)` kunjungan). Asisten murni selalu `true` (lingkup diperiksa aturan masing-masing); dokter murni selalu `false`. Dipakai Policy di tabel ini, Action §3.1 dan jalur 07 (`method`), `LatestOdontogram`, `Visit::scopeToothHistoryReadableBy`, `LogCrossDoctorHistoryRead`, prop `history`, dan `latestChangeRequest`. Pelaku dokter yang tidak bertindak sebagai asisten disebut "bertindak sebagai dokter". |
| `readsAsOtherDoctor` | `true` bila pelaku bertindak sebagai dokter, bukan pemilik kunjungan, dan bukan pembaca semua rekam medis; dipakai Resource untuk menyembunyikan `internal_note` dan memicu audit lintas dokter. |
| `updateMedicalRecord` | Superadmin 403. Pelaku bertindak sebagai dokter: `doctorMayEdit` (permission `medical-records.edit` selain itu 403; pemilik kunjungan, selain itu 404; tanpa syarat praktik aktif). Selain itu: asisten dengan `medical-records.view`, `canOperatePractice`, dan minimal satu delegasi berlaku yang memuat salah satu `DELEGABLE_FIELDS`; selain itu 403. |
| `updateOdontogram` | Aturan sama dengan `updateMedicalRecord`, tetapi delegasi yang dihitung memuat field `odontogram`. Digunakan route odontogram milik 07. |
| `updateVisibility` | Superadmin 403; bertindak sebagai dokter: `doctorMayEdit`; asisten dengan `medical-records.view`, `canOperatePractice`, dan delegasi berlaku ber-`can_manage_visibility`; selain itu 403. |
| `updateFollowUp` | Superadmin atau tidak bertindak sebagai dokter (termasuk akun dokter sekaligus asisten di praktik penugasannya) → 403; bertindak sebagai dokter: `doctorMayEdit` (pemilik, selain itu 404). |
| `viewMedicalFiles` | `readsAllClinicalRecords` → boleh; selain itu sama dengan `manageMedicalFiles`. |
| `uploadMedicalFile`, `manageMedicalFiles` | `inClinicalScope(medical-files.manage)`: Superadmin, tanpa peran, atau tanpa permission → 403; dokter pemilik atau pelaku berperan asisten dengan `canOperatePractice` → boleh; di luar lingkup → 404. Delegasi tidak berlaku. |
| `viewAnyOwn` | Role pasien dan permission `appointments.book-own`. |
| `viewOwn` | `viewAnyOwn`, lalu `ownsPatient(kunjungan.pasien)`; selain itu 404. |

Akun dokter sekaligus asisten: `actsAsAssistant` adalah satu-satunya titik keputusan peran per kunjungan. Pada kunjungan miliknya akun itu bertindak sebagai dokter pemilik; pada kunjungan di praktik penugasan asisten aktif dan praktik sah ia bertindak sebagai asisten (izin edit, `method: delegation`, lampiran lewat `medical-files.manage`); selain itu sebagai dokter lain. Aturan lengkap: [spec.md §4.4](spec.md#44-siapa-boleh-menyimpan-langsung). Scope daftar di bawah (`restrictToClinicalScope`, `MedicalChangeRequest::scopeVisibleTo`) dan `reviewAny` tidak memakai keputusan ini dan tetap memperlakukan akun itu sebagai dokter (batas, [OQ-68](../../09-open-items.md#oq-68)).

### 4.2 Policy lain

| Policy | Metode | Aturan |
|---|---|---|
| `MedicalFilePolicy` (didaftarkan eksplisit untuk `Media`) | `download` | Staf: `viewMedicalFiles` pada kunjungan pemilik media (403 tanpa izin/peran, 404 di luar lingkup). Bila pelaku berperan pasien dan staf tidak berhak: pasien pemilik akun kunjungan itu dan `visible_to_patient === true` → boleh; selain itu 404. Media tanpa kunjungan: 404. |
| | `updateVisibility` | `manageMedicalFiles` (bukan delegasi); media tanpa kunjungan 404. |
| `MedicalChangeRequestPolicy` | `viewAny` | `readsAllClinicalRecords`; selain itu bukan Superadmin, punya `medical-records.view`, dan (`reviewAny` atau asisten ber-`medical-records.request-change`). |
| | `reviewAny` | dokter dengan profil dokter, `medical-records.view` dan `medical-records.edit`. |
| | `create` (kunjungan) | asisten dengan `medical-records.request-change` dan `medical-records.view`, bukan Superadmin; pemilik kunjungan (akun dokter sekaligus asisten) 403; `canOperatePractice` ya, selain itu 404. Selain asisten 403. |
| | `approve`, `reject` | Superadmin, non-dokter, atau tanpa `medical-records.edit` → 403; pemilik kunjungan permintaan (tanpa syarat praktik aktif), selain itu 404. |
| `MedicalEditDelegationPolicy` | `create` | role dokter, permission `assistants.manage`, punya profil dokter. |
| | `viewAny` | `create` atau pengajuan permintaan delegasi (asisten). |
| | `revoke` | `create`, lalu delegasi milik dokter itu (tanpa syarat penugasan/praktik aktif); selain itu 404. |
| `MedicalEditDelegationRequestPolicy` | `create` | role asisten dan `medical-records.request-change`. |
| | `approve`, `reject` | dokter dengan `assistants.manage` dan profil dokter; permintaan harus ditujukan ke dokter itu, selain itu 404. |
| `FollowUpPolicy` | `viewAny` | role pasien dan `appointments.book-own` (daftar Kontrol pasien). |
| | `update` | sama dengan `VisitPolicy::updateFollowUp` atas kunjungan tindak lanjut itu. |

Scope daftar di query (padanan Policy, dipakai Resource dan tab profil pasien): `Visit::scopeClinicallyViewableBy` (izin baca, tanpa lintas dokter), `Visit::scopeFilesViewableBy` (lampiran yang boleh dilihat), `Visit::scopeHandledBy` (kunjungan yang ditangani dokter pembaca), `Visit::scopeToothHistoryReadableBy` (kunjungan di riwayat satu gigi; peran dinilai pada kunjungan yang dibuka, [07](../07-odontogram/spec.md) §4.12), `MedicalChangeRequest::scopeVisibleTo` (dokter: seluruh permintaan atas kunjungannya; asisten: permintaan yang ia ajukan pada kunjungan yang masih dalam lingkup baca; lainnya kosong). Pembaca semua rekam medis tidak dibatasi oleh scope baca (`clinicallyViewableBy`, `filesViewableBy`, `visibleTo`, `toothHistoryReadableBy`).

Hak akses per peran (matriks): [02-access-organization](../02-access-organization/spec.md); ringkasan domain ini: [spec.md §2](spec.md#2-peran-yang-terlibat).

## 5. Resource & props Inertia

Semua keluaran lewat Resource dengan whitelist; tidak ada model mentah di props.

### 5.1 Halaman `staff/visits/show` (`VisitController@show`)

| Prop | Isi |
|---|---|
| `visit` | `StaffVisitResource`: `id`, `patient_name`, `medical_record_number`, `doctor_name`, `branch_name`, `branch_timezone`, `started_at` (ISO). |
| `medicalRecord`, `fields`, `can`, `latestChangeRequest` | `StaffMedicalRecordResource` (disebar ke level atas). `medicalRecord` memuat delapan field teks (kunci `internal_note` bernilai `null` bagi dokter lain), `treatment_choices` (`[{id, name}]`: id tindakan dan salinan nama, urut dipilih; `[]` bila kosong), dan `version` (`null` bila catatan belum ada). `fields`: `key`, `label`, `is_visible_to_patient` per field (tanpa `odontogram`). `can`: `update_medical_record`, `request_change` (benar hanya bila catatan ada dan Policy `create` lolos). `latestChangeRequest`: permintaan terakhir pelaku (`id`, `status`, `status_label`) hanya bila pelaku bertindak sebagai asisten pada kunjungan ini (`actsAsAssistant`); selain itu `null`. |
| `treatmentOptions` | `StaffMedicalRecordResource`: `[{id, name}]` tindakan aktif yang berlaku di semua cabang atau di cabang kunjungan, urut `sort_order` lalu `id`. Hanya terisi bila `can.update_medical_record` atau `can.request_change` benar; selain itu `[]` tanpa query. |
| `odontogram`, `odontogram_detail`, `odontogram_dentition` | milik [07](../07-odontogram/backend.md#5-resource--props-inertia). |
| `history` | Daftar `StaffVisitHistoryResource` (`id`, `started_at`, `doctor_name`, `branch_name`, `branch_timezone`): kunjungan lain pasien itu oleh dokter selain pembaca, terbaru dulu (`started_at` turun, lalu `id` turun), tanpa paginasi; hanya untuk pelaku yang bertindak sebagai dokter pada kunjungan ini (bukan `actsAsAssistant`), selain itu `[]`. Bagi pembaca semua rekam medis: kunjungan lain pasien itu yang dokternya bukan dokter kunjungan ini. |
| `visibility` | `StaffVisibilityResource`: `fields` (tanpa `internal_note`, delapan butir sisanya termasuk `odontogram`), `can_update`, `record_exists`, `is_read_only_viewer` (benar hanya bagi pembaca semua rekam medis; tab menampilkan status tanpa switch), `request_permission_url` (tidak `null` hanya bagi asisten bukan Superadmin tanpa `can_update`, dengan `medical-records.request-change` dan penugasan aktif; berisi tautan ke `staff.delegations.index` dengan isian awal `request_doctor_id`, `request_branch_id`, `request_can_manage_visibility`). |
| `files`, `can_view_files`, `can_manage_files` | `StaffMedicalFileResource::listFor`; `can_view_files` (`viewMedicalFiles`) menentukan daftar: tanpa hak itu `files = []` (nama dan ukuran berkas tidak dikirim). `can_manage_files` (`manageMedicalFiles`) menentukan unggah dan atur visibilitas; bagi Superadmin selalu `false`. Item: `id`, `name`, `size`, `mime_type`, `created_at`, `uploaded_by_name` (`null` bila tak dikenal), `visible_to_patient`, `download_url` (relatif ke `files.download`). Urut terbaru dulu (`created_at` turun, lalu `id` turun), tanpa paginasi. |
| `follow_ups`, `can_update_follow_ups` | `StaffFollowUpResource::listFor`: `id`, `due_on`, `note`, `status`, `status_label`, `can_update` (hanya bila hak ubah dan status `scheduled`), `version`. Urut `id` turun. |

Sebelum render, `LogCrossDoctorHistoryRead` dan `LogSuperadminMedicalRead` ditulis (gagal menulis berarti permintaan gagal).

### 5.2 Halaman lain

| Halaman | Controller | Props |
|---|---|---|
| `staff/change-requests/index` | `MedicalChangeRequestController@index` | `changeRequests` (paginator `StaffMedicalChangeRequestResource`), `filters` (`status`, `q`). Item: `id`, `visit_id`, `patient_name`, `medical_record_number`, `doctor_name`, `branch_name`, `branch_timezone`, `requested_by_name`, `created_at`, `status`, `status_label`, `reason`, `review_note`, `reviewed_at`, `fields` (opsi enum; `treatment` ada bila teks atau pilihannya diusulkan), `before_values` dan `proposed_values` (hanya field teks yang diusulkan), `odontogram` (selisih), `treatment_choices` (`{before, after}` berisi nama tindakan, `null` bila pilihan tidak diusulkan), `can.approve` dan `can.reject` (benar hanya untuk dokter pemilik pada status `pending`). Filter `pending` = status Pending; `completed` = Approved, Rejected, Conflict. Dicatat `LogSuperadminMedicalRead` (satu baris per halaman daftar, tanpa subjek). |
| `staff/delegations/index` | `DelegationController@index` | Dokter: `delegations`, `assistants` (opsi `DelegationAssistantOptionResource`, urut nama asisten, lalu `branch_id`), `requests` (hanya `pending` miliknya, termasuk yang tanggalnya lewat atau penugasannya dicabut). Asisten: `myDelegations`, `myRequests`, `doctorOptions` (`DelegationDoctorOptionResource`, hanya praktik sah: pasangan, dokter, dan cabang aktif, urut `doctor_name`, lalu `branch_id`), `prefill` (dari query `request_doctor_id`, `request_branch_id`, `request_can_manage_visibility`, dicocokkan dengan opsi). Umum: `fields` (opsi `MedicalRecordField` tanpa `internal_note`), `maxDelegationValidUntil` (ISO UTC, batas akhir "Berlaku sampai" = sekarang + 30 hari dari `MedicalEditDelegation::maxValidUntil()`; dipakai atribut `max` kedua sheet), `filters` (empat kata cari), `attention` (`delegations`, `requests`; hitungan di luar hasil pencarian). Item delegasi: `id`, `assistant_name` (asisten: juga `doctor_id`, `doctor_name`), `branch_id`, `branch_name`, `branch_timezone`, `allowed_fields`, `can_manage_visibility`, `valid_until`, `status` (`active`, `revoked`, atau `expired` yang dihitung), `status_label`. Item permintaan: `id`, `doctor_id`, `doctor_name`, `assistant_name`, `branch_*`, `requested_fields`, `requested_valid_until`, `can_manage_visibility`, `reason`, `status`, `status_label`, `review_note`. |
| `patient/visits/index` | `Patient\VisitHistoryController@index` | `visits` (paginator `PatientVisitListResource`: `id`, `patient_name`, `doctor_name`, `branch_name`, `branch_timezone`, `started_at`), `members` (`id`, `name` anggota akun, urut `name`, lalu `id`), `filters` (`patient`, `q`). Kunjungan seluruh anggota akun, terbaru dulu (`started_at` turun, lalu `id` turun); `?patient=` bukan angka atau di luar akun → 404. |
| `patient/visits/show` | `Patient\VisitHistoryController@show` | `visit` (`PatientVisitResource`: identitas, `fields` hanya yang terlihat dengan `key`, `label`, `value` (butir `treatment` juga `treatment_choices`, daftar nama pilihan yang berlaku, tanpa id), tanpa `odontogram` dan `internal_note`; `odontogram` = `{entries}` hanya bila catatan ada dan terlihat, selain itu `null`), `odontogram_detail` (hanya-baca bila odontogram terlihat), `files` (`PatientMedicalFileResource`: `id`, `name`, `size`, `mime_type`, `created_at`, `download_url`; hanya yang terlihat, terbaru dulu dengan `created_at` turun, lalu `id` turun), `follow_ups` (tindak lanjut kunjungan itu dari `PatientFollowUpResource`, berurutan seperti halaman Kontrol: `scheduled` dulu dengan `due_on` naik, tanpa tanggal terakhir, lalu `id` naik; kemudian `completed` dan `cancelled` dengan `id` turun). |
| `patient/follow-ups/index` | `Patient\FollowUpController@index` | `followUps` (paginator `PatientFollowUpResource`: `id`, `patient_name`, `doctor_name`, `branch_name`, `branch_timezone`, `due_on`, `note`, `status`, `status_label`), `filters` (`q`). |
| `patient/dashboard` (milik [04-booking](../04-booking/backend.md)) | `Patient\DashboardController` | `nextFollowUp` = `PatientFollowUpResource::nextFor`: tindak lanjut `scheduled` bertanggal terdekat dengan `due_on` tidak sebelum hari ini menurut zona cabang, lintas anggota akun; atau `null`. |
| `staff/patients/show` (milik [01-auth-account](../01-auth-account/backend.md)) | `Staff\PatientController@show` | Prop domain ini, hanya dimuat pada tab aktif: `visits` (`StaffVisitHistoryResource::paginatedFor` atas `clinicallyViewableBy`), `files` (`StaffMedicalFileResource::paginatedFor` atas `filesViewableBy`, item menambah `visit_id`, `visit_started_at`, `doctor_name`), `follow_ups` (`StaffFollowUpResource::paginatedFor` atas `clinicallyViewableBy`, item menambah `visit_id`, `visit_started_at`, `doctor_name`), `can_view_clinical` (`mayViewClinicalRecords`: Superadmin, atau role dokter atau asisten, dengan permission `medical-records.view`), `can_view_files`; di tab Ringkasan, `summary.recent_visits` memuat kunjungan terbaru dalam lingkup baca klinis, `null` bila tanpa hak klinis. Pencarian tab hanya mencocokkan kolom yang tampil (nama berkas dan nama dokter; nama dokter untuk kunjungan dan kontrol). Urutan tab: `visits` terbaru dulu (`started_at` turun, lalu `id` turun), `files` terbaru dulu (`created_at` turun, lalu `id` turun), `follow_ups` `id` turun. Tab `files` dan `follow-ups` dicatat `LogSuperadminMedicalRead` dengan `visit_ids` dari baris halaman itu. |
| JSON `staff.calendar.appointments.visit-history` | `CalendarVisitHistoryController@index` | `visits` (maksimal 10 kunjungan terbaru (`started_at` turun, lalu `id` turun) pasien pendaftaran itu dalam `clinicallyViewableBy`, tanpa kunjungan pendaftaran itu; `CalendarVisitHistoryResource`: `id`, `started_at`, `doctor_name`, `branch_name`, `branch_timezone`, `visit_url`, `record` = tujuh field delegable dan `treatment_choices`, atau `null`), `total` (seluruhnya). Tanpa `internal_note`. Dicatat `LogSuperadminMedicalRead` (subjek pasien). Panel pemakainya milik [08-assistant-calendar](../08-assistant-calendar/spec.md). |

### 5.3 Props bersama (`HandleInertiaRequests`)

| Prop | Isi |
|---|---|
| `pendingMedicalChangeRequestsCount` | Jumlah permintaan perubahan `pending` dalam `visibleTo(user)`, hanya bila `reviewAny` (dokter); selain itu 0. Lazy. |
| `pendingDelegationRequestsCount` | Jumlah permintaan delegasi `pending` milik dokter, hanya bila `create` pada `MedicalEditDelegation`; selain itu 0. Lazy. |

Angka ini dipakai badge menu samping ([design/03-layout-navigation](../../design/03-layout-navigation.md)); tab Permintaan memakai sumber yang sama.

## 6. Job/Command/Notification/Scheduler

Tidak ada job, command, atau scheduler di domain ini.

Notifikasi (kelas `app/Notifications/`, saluran `database`; dikirim setelah commit lewat `DB::afterCommit`; isi tanpa nilai klinis; tampilan lonceng dan URL tujuan milik [09-notifications](../09-notifications/backend.md)):

| Kelas | Penerima | Dipicu oleh | Payload |
|---|---|---|---|
| `MedicalChangeRequestSubmitted` | pengguna dokter pemilik kunjungan | `RequestMedicalRecordChange` | `change_request_id`, `patient_name`, `status`, `message` |
| `MedicalChangeRequestReviewed` | pengaju (asisten) | `ApproveMedicalChangeRequest`, `RejectMedicalChangeRequest` | `change_request_id`, `patient_name`, `status`, `message` |
| `DelegationRequestSubmitted` | pengguna dokter yang diminta | `RequestMedicalEditDelegation` | `delegation_request_id`, `assistant_name`, `status`, `message` |
| `DelegationRequestReviewed` | asisten pengaju | `ApproveMedicalEditDelegationRequest`, `RejectMedicalEditDelegationRequest` | `delegation_request_id`, `assistant_name`, `status`, `message` |
| `FollowUpScheduled` | pemilik akun pasien (bila ada) | `SaveFollowUp` (dibuat, diubah, dibatalkan; bukan saat selesai) | `follow_up_id`, `patient_name`, `status`, `message` |

Notifikasi permintaan delegasi untuk dokter membuka `/staff/delegations?tab=permintaan` hanya bagi pengguna yang lolos `viewAny`; pemetaan URL lengkap di [09-notifications](../09-notifications/backend.md).

Audit (`activity()`) ditulis oleh Action di §3; kelompok dan aksinya di [spec.md §4.14](spec.md#414-audit-dan-jejak-medis).

## 7. Kode galat & pesan

Galat validasi berbentuk 422 dengan kunci pesan di `lang/id/`. Teks toast sukses ditampilkan lewat `Inertia::flash('toast', ...)`.

### 7.1 Kode tanpa nama (HTTP)

| Kode | Arti di domain ini |
|---|---|
| 403 | tanpa izin atau peran (mis. Superadmin, Admin, asisten pada tindak lanjut) |
| 404 | di luar lingkup (dokter lain, asisten tanpa penugasan aktif, berkas tersembunyi bagi pasien, kunjungan pasien lain, berkas fisik hilang) |
| 422 | validasi atau aturan bisnis (tabel di bawah) |

### 7.2 Pesan (`lang/id/medical-records.php`)

| Kunci | Teks |
|---|---|
| `saved` | Catatan medis :name berhasil disimpan. |
| `visibility_shown` | Bagian :field untuk :name sekarang terlihat oleh pasien. |
| `visibility_hidden` | Bagian :field untuk :name disembunyikan dari pasien. |
| `visibility_internal_note` | Catatan internal tidak pernah dapat ditampilkan kepada pasien. |
| `visibility_record_unavailable` | Catatan medis kunjungan ini belum tersedia. Simpan catatan medis terlebih dahulu agar pengaturan tampilan dapat disimpan. |
| `field_not_delegated` | Anda tidak memiliki izin delegasi untuk mengubah :field. |
| `treatment_inactive` | Tindakan :names sudah tidak aktif. Lepas pilihan itu, lalu simpan lagi. |
| `treatment_unavailable` | Tindakan yang dipilih tidak tersedia. |
| `version_conflict` | Catatan sudah diubah orang lain. Salin isian Anda bila masih diperlukan, lalu muat ulang. |
| `version_missing` | Versi catatan tidak ikut terkirim. Muat ulang halaman, lalu simpan lagi. |
| `change_request_invalid_field` | Field perubahan yang dipilih tidak valid. |
| `change_request_record_unavailable` | Catatan medis kunjungan ini belum tersedia. Minta dokter menyimpan catatan medis terlebih dahulu. |
| `change_request_no_changes` | Tidak ada perubahan catatan medis yang diajukan. |
| `change_request_delegated` | Semua perubahan ini sudah tercakup delegasi. Silakan simpan catatan medis langsung. |
| `change_request_already_reviewed` | Permintaan perubahan ini sudah diputuskan. |
| `change_request_condition_unavailable` | Kondisi gigi pada permintaan ini sudah tidak tersedia. Minta asisten mengajukan ulang. |
| `change_request_treatment_unavailable` | Tindakan pada permintaan ini sudah tidak tersedia. Minta asisten mengajukan ulang. |
| `change_request_submitted` | Permintaan perubahan catatan medis untuk :name berhasil diajukan. |
| `change_request_approved` | Permintaan perubahan catatan medis untuk :name berhasil disetujui. |
| `change_request_rejected` | Permintaan perubahan catatan medis untuk :name berhasil ditolak. |
| `change_request_conflict` | Catatan medis :name telah berubah. Permintaan ditandai konflik; asisten perlu mengajukan ulang. (toast tipe `warning`) |
| `change_request_submitted_notification`, `change_request_approved_notification`, `change_request_rejected_notification`, `change_request_conflict_notification` | Teks notifikasi; lihat berkas lang. |
| `summary_pdf_*` | Teks berkas PDF ringkasan (judul, "Dokumen internal klinik", label kolom, "Dicetak oleh :name pada :datetime"); lihat §8. |

Pesan odontogram dan periodontal pada berkas yang sama (`odontogram_*`, `periodontal_*`, `odontogram_saved`) milik [07](../07-odontogram/backend.md#7-kode-galat--pesan).

### 7.3 Pesan (`lang/id/medical-files.php`)

| Kunci | Teks |
|---|---|
| `uploaded` | :count lampiran untuk :name berhasil diunggah. |
| `files_required` | Pilih minimal satu file untuk diunggah. |
| `upload_failed` | File ke-:position gagal diunggah. Coba lagi. |
| `invalid_type` | File ke-:position harus berupa JPG, JPEG, PNG, atau PDF. |
| `too_large` | File ke-:position tidak boleh lebih dari :size MB. |
| `file_visibility_shown` | Lampiran :file untuk :name sekarang terlihat oleh pasien. |
| `file_visibility_hidden` | Lampiran :file untuk :name disembunyikan dari pasien. |
| `visibility_required` | Pilih terlihat atau tersembunyi untuk lampiran ini. |

### 7.4 Pesan (`lang/id/follow-ups.php`)

| Kunci | Teks |
|---|---|
| `created` | Jadwal kontrol :name berhasil dibuat. |
| `saved` | Jadwal kontrol :name berhasil disimpan. |
| `due_on_or_note_required` | Isi tanggal kontrol atau saran kontrol. |
| `due_on_past` | Tanggal kontrol tidak boleh sebelum hari ini. |
| `final` | Tindak lanjut yang sudah selesai atau dibatalkan tidak dapat diubah. |
| `created_notification`, `updated_notification`, `cancelled_notification` | "Jadwal kontrol untuk :name telah dibuat.", "… telah diubah.", "… dibatalkan." |

### 7.5 Pesan (`lang/id/delegations.php`)

| Kunci | Teks |
|---|---|
| `expired` | Kedaluwarsa |
| `granted` | Delegasi edit untuk :name berhasil diberikan. |
| `revoked` | Delegasi edit untuk :name berhasil dicabut. |
| `assistant_unavailable` | Asisten ini tidak memiliki penugasan aktif di cabang tersebut. |
| `already_revoked` | Delegasi ini sudah dicabut. |
| `internal_note_not_allowed` | Catatan internal tidak dapat didelegasikan. |
| `fields_required` | Pilih minimal satu field, atau izinkan mengatur apa yang dilihat pasien. |
| `request_assignment_unavailable` | Anda tidak memiliki penugasan aktif dengan dokter di cabang tersebut. |
| `review_assignment_unavailable` | Penugasan asisten di cabang ini sudah tidak aktif. |
| `request_pending_exists` | Permintaan Anda masih menunggu jawaban dokter. |
| `request_already_reviewed` | Permintaan delegasi ini sudah diputuskan. |
| `request_submitted` | Permintaan delegasi edit berhasil diajukan. |
| `request_approved` | Permintaan delegasi edit untuk :name berhasil disetujui. |
| `request_rejected` | Permintaan delegasi edit untuk :name berhasil ditolak. |
| `request_submitted_notification`, `request_approved_notification`, `request_rejected_notification` | Teks notifikasi; lihat berkas lang. |

Pesan validasi tanggal berakhir (`validation.custom.valid_until.after` dan `.before_or_equal`, `validation.custom.requested_valid_until.after` dan `.before_or_equal`; batas: "Berlaku sampai paling lama 30 hari dari sekarang.") dan pesan validasi umum ada di `lang/id/validation.php`.

### 7.6 Pesan 422 per aturan

| Aturan | Kunci/kolom galat | Pesan |
|---|---|---|
| Simpan di luar delegasi | per field | `field_not_delegated` |
| Tindakan yang baru dipilih sudah nonaktif (nama dipisah koma) | `treatment_ids` | `treatment_inactive` |
| Tindakan yang dipilih milik cabang lain atau tidak ada; didahulukan dan tanpa nama | `treatment_ids` | `treatment_unavailable` |
| Visibilitas `internal_note` | `field` | `visibility_internal_note` |
| Visibilitas tanpa catatan | `field` | `visibility_record_unavailable` |
| Ajukan perubahan tanpa catatan, tanpa beda, sudah tercakup delegasi, field tidak sah | `change_request` | kunci `change_request_*` terkait |
| Putuskan permintaan yang sudah diputuskan | `change_request` | `change_request_already_reviewed` |
| Setujui dengan kondisi gigi tak aktif | `change_request` | `change_request_condition_unavailable` |
| Setujui dengan tindakan tambahan yang sudah nonaktif | `change_request` | `change_request_treatment_unavailable` |
| Ajukan tambahan tindakan yang nonaktif, milik cabang lain, atau tidak ada | `proposed_values.treatment_ids` | `treatment_inactive`, `treatment_unavailable` |
| Tindak lanjut final, kosong, tanggal lampau | `status` atau `due_on` | `final`, `due_on_or_note_required`, `due_on_past` |
| Delegasi: penugasan tak aktif | `assistant_user_id` | `assistant_unavailable` |
| Delegasi: sudah dicabut | `delegation` | `already_revoked` |
| Permintaan delegasi: penugasan tak aktif saat mengajukan | `doctor_id` | `request_assignment_unavailable` |
| Permintaan delegasi: penugasan tak aktif saat menyetujui | `delegation_request` | `review_assignment_unavailable` |
| Permintaan delegasi: sudah diputuskan | `delegation_request` | `request_already_reviewed` |
| Lampiran | `files.*` | `files_required`, `upload_failed`, `invalid_type`, `too_large` |
| Simpanan klinis dengan versi berbeda ([spec.md §4.18](spec.md#418-cek-versi-pada-simpanan-klinis)) | `base_version` | `version_conflict` |
| Simpanan klinis tanpa versi yang sah | `base_version` | `version_missing` |
| Masa berlaku izin edit lebih dari 30 hari ([spec.md §4.7](spec.md#47-delegasi-edit-medis)) | `valid_until` atau `requested_valid_until` | `validation.custom.*.before_or_equal` |
| Permintaan izin edit baru saat masih ada yang menunggu ([spec.md §4.8](spec.md#48-permintaan-delegasi-asisten)) | `doctor_id` | `request_pending_exists` |

## 8. Path kode

| Hal | Path |
|---|---|
| Route | `routes/staff.php`, `routes/web.php` |
| Cek versi simpanan klinis | `app/Support/ClinicalVersion.php` |
| Pilihan tindakan dan ulangan deadlock | `app/Support/{TreatmentChoices,DeadlockRetry}.php` |
| Permintaan yang hanya meminta notifikasi | `app/Support/NotificationOnlyReload.php` |
| Controller petugas | `app/Http/Controllers/Staff/` (`VisitController`, `MedicalRecordController`, `MedicalRecordVisibilityController`, `MedicalChangeRequestController`, `MedicalFileController`, `FollowUpController`, `DelegationController`, `DelegationRequestController`, `VisitSummaryPdfController`, `CalendarVisitHistoryController`) |
| Controller pasien dan bersama | `app/Http/Controllers/Patient/{VisitHistoryController,FollowUpController}.php`, `app/Http/Controllers/MedicalFileDownloadController.php` |
| FormRequest | `app/Http/Requests/Staff/` (kelas di §2); `PatientSearchListRequest` di `app/Http/Requests/` |
| Action | `app/Actions/MedicalRecords/`, `app/Actions/MedicalFiles/`, `app/Actions/Assistants/{Grant,Revoke,Request,Approve,Reject}MedicalEditDelegation*.php`, `app/Actions/Assistants/RevokeAssignment.php`, `app/Actions/Numbering/ReserveNextNumber.php`, `app/Actions/Patients/CreatePatient.php` |
| Policy | `app/Policies/{VisitPolicy,MedicalFilePolicy,MedicalChangeRequestPolicy,MedicalEditDelegationPolicy,MedicalEditDelegationRequestPolicy,FollowUpPolicy}.php`; `MedicalFilePolicy` didaftarkan untuk `Media` di `AppServiceProvider` |
| Model | `app/Models/{Visit,MedicalRecord,MedicalRecordTreatment,MedicalRecordVisibility,MedicalChangeRequest,MedicalEditDelegation,MedicalEditDelegationRequest,FollowUp}.php` |
| Enum | `app/Enums/{MedicalRecordField,MedicalReadSource,ChangeRequestStatus,DelegationStatus,DelegationRequestStatus,FollowUpStatus}.php` |
| Resource | `app/Http/Resources/{StaffVisit,StaffMedicalRecord,StaffVisibility,StaffMedicalFile,StaffPatientMedicalFile,StaffFollowUp,StaffVisitHistory,StaffVisitSummary,StaffMedicalChangeRequest,StaffDelegation,StaffDelegationRequest,AssistantDelegation,DelegationAssistantOption,DelegationDoctorOption,DelegationRequestPrefill,CalendarVisitHistory,PatientVisit,PatientVisitList,PatientFollowUp,PatientMedicalFile,MedicalChangeRequestFilters,PendingMedicalChangeRequestsCount,PendingDelegationRequestsCount}Resource.php` |
| Notifikasi | `app/Notifications/{MedicalChangeRequestSubmitted,MedicalChangeRequestReviewed,DelegationRequestSubmitted,DelegationRequestReviewed,FollowUpScheduled}.php` |
| PDF | `resources/views/pdf/visit-summary.blade.php` (A4 potret, monokrom, font DejaVu Sans; format dan isi di [spec.md §4.12](spec.md#412-pdf-ringkasan-kunjungan)) |
| Konfigurasi | `config/clinic.php` (`medical_file_max_kilobytes = 10240`, `timezone`), `config/filesystems.php` (disk `medical`, baris 51–58) |
| Bahasa | `lang/id/{medical-records,medical-files,follow-ups,delegations}.php` |
| Penyimpanan | disk `medical`: `storage/app/private/medical`; cadangan saat produksi wajib diatur, prosedur di [07-environments](../../07-environments.md) (bagian Produksi) |

## 9. Bank tindakan

Aturan bisnis: [spec-bank-tindakan.md](spec-bank-tindakan.md). Tabel dan kunci: [data.md §6](data.md#6-bank-tindakan).

### 9.1 Route (`routes/admin.php`, awalan URL `/admin`, awalan nama `admin.`, middleware `auth`)

| Nama | Metode dan URL | Controller |
|---|---|---|
| `admin.treatments.index` | GET `/admin/treatments` | `Admin\TreatmentController@index` |
| `admin.treatments.store` | POST `/admin/treatments` | `Admin\TreatmentController@store` |
| `admin.treatments.update` | PATCH `/admin/treatments/{treatment}` | `Admin\TreatmentController@update` |

Tidak ada route hapus. `store` dan `update` kembali ke `admin.treatments.index` dengan toast lewat `Inertia::flash`.

### 9.2 FormRequest (`app/Http/Requests/Admin/`)

`name` dirapikan dengan `Str::squish` sebelum validasi.

| Kelas | Gate | Isian |
|---|---|---|
| `IndexTreatmentRequest` | `viewAny` | `branch_id` opsional; Superadmin: id cabang yang ada; Admin cabang: tidak boleh diisi |
| `StoreTreatmentRequest` | `create` | `name` wajib, teks, maks 100. `branch_id`: Superadmin tidak boleh mengisinya; Admin cabang wajib, harus cabang aktif yang ia pegang, dan terisi otomatis bila ia hanya memegang satu cabang aktif. Cabang yang tidak ia pegang, cabang nonaktif, dan id yang tidak ada mendapat galat yang sama. `code` dan `is_active` tidak diterima |
| `UpdateTreatmentRequest` | `update` (`Gate::inspect`, sehingga 403 dan 404 berbeda) | `name` opsional, wajib bila dikirim, maks 100; untuk tindakan bawaan tidak boleh dikirim, termasuk kosong. `is_active` opsional, wajib boolean bila dikirim. `branch_id` dan `code` tidak boleh dikirim, termasuk kosong |

### 9.3 Action (`app/Actions/Admin/`)

| Action | Isi |
|---|---|
| `CreateTreatment` | kunci klinik, pencarian bentrok, `sort_order` = terbesar + 1, simpan aktif, catatan `create_treatment` |
| `UpdateTreatment` | kunci klinik, baca ulang baris dengan kunci; nilai sama = tanpa tulis; bila hasilnya aktif dan nama atau status berubah, pencarian bentrok; catatan `update_treatment` |
| `SyncBuiltInTreatments` | menerima daftar bawaan yang sudah diperiksa; menambah kode yang belum ada, memasukkan yang bentrok dalam keadaan nonaktif, mengembalikan daftar bentrok; tanpa catatan aktivitas |

Ketiganya mengulang transaksinya bila deadlock ([data.md §6.3](data.md#63-transaksi--locking)).

Pencarian bentrok berada di satu tempat yang dipakai ketiganya. Bentrok pada `CreateTreatment` dan `UpdateTreatment` menjadi `ValidationException`: kunci `name` untuk tindakan baru atau nama yang berubah, `is_active` bila hanya mengaktifkan kembali. Pelanggaran indeks unik tidak ditangkap, sebab hanya terjadi bila ada jalur yang tidak mengunci. Teks ada di `lang/id/treatments.php`.

### 9.4 Policy (`TreatmentPolicy`)

| Kemampuan | Superadmin | Admin cabang | Lainnya |
|---|---|---|---|
| `viewAny` | ya | ya | 403 |
| `create` | ya | ya bila memegang minimal satu cabang aktif | 403 |
| `update` | ya | tindakan cabang yang ia pegang: ya; tindakan cabang lain: 404; tindakan semua cabang: 403 | 403 |

Superadmin = role `superadmin` dan `settings.manage`. Admin cabang = role `admin`, `branches.manage`, dan memegang minimal satu cabang; syarat cabang diperiksa di Policy sendiri karena `Gate::before` tidak menolak akun admin yang juga dokter atau asisten.

### 9.5 Props Inertia (halaman `admin/treatments`)

| Prop | Isi |
|---|---|
| `treatments` | seluruh daftar dalam lingkup pemakai, urut `sort_order` lalu `id`; tiap baris (`TreatmentResource`): `id`, `name`, `origin`, `branch` (`null` atau `{id, name}`), `is_active`, `can_rename`, `can_update` |
| `filters.branch_id` | cabang yang disaring Superadmin, atau `null` |
| `filter_branches` | Superadmin: semua cabang urut `id` (`{id, name}`); Admin cabang: kosong |
| `create_branches` | Admin cabang: cabang aktif yang ia pegang (`{id, name}`); Superadmin: kosong |
| `can_create` | Superadmin: selalu benar; Admin cabang: benar bila memegang minimal satu cabang aktif |

`can_update` berarti Policy mengizinkan `update`; `can_rename` berarti `can_update` dan bukan tindakan bawaan.

### 9.6 Path kode

| Hal | Path |
|---|---|
| Controller, FormRequest, Action | `app/Http/Controllers/Admin/TreatmentController.php`, `app/Http/Requests/Admin/`, `app/Actions/Admin/` |
| Policy, Model, Enum, Resource | `app/Policies/TreatmentPolicy.php`, `app/Models/Treatment.php`, `app/Enums/TreatmentOrigin.php`, `app/Http/Resources/TreatmentResource.php` |
| Data dan bahasa | `database/seeders/{TreatmentSeeder.php,data/treatments.json}`, `database/factories/TreatmentFactory.php`, `lang/id/treatments.php` |
