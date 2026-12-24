# 07-odontogram — backend

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: route, validasi, Action, Policy, props Inertia, pesan galat, dan path kode sisi Laravel untuk odontogram, data periodontal, jenis gigi, dan katalog kondisi gigi. |
| Sumber kebenaran | `routes/staff.php:47–50`, `routes/admin.php:29–31`, `app/Http/Controllers/Staff/{Odontogram,PatientDentition,Periodontal,ToothHistory}Controller.php`, `app/Http/Controllers/Admin/ToothConditionController.php`, `app/Actions/MedicalRecords/SaveOdontogram.php`, `app/Actions/Periodontal/`, `app/Actions/Admin/{Create,Update}ToothCondition.php`, `app/Policies/{VisitPolicy,ToothConditionPolicy}.php`, `app/Support/{OdontogramEntries,LatestOdontogram,ToothHistory,PeriodontalMeasurements,DentitionSuggestion,FdiTooth}.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) · [data.md](data.md) · [ui.md](ui.md) · [tests.md](tests.md) · [../06-clinical-records/backend.md](../06-clinical-records/backend.md) §3 Action dan §4 Policy & otorisasi (kunjungan, delegasi, permintaan perubahan) · [../02-access-organization/spec.md](../02-access-organization/spec.md) §4 Aturan bisnis (role, permission, penugasan asisten) |

## 1. Route

Semua route berada di grup `auth`; middleware global memeriksa sandi sementara, persetujuan data berlaku, dan penyelesaian onboarding asisten sebelum controller (`bootstrap/app.php:33–43`). Tamu dialihkan ke login.

### 1.1 Staf (kunjungan)

| Nama | Metode + URL | Controller@aksi | Gerbang route | Keterangan |
|---|---|---|---|---|
| `staff.visits.odontogram.update` | `PUT /staff/visits/{visit}/odontogram` | `Staff\OdontogramController@update` | `->can('updateOdontogram', 'visit')` | Mengganti seluruh set entri odontogram kunjungan. `routes/staff.php:47` |
| `staff.visits.odontogram.history` | `GET /staff/visits/{visit}/odontogram/{tooth}/history` | `Staff\ToothHistoryController@show` | `->can('view', 'visit')`; `{tooth}` dibatasi `whereIn` ke nomor FDI sah | Riwayat satu gigi pasien, jawaban JSON (§5.6). Nomor di luar FDI 404. `routes/staff.php:48` |
| `staff.visits.periodontal.update` | `PUT /staff/visits/{visit}/periodontal/{tooth}` | `Staff\PeriodontalController@update` | `->can('updateOdontogram', 'visit')`; `{tooth}` dibatasi `whereIn` ke nomor FDI sah (`FdiTooth::numbers()`) | Mengganti ukuran periodontal satu gigi. Nomor di luar FDI tidak cocok dengan route (404). `routes/staff.php:49` |
| `staff.visits.dentition.update` | `PUT /staff/visits/{visit}/dentition` | `Staff\PatientDentitionController@update` | `->can('updateOdontogram', 'visit')` | Menyimpan atau mencabut pilihan jenis gigi pasien. `routes/staff.php:50` |

Halaman yang memuat props odontogram: `staff.visits.show` (`GET /staff/visits/{visit}`, milik [06-clinical-records](../06-clinical-records/backend.md) §1 Route). Satu-satunya route baca terpisah untuk odontogram adalah riwayat satu gigi (§5.6).

Pengajuan perubahan odontogram oleh asisten memakai route permintaan perubahan milik 06 (`staff.visits.medical-record.change-requests.store`, `staff.change-requests.approve`/`reject`) dengan kunci `proposed_values.odontogram`; lihat §3.5.

### 1.2 Portal pasien

| Nama | Metode + URL | Gerbang | Keterangan |
|---|---|---|---|
| `patient.visits.show` | `GET /visits/{visit}` | `->can('viewOwn', 'visit')` | Memuat odontogram hanya-baca bila ditandai terlihat. `routes/web.php:69`; controller `Patient\VisitHistoryController@show` |

Daftar `patient.visits.index` tidak pernah memuat odontogram (`PatientVisitListResource.php:10`).

### 1.3 Admin (katalog kondisi gigi)

| Nama | Metode + URL | Controller@aksi | Gerbang | Keterangan |
|---|---|---|---|---|
| `admin.tooth-conditions.index` | `GET /admin/tooth-conditions` | `Admin\ToothConditionController@index` | `Gate::authorize('viewAny', ToothCondition::class)` di controller (`ToothConditionController.php:22`) | Halaman `admin/tooth-conditions`. `routes/admin.php:29` |
| `admin.tooth-conditions.store` | `POST /admin/tooth-conditions` | `@store` | `authorize()` FormRequest → `can('create', ToothCondition::class)` | `routes/admin.php:30` |
| `admin.tooth-conditions.update` | `PATCH /admin/tooth-conditions/{toothCondition}` | `@update` | `authorize()` FormRequest → `Gate::allows('update', …)` | `routes/admin.php:31` |

Route admin tidak memakai `->can()`; gerbang ada di controller dan FormRequest. Tidak ada route hapus: `DELETE` pada URL ini menghasilkan 405. Prefiks dan nama grup: `admin.` (`routes/admin.php:22`).

## 2. FormRequest

| Kelas | Aturan | Catatan |
|---|---|---|
| `Staff\SaveOdontogramRequest` | `entries`: `present`, `array`. Per entri: `tooth_number` wajib integer dan nomor FDI sah; `surface` boleh null, string, salah satu dari 10 nilai permukaan (lima `ToothSurface` + lima `AdditionalToothSurface`); `tooth_condition_id` wajib integer dan ada di `tooth_conditions` dengan `is_active = true`; `note` boleh null, string, maks 255. Setelah validasi: pasangan (`tooth_number`, `surface`) tidak boleh ganda; permukaan kelas 4 hanya untuk gigi depan. `base_version`: aturan cek versi ([06 §3.5](../06-clinical-records/backend.md#35-cek-versi-simpanan-klinis)). | Aturan entri dari satu tempat, `OdontogramEntries::rules/messages/addEntryErrors` (`app/Support/OdontogramEntries.php:24–74`), dipakai bersama pengajuan perubahan asisten (`proposed_values.odontogram`, opsional) dan persetujuan dokter. `authorize()` memanggil `Gate::authorize('updateOdontogram', $visit)` (`SaveOdontogramRequest.php:14–19`). |
| `Staff\SavePeriodontalToothRequest` | `sites`: `present`, `array`, maks 6. Per situs: `site` wajib, nilai `PeriodontalSite`, `distinct:strict`; `probing_depth_mm` null atau integer 0–13; `recession_mm` null atau integer −5..12; `bleeding`, `plaque`, `pus`, `tartar` boolean bila ada. `base_version`: aturan cek versi ([06 §3.5](../06-clinical-records/backend.md#35-cek-versi-simpanan-klinis)). | `SavePeriodontalToothRequest.php:23–38`. `authorize()` memakai `Gate::inspect` sehingga 403/404 Policy diteruskan. Set menggantikan seluruh ukuran aktif gigi itu: situs yang tidak dikirim tidak punya baris aktif. |
| `Staff\SetPatientDentitionRequest` | `dentition`: `present`, null atau nilai `Dentition` (`permanent`, `primary`, `mixed`). | `SetPatientDentitionRequest.php:22–25`. `null` = kembali otomatis. |
| `Admin\StoreToothConditionRequest` | `label` wajib, string, maks 100, unik di `tooth_conditions.label`; `symbol` null, string, maks **4**; `color` null, string, cocok `#RRGGBB` (`ToothCondition::COLOR_PATTERN`); `is_active` boolean bila ada (bawaan true). | `StoreToothConditionRequest.php:17–25`. `code` dan `sort_order` tidak dapat dikirim; kunci sisipan diabaikan oleh Action. |
| `Admin\UpdateToothConditionRequest` | Sama dengan Store, semuanya `sometimes`; keunikan label mengabaikan baris yang diubah. | `UpdateToothConditionRequest.php:18–29`. Kiriman parsial mempertahankan field yang tidak dikirim; `symbol`/`color` boleh dikosongkan. |

## 3. Action

### 3.1 `Actions\MedicalRecords\SaveOdontogram`
Satu-satunya penulis `odontogram_entries`. Konstanta `FIELD = 'odontogram'` = nama field odontogram pada delegasi dan permintaan perubahan (`SaveOdontogram.php:18`).
- `handle(Visit, entries, actor, baseVersion)`: dalam transaksi, mengunci kunjungan, mengotorisasi ulang `updateOdontogram`, membandingkan `base_version` dengan `visits.odontogram_version` ([spec.md](spec.md) §4.11), menentukan metode (`delegation` beserta `delegation_ids` dan `giver_user_id` bila pelaku bertindak sebagai asisten pada kunjungan itu, `VisitPolicy::actsAsAssistant`, termasuk akun dokter sekaligus asisten di praktik penugasannya; selain itu `direct`), lalu memanggil `replace` (`SaveOdontogram.php:24–37`). Mengembalikan kunjungan dengan pasien (dipakai untuk nama di toast dan versi hasil simpan).
- `replace(Visit, entries, actor, method)`: mengganti set aktif ([data.md](data.md) §2.2). Mengembalikan `false` tanpa tulis, tanpa naik versi, dan tanpa audit bila set kanonik sama dengan set aktif. Perubahan menaikkan `visits.odontogram_version` tanpa mengubah kolom lain kunjungan, termasuk `updated_at`. Tidak membandingkan versi. Entri lama ditandai hanya bila set aktif tidak kosong ([data.md](data.md) §3). Dipakai juga oleh persetujuan permintaan perubahan dengan metode `approval` (`SaveOdontogram.php:48–72`). Simpan odontogram tidak mengubah versi catatan medis dan tidak membuat catatan medis.
- `delegationContext(Visit, actor)`: membaca ulang delegasi berlaku (`MedicalEditDelegation::effectiveFor`) dengan kunci, menyaring yang `allowed_fields`-nya memuat `odontogram`, dan melempar `AuthorizationException` bila kosong (`SaveOdontogram.php:79–92`).

### 3.2 `Actions\Periodontal\SavePeriodontalTooth`
`handle(Visit, toothNumber, data, actor): int`, `data` = hasil validasi (`base_version`, `sites`). Mengunci kunjungan, mengotorisasi ulang, membaca baris versi gigi itu tanpa kunci baris (semua penulisnya sudah memegang kunci kunjungan) dan membandingkannya dengan `base_version` (tanpa baris = 0), lalu membandingkan set kanonik situs gigi itu dengan set aktif; tanpa perbedaan mengembalikan versi sekarang tanpa tulis dan tanpa audit. Bila beda: metode `direct` atau `delegation` (via `delegationContext`), tandai ukuran aktif gigi itu diganti (bila ada), sisipkan baris baru, naikkan versi gigi, audit `save_periodontal`, kembalikan versi baru (`SavePeriodontalTooth.php:22–71`). Bentuk kanonik dan urutan situs: `PeriodontalMeasurements::canonical` (`app/Support/PeriodontalMeasurements.php:30–46`).

### 3.3 `Actions\Periodontal\SetPatientDentition`
`handle(Visit, ?Dentition, actor)`. Mengunci kunjungan, mengotorisasi ulang, mengunci baris `patients`, memeriksa delegasi untuk non-dokter, lalu `firstOrNew` + `fill` + `save` pada preferensi dan menulis audit. **Setiap simpan menulis dan mengaudit, termasuk nilai yang sama**; `set_by_user_id` diperbarui setiap kali (`SetPatientDentition.php:17–36`). Log audit: `patients`, aksi `update_patient_dentition` (`SetPatientDentition.php:33–35`).

**Aturan yang disetujui:** aksi ini dicatat di kelompok jejak medis yang tidak dibersihkan ([spec.md](spec.md) §4.8). **Keadaan kode sekarang:** masih ke log `patients` (`SetPatientDentition.php:33`). Belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md).

### 3.4 `Actions\Admin\CreateToothCondition` dan `UpdateToothCondition`
- Create: hanya `label`, `symbol`, `color`, `is_active` yang dipakai. `code` dibuat dari label: huruf kecil ASCII, selain huruf/angka menjadi `_`, dipotong 40; label tanpa huruf/angka memakai dasar `kondisi`; bentrok diberi akhiran `_2`, `_3`, … tanpa melewati 40 karakter (`CreateToothCondition.php:13–57`). `sort_order` = maks + 1 (0 bila tabel kosong). `color` disimpan huruf besar. Audit `create_tooth_condition` (properti `code`, `before` null, `after`).
- Update: `code` dan `sort_order` tidak pernah berubah. Nilai yang sama dengan yang tersimpan (termasuk beda huruf besar/kecil pada warna) tidak menulis, tidak mengubah `updated_at`, dan tidak mengaudit (`UpdateToothCondition.php:18–39`). Audit `update_tooth_condition` (`before`/`after` dari `ToothCondition::auditValues`: `label`, `symbol`, `color`, `is_active`).
- Tidak ada Action hapus.

### 3.5 Jalur permintaan perubahan odontogram (milik 06)
Aturan permintaan dan persetujuan dimiliki [06-clinical-records/backend.md](../06-clinical-records/backend.md) §3 Action; bagian yang menyentuh odontogram:
- Pengajuan: `proposed_values.odontogram` berisi daftar entri LENGKAP pengganti dengan aturan validasi yang sama dengan simpan; snapshot `before_values.odontogram` = entri aktif kunjungan dalam urutan kanonik (gigi naik, `surface` null dulu lalu urutan enum); kunci odontogram hanya ikut bila set pengganti berbeda dari set aktif (`RequestMedicalRecordChange.php:36–43`); cakupan delegasi memuat `odontogram` sebagai field yang boleh didelegasikan (`:78`).
- Persetujuan: konflik bila entri aktif kunjungan berbeda dari snapshot pengajuan, walau versi catatan sama (`ApproveMedicalChangeRequest.php:44–47`); kondisi dicek ulang aktif saat menerapkan, bila tidak 422 pada kunci `change_request` dan permintaan tetap tertunda (`:68–70,120–126`); penerapan lewat `SaveOdontogram::replace` dengan metode `approval` (`:94–96`) sehingga audit odontogram terpisah dari audit teks catatan.
- Data periodontal dan jenis gigi tidak punya jalur permintaan perubahan; hanya simpan langsung oleh dokter pemilik atau asisten berdelegasi (§4). Pengajuan perubahan periodontal oleh asisten adalah hal terbuka ([spec.md](spec.md) §8).

### 3.6 Flash `saved_version`
Sesudah simpan berhasil, termasuk tanpa perubahan, `OdontogramController` dan `PeriodontalController` mengirim flash `saved_version` lewat `ClinicalVersion::flashSaved` ([06 §3.5](../06-clinical-records/backend.md#35-cek-versi-simpanan-klinis)). Bentuknya selalu lima kunci:

| Kunci | Odontogram | Periodontal |
|---|---|---|
| `kind` | `odontogram` | `periodontal` |
| `visit_id` | id kunjungan | id kunjungan |
| `tooth_number` | `null` | nomor gigi yang disimpan |
| `follow_up_id` | `null` | `null` |
| `version` | `visits.odontogram_version` sesudah simpan | versi gigi sesudah simpan |

## 4. Policy & otorisasi

### 4.1 `VisitPolicy::updateOdontogram`
Satu Policy untuk tiga jalur tulis (odontogram, periodontal, jenis gigi): `VisitPolicy.php:20–23` → `updateByDoctorOrDelegate($user, $visit, ['odontogram'])` (`:59–70`).

| Pelaku | Hasil | Sumber |
|---|---|---|
| Superadmin | 403 | `VisitPolicy.php:61–63` |
| Dokter pemilik kunjungan (`doctors.user_id` = pengguna) dengan izin `medical-records.edit` | boleh; tetap berlaku setelah kunjungan selesai atau praktik nonaktif | `:72–80` |
| Dokter tanpa izin `medical-records.edit` | 403 | `:74–76` |
| Dokter yang bukan pemilik kunjungan dan tidak bertindak sebagai asisten pada kunjungan itu | 404 | `:79` |
| Asisten dalam lingkup (peran asisten, izin `medical-records.view`, penugasan aktif ke dokter dan cabang kunjungan), termasuk akun dokter sekaligus asisten di praktik penugasannya (`actsAsAssistant`, `:87–91`), dengan minimal satu delegasi berlaku yang memuat `odontogram` | boleh | `:110–118` |
| Asisten tanpa delegasi `odontogram` berlaku, atau di luar penugasan | 403 | `:110–118` |
| Admin, pasien, peran lain | 403 | `:61–70` |

- Delegasi diperiksa dua kali: di Policy (ada delegasi memuat `odontogram`) dan di Action setelah kunci kunjungan (`delegationContext`, §3.1).
- Ketiga jalur simpan mensyaratkan Policy ini di tiga lapis: route, FormRequest, dan Action.
- Lingkup asisten (hanya pasangan dokter + cabang dari undangan) dan model izin: [02-access-organization/spec.md](../02-access-organization/spec.md) §4 Aturan bisnis. Delegasi hak edit: [06-clinical-records](../06-clinical-records/spec.md) §4 Aturan bisnis.
- Membaca odontogram mengikuti Policy `view` kunjungan (milik 06); baca oleh dokter lain dan oleh Superadmin dicatat (§5.1).

### 4.2 `ToothConditionPolicy` (katalog kondisi gigi)

`viewAny`, `create`, dan `update` semuanya memeriksa role `superadmin` dan izin `settings.manage` (`app/Policies/ToothConditionPolicy.php`). Tanpa role atau izin: 403. Item menu "Kondisi gigi" ditampilkan bila pengguna punya izin `settings.manage` (`resources/js/components/nav-items.ts:206–212`).

**Aturan yang disetujui (kesepakatan hak akses):** mengelola kondisi gigi hanya Superadmin: peran `superadmin` dan izin `settings.manage` tetap diperiksa. Izin langsung per akun (di luar peran) dihapus; hak hanya dari peran. Izin `settings.manage` hanya dipegang peran `superadmin` di seeder (`database/seeders/RoleAndPermissionSeeder.php:36`).

**Keadaan kode:**
- `ToothConditionPolicy` memeriksa role `superadmin` dan izin `settings.manage`; Superadmin tanpa izin `settings.manage` ditolak (tidak ada bypass peran) dan akun non-Superadmin ditolak 403.
- Izin langsung per akun tidak ada: `UpdateUserAccess` hanya mengatur role dan cabang Admin, dan izin yang dulu diberikan langsung dilepas satu kali oleh migration berjejak audit. Pemilik aturan model hak akses: [02-access-organization/spec.md](../02-access-organization/spec.md).

### 4.3 Kode status (aturan umum)
Tanpa izin atau peran = 403; di luar lingkup (data yang pengguna tidak berhak tahu keberadaannya) = 404 ([04-security-privacy.md](../../04-security-privacy.md) §Otorisasi berlapis). Untuk penyimpanan di domain ini: dokter yang bukan pemilik kunjungan → 404; asisten tanpa delegasi, Superadmin, Admin, pasien → 403; kunjungan tidak ada → 404.

## 5. Resource & props Inertia

### 5.1 Halaman kunjungan staf (`staff/visits/show`)

Tiga props odontogram dikirim bersama props kunjungan (`app/Http/Controllers/Staff/VisitController.php:34–66`). Hak `can.update` dihitung sekali dari Policy `updateOdontogram` dan dipakai ketiganya.

**`odontogram`** — `StaffOdontogramResource` (`app/Http/Resources/StaffOdontogramResource.php:30–51`):

| Kunci | Isi |
|---|---|
| `entries` | Entri aktif kunjungan, urut gigi lalu permukaan (seluruh gigi dulu). Per baris: `tooth_number`, `surface` (nilai atau null), `surface_label` ("Seluruh gigi" bila null), `tooth_condition_id`, `condition_label`, `note`. |
| `latest` | Kondisi terakhir (titik awal), format baris sama + `recorded_on` (ISO UTC tanggal kunjungan sumber). Aturan di §5.4. |
| `conditions` | Kondisi **aktif** saja, urut `sort_order` lalu `id`: `id`, `code`, `label`, `symbol`, `color`. |
| `surfaces` | Lima `ToothSurface`: `value`, `label`. |
| `version` | `visits.odontogram_version`; dikirim balik sebagai `base_version`. |
| `can` | `{update: bool}`. |

**`odontogram_detail`** — `OdontogramDetailResource` (`OdontogramDetailResource.php:23–61`):

| Kunci | Isi |
|---|---|
| `additional_surfaces` | Lima `AdditionalToothSurface`: `value`, `label`, `anterior_only`. |
| `periodontal.sites` | Enam situs: `value`, `label_upper` (rahang atas, sisi dalam = "palatal"), `label_lower` (rahang bawah, "lingual"). |
| `periodontal.measurements` | Ukuran aktif semua gigi kunjungan: `tooth_number` + `site`, `probing_depth_mm`, `recession_mm`, `bleeding`, `plaque`, `pus`, `tartar`. |
| `periodontal.limits` | `probing_depth_max` 12, `probing_depth_over` 13, `recession_min` −5, `recession_max` 12. |
| `periodontal.can` | `{update: bool}`. |
| `periodontal.versions` | Daftar `{tooth_number, version}` gigi yang sudah punya penanda, urut `tooth_number`; gigi yang tidak ada di daftar berversi 0. Kunci ini hanya ada bila `periodontal.can.update`. |

**`odontogram_dentition`** — `OdontogramDentitionResource` (`OdontogramDentitionResource.php:19–26`): `preference` (`permanent`/`primary`/`mixed`/null), `suggested` (dari umur) dan `age_years` (keduanya null bila tanggal lahir kosong), `can.update`. Halaman dimuat dengan relasi `patient.dentitionPreference` dan `periodontalMeasurements` (`VisitController.php:37`). Penyimpanan jenis gigi dan periodontal memuat ulang hanya prop `odontogram_dentition` dan `odontogram_detail` (parsial).

### 5.2 Portal pasien (`patient/visits/show`)
- `visit.odontogram` = `null` bila catatan medis kunjungan belum ada atau odontogram tidak ditandai terlihat; selain itu `{entries: [...]}` berisi hanya entri aktif, urut kanonik, dengan `tooth_number`, `surface`, `surface_label`, `condition_label`, `condition_code`, `symbol`, `color`, `note` (`app/Http/Resources/PatientVisitResource.php:46–65`). Tanpa ID internal kondisi, tanpa `latest`, tanpa daftar kondisi.
- `odontogram_detail` hanya dikirim bila `visit.odontogram` bukan null, dengan `can.update = false` (`Patient/VisitHistoryController.php:53–56`), sehingga `periodontal.versions` tidak ada.
- Data periodontal dan jenis gigi mewarisi visibilitas odontogram. Aturan visibilitas dan field tersembunyi: [06-clinical-records/spec.md](../06-clinical-records/spec.md) §4 Aturan bisnis dan [04-security-privacy.md](../../04-security-privacy.md) §Privasi.

### 5.3 Halaman admin kondisi gigi
`admin/tooth-conditions` menerima satu prop `toothConditions` = `ToothConditionResource` untuk **semua** kondisi (aktif dan nonaktif), urut `sort_order` lalu `id` (`ToothConditionController.php:24–28`). Kunci per baris: `id`, `code`, `label`, `symbol`, `color`, `is_active` (`app/Http/Resources/ToothConditionResource.php:15–22`). Halaman tidak berpaginasi dan tidak punya kolom cari: tabel memakai Data Table tanpa paginator, tanpa pilihan baris, dan tanpa urut kolom (`resources/js/components/admin/tooth-condition-table.tsx:117–123`), sehingga seluruh kondisi tampil dalam satu halaman.

### 5.4 Aturan "kondisi terakhir" (`latest`)
`LatestOdontogram::forVisit(Visit, User $viewer)` (`app/Support/LatestOdontogram.php:27–43`):
- Per pasangan (`tooth_number`, `surface`) diambil entri **aktif** dari kunjungan pasien yang sama dengan `started_at` lebih awal dari kunjungan ini (kunjungan ini tidak ikut); peringkat `ROW_NUMBER()` menurut `started_at` terbaru, seri oleh `visits.id` terbesar. Penyaringan entri aktif dilakukan sebelum peringkat.
- Pembaca dokter yang tidak bertindak sebagai asisten pada kunjungan itu: semua dokter dan cabang ikut; pembacaan yang memuat entri dokter lain dicatat oleh `LogCrossDoctorHistoryRead` (sumber `odontogram_latest`) (milik 06).
- Pembaca semua rekam medis (`User::readsAllClinicalRecords`, Superadmin): semua dokter dan cabang ikut; pembacaan tercakup dalam catatan pembukaan halaman (`view_medical_records`, milik 06), bukan `view_cross_doctor_history`.
- Pembaca lain (asisten, termasuk akun dokter sekaligus asisten di praktik penugasannya): hanya kunjungan dengan dokter dan cabang yang sama; tidak dicatat.
- Hasil memuat atribut `source_started_at` dan `source_doctor_id`.

### 5.5 Jenis gigi disarankan
`DentitionSuggestion::forVisit(Visit)` (`app/Support/DentitionSuggestion.php:15–36`): umur kalender pada tanggal kunjungan di zona waktu cabang (jam lahir tidak berpengaruh); di bawah 6 tahun `primary`, 6 sampai di bawah 13 tahun `mixed`, 13 tahun ke atas `permanent`; tanpa `birth_date` → `suggested` dan `age_years` null.

### 5.6 Riwayat satu gigi (JSON)
`ToothHistoryController@show`; aturan isi dan lingkup: [spec.md](spec.md) §4.12. Daftar disusun `ToothHistory::forVisit` (`app/Support/ToothHistory.php`) di atas scope `Visit::scopeToothHistoryReadableBy`; bentuk tiap kunjungan dari `ToothHistoryVisitResource`.

Parameter query `before` (opsional) = ID kunjungan terakhir bagian sebelumnya. Bukan bilangan bulat positif → 422; tidak ditemukan dalam lingkup baca (tidak ada, pasien lain, atau di luar lingkup) → 404.

| Kunci | Isi |
|---|---|
| `tooth_number` | Nomor FDI dari URL. |
| `visits` | Paling banyak `ToothHistory::PAGE_SIZE` (10) kunjungan, `started_at` turun lalu `id` turun. |
| `visits.*` | `id`, `started_at` (ISO UTC), `branch_timezone`, `doctor_name` (`display_name`), `is_current` (kunjungan yang dibuka), `unchanged`, `entries`. |
| `visits.*.entries.*` | `surface`, `surface_label`, `tooth_condition_id`, `condition_label`, `note`; urutan `OdontogramEntries::sortKey` (seluruh gigi dulu). Kosong bila `unchanged` atau gigi itu tidak dicatat di kunjungan itu. |
| `next_before` | ID kunjungan terakhir yang dikirim bila masih ada bagian berikutnya; selain itu `null`. |

Tidak ada kunci lain. Lanjutan memakai pasangan (`started_at`, `id`) kunjungan `before`, bukan nomor halaman, sehingga kunjungan baru tidak menggeser bagian berikutnya. Server mengambil satu kunjungan lebih dari ukuran bagian untuk menentukan `unchanged` baris terakhir dan `next_before`; kunjungan itu tidak dikirim. Jumlah query tidak bertambah menurut jumlah kunjungan atau entri. Catatan pembacaan (`LogSuperadminMedicalRead`, `LogCrossDoctorHistoryRead::forToothHistory`, milik 06) ditulis sebelum jawaban. Jawaban 200 membawa `Cache-Control: private, no-store` karena memuat data medis yang tidak boleh tersimpan di peramban komputer yang dipakai bergantian.

## 6. Job/Command/Notification/Scheduler

Tidak ada. Domain ini tidak punya Job, Command, Notification, atau jadwal. Pembersihan audit lama dimiliki [10-reports-audit](../10-reports-audit/backend.md) §6 Job/Command/Notification/Scheduler.

## 7. Kode galat & pesan

### 7.1 Status HTTP
| Status | Kapan |
|---|---|
| 200 (JSON) | Riwayat satu gigi (§5.6), juga bila daftarnya kosong. |
| 302 kembali (toast) atau ke daftar | Simpan berhasil (`back()` / `to_route('admin.tooth-conditions.index')`). Simpan no-op juga 302 tanpa tulis. |
| 302 ke login | Tamu. |
| 302 ke halaman sandi sementara / persetujuan | Gerbang sandi sementara dan persetujuan data. |
| 403 | Tanpa izin atau peran (§4). |
| 404 | Simpan oleh dokter bukan pemilik; kunjungan tidak ada; nomor gigi di luar FDI pada route periodontal dan riwayat gigi; riwayat gigi oleh akun di luar lingkup baca kunjungan atau dengan `before` di luar lingkup. |
| 405 | `DELETE` pada `admin/tooth-conditions`. |
| 422 | Validasi gagal; kunci galat `entries.N.field`, `proposed_values.odontogram.N.field`, `sites.N.field`, `base_version`, atau `before` (riwayat gigi). |

### 7.2 Pesan (Bahasa Indonesia, `lang/id/`)
| Kunci | Teks | Dipakai untuk |
|---|---|---|
| `medical-records.odontogram_saved` | "Odontogram :name berhasil disimpan." (`:name` = nama pasien) | Toast sukses simpan odontogram (`OdontogramController.php:19`). |
| `medical-records.odontogram_tooth_invalid` | "Nomor gigi tidak valid." | `tooth_number` bukan FDI sah. |
| `medical-records.odontogram_duplicate_entry` | "Gigi dan permukaan ini sudah dipilih lebih dari sekali." | Pasangan ganda, pada kunci `…tooth_number`. |
| `medical-records.odontogram_surface_not_applicable` | "Permukaan :surface tidak berlaku untuk gigi :tooth. Pilih permukaan lain." | Kelas 4 pada gigi belakang, pada kunci `…surface`. |
| `medical-records.odontogram_condition_unavailable` | "Kondisi gigi yang dipilih tidak tersedia." | Kondisi tidak ada atau nonaktif, pada kunci `…tooth_condition_id`. |
| `medical-records.periodontal_duplicate_site` | "Situs ini sudah diisi lebih dari sekali." | Situs ganda. |
| `medical-records.version_conflict`, `version_missing` | Teksnya di [06 §7.2](../06-clinical-records/backend.md#72-pesan-langidmedical-recordsphp). | Versi berbeda atau tidak terkirim, pada kunci `base_version`. |
| `tooth-conditions.created` | "Kondisi :name berhasil ditambahkan." | Toast tambah. |
| `tooth-conditions.updated` | "Kondisi :name berhasil diperbarui." | Toast ubah. |
| `tooth-conditions.label.required` / `.unique` | "Label wajib diisi." / "Label sudah dipakai kondisi lain." | Validasi label. |
| `tooth-conditions.symbol.max` | "Simbol tidak boleh lebih dari :max karakter." (`:max` = 4) | Validasi simbol. |
| `tooth-conditions.color.regex` | "Warna harus berformat #RRGGBB, contoh #D97706." | Validasi warna. |

Pesan persetujuan permintaan perubahan yang menyangkut kondisi tidak tersedia (`change_request_condition_unavailable`) dimiliki 06. Aturan umum nama atribut dan teks galat: [design/05-ux-writing.md](../../design/05-ux-writing.md).

## 8. Path kode

| Lapisan | Path |
|---|---|
| Route | `routes/staff.php:47–50`; `routes/admin.php:29–31`; `routes/web.php:69` (portal) |
| Controller | `app/Http/Controllers/Staff/{OdontogramController,PatientDentitionController,PeriodontalController,ToothHistoryController}.php`; `app/Http/Controllers/Admin/ToothConditionController.php`; props di `Staff/VisitController.php` dan `Patient/VisitHistoryController.php` |
| FormRequest | `app/Http/Requests/Staff/{SaveOdontogramRequest,SavePeriodontalToothRequest,SetPatientDentitionRequest}.php`; `app/Http/Requests/Admin/{StoreToothConditionRequest,UpdateToothConditionRequest}.php` |
| Action | `app/Actions/MedicalRecords/SaveOdontogram.php`; `app/Actions/Periodontal/{SavePeriodontalTooth,SetPatientDentition}.php`; `app/Actions/Admin/{CreateToothCondition,UpdateToothCondition}.php` |
| Policy | `app/Policies/VisitPolicy.php` (`updateOdontogram`); `app/Policies/ToothConditionPolicy.php` |
| Support | `app/Support/{FdiTooth,OdontogramEntries,LatestOdontogram,ToothHistory,PeriodontalMeasurements,DentitionSuggestion,ClinicalVersion}.php` |
| Model | `app/Models/{ToothCondition,OdontogramEntry,PeriodontalMeasurement,PeriodontalToothVersion,PatientDentitionPreference}.php`; relasi pada `Visit` dan `Patient::dentitionPreference` (`Patient.php:99–102`) |
| Enum dan cast | `app/Enums/{ToothSurface,AdditionalToothSurface,PeriodontalSite,Dentition}.php`; `app/Casts/ToothSurfaceCast.php` |
| Resource | `app/Http/Resources/{StaffOdontogramResource,OdontogramDetailResource,OdontogramDentitionResource,ToothHistoryVisitResource,ToothConditionResource}.php`; sebagian `PatientVisitResource.php`, `StaffMedicalChangeRequestResource.php` (diff odontogram, milik 06) |
| Pesan | `lang/id/tooth-conditions.php`; `lang/id/medical-records.php` (kunci `odontogram_*`, `periodontal_*`) |
| Seeder | `database/seeders/ToothConditionSeeder.php` |
| Terkait milik domain lain | `app/Actions/MedicalRecords/{RequestMedicalRecordChange,ApproveMedicalChangeRequest,LogCrossDoctorHistoryRead,LogSuperadminMedicalRead,PrintVisitSummary}.php`; `app/Http/Resources/StaffVisitSummaryResource.php` (PDF ringkasan, 06); `app/Http/Resources/AuditLogResource.php` (tampilan audit, 10) |
