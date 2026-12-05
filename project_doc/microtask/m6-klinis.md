# M6 — Klinis (microtask)

Sumber tiket: [`09-implementation-plan.md`](../09-implementation-plan.md) bagian M6 (PRD tahap F). Requirement milestone: MED-01..12, ODONTO-01..09, FILE-01..08, ACCESS-10, ACCESS-12. Aturan umum dan format: [`README.md`](README.md).

Catatan milestone:

- Tidak ada hard delete data medis ([`05-backend-schema.md`](../05-backend-schema.md) §1 butir 7). Superadmin tidak punya akses isi klinis secara default ([`11-glossary.md`](../11-glossary.md) §4 catatan).
- Halaman `staff/visits/show` dibangun bertahap: tab Pemeriksaan (T6.2), Odontogram (T6.5), Visibilitas (T6.6), Lampiran (T6.7), Kontrol (T6.8).
- Migration `visits` sudah dibuat di MT-T5.1-01 [D-29]; T6.1 tidak membuatnya lagi.
- Tiket baru **T6.3a** (permintaan delegasi oleh asisten, DL-54 disetujui D-32) dikerjakan langsung setelah T6.3.

---

### MT-T6.1-01 — Migration `medical_records`, `medical_record_visibilities`

- **Tiket induk:** T6.1
- **Requirement / TC:** MED-01, MED-02, MED-08; DL-13, DL-26; D-29
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.8.2–§4.8.3; [`04-erd.md`](../04-erd.md) §3, §4
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Migration dua tabel persis schema (unique `medical_records.visit_id`, `(medical_record_id, field_key)`; tanpa `cascadeOnDelete`). Tabel `visits` sudah ada dari MT-T5.1-01.
  3. Model + cast + factory.
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/{MedicalRecord,MedicalRecordVisibility}.php`, `database/factories/*`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T5.7-02
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh` sukses; F2 hijau.
- **Blokir:** Siap

### MT-T6.1-02 — Migration change request, kondisi gigi, odontogram, tindak lanjut + `ToothConditionSeeder`

- **Tiket induk:** T6.1
- **Requirement / TC:** MED-04, MED-07, ODONTO-02..05; D-12
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.8.5–§4.8.8, §6; [`11-glossary.md`](../11-glossary.md) §6.2; [`08-testing.md`](../08-testing.md) §2.3 (seeder global `beforeEach`)
- **Pekerjaan:**
  1. Tulis test skema lebih dulu [08 §0] (`tests/Feature/Database/<Tabel>SchemaTest.php`, nama ikuti 08 §3): kolom, nullable, default, unique/index, FK, dan cast enum **persis** tabel `05-backend-schema.md` (nilai harapan diambil dari dokumen schema, bukan dari migration yang ditulis); factory membuat baris valid. Jalankan → merah.
  2. Migration `medical_change_requests`, `tooth_conditions`, `odontogram_entries` (index `(patient_id, tooth_number)`, `visit_id`), `follow_ups`.
  3. `ToothConditionSeeder`: 15 kondisi glossary §6.2, `symbol`/`color` kosong (jangan diisi) + test idempoten.
  4. Model + cast + factory.
- **File boleh diubah/dibuat:** `database/migrations/*`, `database/seeders/ToothConditionSeeder.php`, `app/Models/{MedicalChangeRequest,ToothCondition,OdontogramEntry,FollowUp}.php`, `database/factories/*`, test terkait
- **Bergantung pada:** MT-T6.1-01
- **Bukti selesai:** test sempat merah lalu hijau; `php artisan migrate:fresh --seed` sukses; test seeder lulus; F2 hijau.
- **Blokir:** Siap

### MT-T6.2-01 — `SaveMedicalRecord` oleh dokter (versi + activitylog)

- **Tiket induk:** T6.2
- **Requirement / TC:** MED-01, MED-02, MED-03; TC-27; DL-24
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §4 butir 4, §5.4; [`05-backend-schema.md`](../05-backend-schema.md) §4.8.2; [`07-security.md`](../07-security.md) §7 (`medical-records`); [`08-testing.md`](../08-testing.md) §4 baris TC-27
- **Pekerjaan:**
  1. Tulis `tests/Feature/MedicalRecords/SaveMedicalRecordTest.php`: dokter kunjungan menyimpan langsung, semua field opsional, `version + 1`, activitylog `medical-records` old/new + metode direct; dokter lain tidak bisa mengedit kunjungan bukan miliknya; superadmin ditolak.
  2. Buat Action `SaveMedicalRecord` + `MedicalRecordController` + FormRequest + Policy (`medical-records.edit`).
- **File boleh diubah/dibuat:** `app/Actions/MedicalRecords/SaveMedicalRecord.php`, `app/Http/Controllers/Staff/MedicalRecordController.php`, `app/Http/Requests/Staff/*`, `app/Policies/*`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T6.1-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-27 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T6.2-02 — Halaman `staff/visits/show` tab Pemeriksaan

- **Tiket induk:** T6.2
- **Requirement / TC:** MED-02, MED-09
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/visits/show`; [`design/04-components.md`](../design/04-components.md) §2, §3; [`03-system-design.md`](../03-system-design.md) §2.2 (`Staff/VisitController`); [`06-code-style.md`](../06-code-style.md) B9 (`StaffMedicalRecordResource`)
- **Pekerjaan:**
  1. Tulis test Feature lebih dulu [08 §0]: route & akses (role/permission, scope → 403/404), props Inertia (`assertInertia`: komponen + key props sesuai `design/06` dan `03-system-design.md`), Resource tanpa kolom sensitif [DL-32]. Jalankan → merah. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. `VisitController` + `StaffMedicalRecordResource`; header objek kunjungan; tab `Pemeriksaan | Odontogram | Lampiran | Kontrol | Visibilitas` (isi tab lain menyusul di tiketnya); form field medis per kartu dengan label "Terlihat pasien"/"Tersembunyi"; catatan internal berlatar `--muted` + label "Catatan internal — tidak pernah terlihat pasien"; tombol "Simpan".
- **File boleh diubah/dibuat:** `app/Http/Controllers/Staff/VisitController.php`, `app/Http/Resources/StaffMedicalRecordResource.php`, `resources/js/pages/staff/visits/show.tsx`, komponen terkait, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T6.2-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T6.3-01 — Delegasi beri/cabut + edit asisten berdelegasi

- **Tiket induk:** T6.3
- **Requirement / TC:** ACCESS-10, MED-06; TC-28; OQ-09 (bagian masa berlaku terjawab D-38); D-36, D-38
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §4.4; [`03-system-design.md`](../03-system-design.md) §5.4 (baris asisten berdelegasi); [`05-backend-schema.md`](../05-backend-schema.md) §4.8.4; [`11-glossary.md`](../11-glossary.md) §4 catatan delegasi; [`08-testing.md`](../08-testing.md) §4 baris TC-28
- **Pekerjaan:**
  1. Tulis `tests/Feature/Assistants/MedicalEditDelegationTest.php`: dokter memberi delegasi (field, cabang, `valid_until`) dan mencabut; asisten berdelegasi menyimpan langsung hanya bila **semua** field yang diubah tercakup dan belum lewat `valid_until`; field di luar delegasi ditolak; `internal_note` di `allowed_fields` ditolak (422) [D-36]; delegasi tanpa field hanya sah bila `can_manage_visibility = true` [D-36]; delegasi tidak berlaku untuk dokter lain; activitylog `access` dan `medical-records` menyebut delegasi.
  2. Buat Action `GrantMedicalEditDelegation`, `RevokeMedicalEditDelegation`, `DelegationController`; perluas Policy simpan catatan.
  3. `valid_until` **wajib** dan di masa depan [D-38]; test: tanpa `valid_until` atau waktu lampau → 422; lewat `valid_until` → delegasi tidak berlaku. Jangan menambah batas maksimal (tidak ditentukan).
- **File boleh diubah/dibuat:** `app/Actions/Assistants/{GrantMedicalEditDelegation,RevokeMedicalEditDelegation}.php`, `app/Http/Controllers/Staff/DelegationController.php`, `app/Policies/*`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T6.2-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-28 lulus; F2 hijau.
- **Blokir:** Siap (masa berlaku: D-38)

### MT-T6.3-02 — Halaman `staff/delegations/index`

- **Tiket induk:** T6.3
- **Requirement / TC:** ACCESS-10; PRD §11.3 Delegasi kewenangan
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/delegations/index`; [`design/04-components.md`](../design/04-components.md) §5.2 (`DelegationStatus`), §8
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Tabel asisten, field (chip neutral), cabang, berlaku sampai, badge; tombol "Beri delegasi" (form di sheet; checklist field **tanpa** Catatan internal [D-36], centang "Boleh mengatur apa yang dilihat pasien" [D-25], cabang, berlaku sampai — wajib [D-38]); cabut = dialog; item menu "Delegasi" untuk dokter.
- **File boleh diubah/dibuat:** `resources/js/pages/staff/delegations/index.tsx`, komponen terkait, layout menu, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T6.3-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T6.3a-01 — Permintaan delegasi: ajukan, setujui apa adanya, tolak (backend)

- **Tiket induk:** T6.3a
- **Requirement / TC:** ACCESS-10, MED-06; D-32 (DL-54 disetujui), D-25, D-36, D-38
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §4.4 butir 7; [`03-system-design.md`](../03-system-design.md) §5.4a, §9 (`DelegationRequestSubmitted`, `DelegationRequestReviewed`); [`05-backend-schema.md`](../05-backend-schema.md) §4.8.4, §4.8.4a; [`07-security.md`](../07-security.md) §4 butir 8, §7 (`access`); [`11-glossary.md`](../11-glossary.md) §4, §5.4 (`DelegationRequestStatus`); [`08-testing.md`](../08-testing.md) §5 (baris permintaan delegasi)
- **Pekerjaan:**
  1. Tulis `tests/Feature/Assistants/MedicalEditDelegationRequestTest.php`: asisten mengajukan ke dokter dengan assignment aktif (cabang assignment itu) → `pending` + notifikasi ke dokter; ke dokter tanpa assignment aktif / cabang lain → ditolak; `internal_note` di field diminta → 422; field kosong ditolak kecuali `can_manage_visibility = true` (permintaan izin tampilan) [D-36]; alasan wajib; `requested_valid_until` wajib dan di masa depan (kosong/lampau → 422), persetujuan atas permintaan yang tanggalnya sudah lewat ditolak [D-38]; hanya dokter yang diminta yang bisa memutuskan; setujui → delegasi terbentuk dengan isi **persis** permintaan (field, cabang, `valid_until`, `can_manage_visibility`), `medical_edit_delegation_id` terisi; tolak → `review_note`, tanpa delegasi; keputusan kedua ditolak; notifikasi ke asisten; activitylog `access` untuk ajukan/setujui/tolak.
  2. Migration `medical_edit_delegation_requests` persis schema §4.8.4a + model + factory + enum `DelegationRequestStatus`.
  3. Action `RequestMedicalEditDelegation`, `ApproveMedicalEditDelegationRequest` (transaksi; memakai `GrantMedicalEditDelegation` dari MT-T6.3-01), `RejectMedicalEditDelegationRequest`; `Staff/DelegationRequestController` + FormRequest + Policy; notifikasi `DelegationRequestSubmitted`, `DelegationRequestReviewed` (menyebut nama asisten, tanpa isi klinis).
- **File boleh diubah/dibuat:** `database/migrations/*`, `app/Models/MedicalEditDelegationRequest.php`, `app/Enums/DelegationRequestStatus.php`, `database/factories/*`, `app/Actions/Assistants/{RequestMedicalEditDelegation,ApproveMedicalEditDelegationRequest,RejectMedicalEditDelegationRequest}.php`, `app/Http/Controllers/Staff/DelegationRequestController.php`, `app/Http/Requests/Staff/*`, `app/Policies/*`, `app/Notifications/{DelegationRequestSubmitted,DelegationRequestReviewed}.php`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T6.3-02
- **Bukti selesai:** test sempat merah lalu hijau; `MedicalEditDelegationRequestTest` lulus; F2 hijau.
- **Blokir:** Siap

### MT-T6.3a-02 — `staff/delegations/index` untuk asisten + seksi "Permintaan" untuk dokter

- **Tiket induk:** T6.3a
- **Requirement / TC:** ACCESS-10; PRD §11.3 Delegasi; D-32
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/delegations/index`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §2.1 (item Delegasi untuk asisten & dokter, hitungan "Delegasi N"); [`design/04-components.md`](../design/04-components.md) §5.2, §8.1, §8.2
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Asisten: item menu "Delegasi"; tabel delegasi miliknya + daftar permintaannya (badge `DelegationRequestStatus`, catatan penolakan); tombol "Minta izin edit" → form di sheet (dokter + cabang dari assignment aktif, field checklist tanpa Catatan internal, berlaku sampai **wajib** [D-38], centang "Boleh mengatur apa yang dilihat pasien", alasan wajib). Form bisa dibuka dengan isian awal (dokter, cabang, centang izin tampilan) lewat parameter dari tab Visibilitas — dipakai MT-T6.6-02 [D-36].
  3. Dokter: seksi "Permintaan" di atas tabel delegasi; detail di sheet dengan "Setujui" (isi apa adanya, tanpa form ubah) + "Tolak" (outline merah → dialog catatan); hitungan "Delegasi N" di item sidebar. Badge `DelegationRequestStatus` memakai tone `design/04` §5.2 (Menunggu warning, Disetujui success, Ditolak danger) [D-36].
- **File boleh diubah/dibuat:** `resources/js/pages/staff/delegations/index.tsx`, komponen terkait, layout menu, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T6.3a-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T6.4-01 — Request perubahan asisten + review dokter (approve/reject/conflict)

- **Tiket induk:** T6.4
- **Requirement / TC:** MED-04, MED-05; TC-25, TC-26; PRD §7.4
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §5.4, §9 (`MedicalChangeRequestSubmitted`, `MedicalChangeRequestReviewed`); [`05-backend-schema.md`](../05-backend-schema.md) §4.8.5; [`08-testing.md`](../08-testing.md) §4 baris TC-25, TC-26
- **Pekerjaan:**
  1. Tulis `tests/Feature/MedicalRecords/RequestMedicalRecordChangeTest.php` (TC-25: asisten tanpa delegasi → `pending` + `base_version`, catatan aktif tidak berubah, alasan wajib) dan `ReviewMedicalChangeRequestTest.php` (TC-26: approve menerapkan sekali secara atomik; versi berbeda → `conflict`; reject menyimpan catatan; tidak bisa dieksekusi ulang).
  2. Buat Action `RequestMedicalRecordChange`, `ApproveMedicalChangeRequest`, `RejectMedicalChangeRequest`; `MedicalChangeRequestController`; notifikasi ke dokter/asisten tanpa isi klinis.
- **File boleh diubah/dibuat:** `app/Actions/MedicalRecords/{RequestMedicalRecordChange,ApproveMedicalChangeRequest,RejectMedicalChangeRequest}.php`, `app/Http/Controllers/Staff/MedicalChangeRequestController.php`, `app/Notifications/{MedicalChangeRequestSubmitted,MedicalChangeRequestReviewed}.php`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T6.3a-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-25, TC-26 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T6.4-02 — Halaman `staff/change-requests/index` + tombol "Ajukan perubahan"

- **Tiket induk:** T6.4
- **Requirement / TC:** MED-04, MED-05; PRD §11.3 Approval klinis
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/change-requests/index`, `staff/visits/show` (aksi asisten); [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §2.1 (hitungan "Permintaan perubahan")
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Tab tautan `Menunggu | Selesai`; tabel; sheet perbandingan sebelum/sesudah (label teks "Sebelum"/"Sesudah"); dokter: "Setujui" + "Tolak" (dialog); asisten melihat pengajuannya + alasan tolak.
  3. Di `staff/visits/show`: asisten tanpa delegasi melihat tombol "Ajukan perubahan" + alert info "Perubahan perlu persetujuan dokter"; konflik versi → alert danger.
  4. Hitungan "Permintaan perubahan N" di sidebar dokter.
- **File boleh diubah/dibuat:** `resources/js/pages/staff/change-requests/index.tsx`, `resources/js/pages/staff/visits/show.tsx`, komponen terkait, layout menu, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T6.4-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T6.5-01 — Simpan odontogram per kunjungan + kondisi terakhir (backend)

- **Tiket induk:** T6.5
- **Requirement / TC:** ODONTO-01..06; TC-48
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §6.6A; [`03-system-design.md`](../03-system-design.md) §5.4 (paragraf odontogram); [`05-backend-schema.md`](../05-backend-schema.md) §4.8.7 (kondisi terakhir); [`08-testing.md`](../08-testing.md) §4 baris TC-48
- **Pekerjaan:**
  1. Tulis `tests/Feature/Odontogram/SaveOdontogramTest.php` (kondisi per gigi & permukaan, nomor FDI valid, simpan = ganti seluruh entri kunjungan dalam satu transaksi, aturan hak edit sama dengan catatan medis, activitylog) dan `LatestOdontogramTest.php` (kunjungan berikutnya menampilkan kondisi terakhir per `(tooth_number, surface)`).
  2. Buat Action `SaveOdontogram` + `OdontogramController` + FormRequest + Policy (delegasi field `odontogram`; asisten tanpa delegasi lewat change request).
- **File boleh diubah/dibuat:** `app/Actions/MedicalRecords/SaveOdontogram.php`, `app/Http/Controllers/Staff/OdontogramController.php`, `app/Http/Requests/Staff/*`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T6.4-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-48 (bagian simpan & kondisi terakhir) lulus; F2 hijau. Bagian "tersembunyi dari pasien" diuji di MT-T6.6-01.
- **Blokir:** Siap

### MT-T6.5-02 — Komponen odontogram + tab Odontogram (responsif)

- **Tiket induk:** T6.5
- **Requirement / TC:** ODONTO-01, ODONTO-08; D-12
- **Baca dulu:** [`design/04-components.md`](../design/04-components.md) §12; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §5 (warna bukan satu-satunya penanda, keyboard); [`11-glossary.md`](../11-glossary.md) §6
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. `components/odontogram/odontogram-chart`, `tooth-button`, `tooth-condition-dialog`: empat kuadran, pengalih Permanen/Susu/Campuran, tombol gigi ≥ 40×40 dengan `aria-label`, panah kiri/kanan, singkatan label teks + legenda selama simbol/warna kosong; tombol "Simpan" (dokter) / "Ajukan perubahan" (asisten tanpa delegasi); riwayat per kunjungan.
  3. Ponsel: grafik bergulir horizontal di dalam bingkainya sendiri.
- **File boleh diubah/dibuat:** `resources/js/components/odontogram/*`, `resources/js/pages/staff/visits/show.tsx`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T6.5-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README) di desktop, tablet, ponsel (ODONTO-08).
- **Blokir:** Siap

### MT-T6.6-01 — Visibilitas field & odontogram untuk pasien; Resource pasien vs staf

- **Tiket induk:** T6.6
- **Requirement / TC:** MED-08, MED-09, ODONTO-07; TC-30 (bagian catatan), TC-48 (bagian tersembunyi); DL-26, DL-32; D-25, D-28, D-36
- **Baca dulu:** [`11-glossary.md`](../11-glossary.md) §4 catatan, §7; [`05-backend-schema.md`](../05-backend-schema.md) §4.8.3, §4.8.4 (`can_manage_visibility`); [`03-system-design.md`](../03-system-design.md) §4 butir 4; [`06-code-style.md`](../06-code-style.md) B9; [`07-security.md`](../07-security.md) §5; [`08-testing.md`](../08-testing.md) §4 baris TC-30, §5 (baris `internal_note`)
- **Pekerjaan:**
  1. Tulis `tests/Feature/Patient/VisitHistoryPrivacyTest.php` bagian **Resource** (serialisasi `PatientVisitResource` langsung, tanpa route portal yang baru dibuat di MT-T6.9-01 [D-36]): `internal_note` (key & nilai) tidak pernah ada; field tersembunyi tidak ikut; odontogram tersembunyi default, dan ikut bila ditandai terlihat [PRD ODONTO-07, D-36]; tidak ada baris = default enum; `internal_note` ditolak validasi visibilitas.
  2. Tulis `tests/Feature/MedicalRecords/UpdateMedicalRecordVisibilityTest.php` [D-25]: dokter kunjungan boleh; asisten dengan delegasi aktif `can_manage_visibility = true` dari dokter itu di cabang itu boleh (semua field kecuali `internal_note`); termasuk switch `odontogram`; asisten tanpa izin, delegasi dicabut/lewat `valid_until`, atau dokter lain → ditolak; perubahan tercatat activitylog `medical-records`. Jalankan langkah 1–3 → merah sebelum langkah 4.
  3. Tulis `tests/Feature/Access/SuperadminMedicalAccessTest.php` [D-28]: superadmin tidak bisa membaca catatan medis tanpa izin klinis (`08-testing.md` §5).
  4. Buat Action `UpdateMedicalRecordVisibility` + Policy sesuai D-25 + `PatientVisitResource` (tanpa field `internal_note` sama sekali). Kolom `can_manage_visibility` sudah dibuat di MT-T2.1-02.
- **File boleh diubah/dibuat:** `app/Actions/MedicalRecords/UpdateMedicalRecordVisibility.php`, `app/Http/Resources/PatientVisitResource.php`, `app/Policies/*`, routes, `tests/Feature/Patient/VisitHistoryPrivacyTest.php`, `tests/Feature/MedicalRecords/UpdateMedicalRecordVisibilityTest.php`, `tests/Feature/Access/SuperadminMedicalAccessTest.php`
- **Bergantung pada:** MT-T6.5-02
- **Bukti selesai:** test sempat merah lalu hijau; `VisitHistoryPrivacyTest`, `UpdateMedicalRecordVisibilityTest`, `SuperadminMedicalAccessTest` lulus; F2 hijau.
- **Blokir:** Siap (siapa yang boleh: D-25, D-36)

### MT-T6.6-02 — Tab Visibilitas di `staff/visits/show`

- **Tiket induk:** T6.6
- **Requirement / TC:** MED-08, ODONTO-07; PRD §11.3 Visibilitas data; D-25, D-32, D-36
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/visits/show` (tab Visibilitas), `staff/delegations/index`; [`03-system-design.md`](../03-system-design.md) §5.4a (permintaan izin tampilan)
- **Pekerjaan:**
  1. Tulis test Feature: props tab Visibilitas memuat status izin pengguna (boleh ubah / hanya-baca) sesuai D-25; asisten tanpa izin mendapat data untuk tombol "Minta izin ke dokter" (dokter + cabang kunjungan). Jalankan → merah. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. Tab Visibilitas: switch per field termasuk **Odontogram** (tanpa `internal_note`) hanya aktif untuk dokter kunjungan atau asisten dengan delegasi `can_manage_visibility`; switch per lampiran mengikuti `medical-files.manage` (diisi di MT-T6.7-02/03).
  3. Asisten tanpa izin: switch hanya-baca + alert info "Anda belum punya izin mengatur apa yang dilihat pasien." + tombol sekunder "Minta izin ke dokter" → sheet permintaan dari MT-T6.3a-02 dengan dokter, cabang, dan centang "Boleh mengatur apa yang dilihat pasien" terisi [D-36].
- **File boleh diubah/dibuat:** `resources/js/pages/staff/visits/show.tsx`, `app/Http/Controllers/Staff/VisitController.php`, komponen terkait, test terkait, `tests/Browser/*`
- **Bergantung pada:** MT-T6.6-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T6.7-01 — Upload lampiran medis ke disk privat

- **Tiket induk:** T6.7
- **Requirement / TC:** FILE-01, FILE-02, FILE-03, FILE-06, FILE-08; TC-29; DL-18
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.8.9; [`07-security.md`](../07-security.md) §6, §7 (`medical-files`); [`02-trd.md`](../02-trd.md) §7 (baris NFR-13); [`08-testing.md`](../08-testing.md) §4 baris TC-29
- **Pekerjaan:**
  1. Tulis `tests/Feature/MedicalFiles/UploadMedicalFileTest.php`: banyak JPG/JPEG/PNG/PDF ≤ 10 MB diterima; tipe/ukuran salah ditolak; validasi isi (`mimetypes`) bukan ekstensi saja; di luar scope/tanpa izin 403 (diganti D-184 (a), D-185: dokter bukan pemilik dan asisten di luar praktik → 404; Superadmin, pasien, Admin, dan tanpa izin → 403); metadata (uploader di `custom_properties.uploaded_by_user_id`, `visible_to_patient = false`); activitylog.
  2. Disk `medical` (root `storage/app/private/medical`, tanpa `storage:link`); collection `medical_files` pada `Visit`; Action `UploadMedicalFile` + `MedicalFileController` + FormRequest (`max` dari `config('clinic.medical_file_max_kilobytes')`).
- **File boleh diubah/dibuat:** `config/filesystems.php`, `app/Models/Visit.php`, `app/Actions/MedicalFiles/UploadMedicalFile.php`, `app/Http/Controllers/Staff/MedicalFileController.php`, `app/Http/Requests/Staff/*`, `routes/staff.php`, test terkait
- **Bergantung pada:** MT-T6.6-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-29 lulus; F2 hijau.
- **Blokir:** Siap

### MT-T6.7-02 — Unduh terotorisasi + visibilitas per file

- **Tiket induk:** T6.7
- **Requirement / TC:** FILE-04, FILE-05, FILE-07; TC-30 (bagian file)
- **Baca dulu:** [`07-security.md`](../07-security.md) §6 (baris Unduh, Hapus); [`08-testing.md`](../08-testing.md) §4 baris TC-30, §5 (baris URL publik)
- **Pekerjaan:**
  1. Tulis `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php`: pasien tidak bisa mengunduh file tersembunyi / milik pasien lain; file tidak dapat diakses dari URL publik; header `Content-Disposition: attachment` untuk non-gambar dan `X-Content-Type-Options: nosniff`; unduh & ubah visibilitas tercatat.
  2. Route `GET /files/{media}/download` → Policy (scope + visibilitas); Action `UpdateMedicalFileVisibility`. Tidak ada hard delete; penggantian = unggah baru + sembunyikan yang lama.
- **File boleh diubah/dibuat:** `app/Actions/MedicalFiles/UpdateMedicalFileVisibility.php`, controller/route/Policy terkait, test terkait
- **Bergantung pada:** MT-T6.7-01
- **Bukti selesai:** test sempat merah lalu hijau; `DownloadMedicalFileTest` lulus; F2 hijau.
- **Blokir:** Siap

### MT-T6.7-03 — Tab Lampiran (petugas)

- **Tiket induk:** T6.7
- **Requirement / TC:** FILE-02, FILE-05
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §4 baris `staff/visits/show`, `staff/patients/show`; [`design/04-components.md`](../design/04-components.md) §7.2
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. Tab Lampiran di `staff/visits/show` (unggah multi-file, daftar baris, atur visibilitas) dan di `staff/patients/show` (daftar lampiran pasien). Lampiran untuk pasien ditampilkan di MT-T6.9-02.
- **File boleh diubah/dibuat:** `resources/js/pages/staff/visits/show.tsx`, `resources/js/pages/staff/patients/show.tsx`, komponen terkait, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T6.7-02
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T6.8-01 — Tindak lanjut/kontrol + notifikasi `FollowUpScheduled`

- **Tiket induk:** T6.8
- **Requirement / TC:** MED-07, MED-10; DL-13, DL-24; D-28
- **Baca dulu:** [`05-backend-schema.md`](../05-backend-schema.md) §4.8.8; [`03-system-design.md`](../03-system-design.md) §2.2 (`SaveFollowUp`), §9 (`FollowUpScheduled`); [`11-glossary.md`](../11-glossary.md) §5.4 (`FollowUpStatus`), §7 (jadwal kontrol selalu terlihat)
- **Pekerjaan:**
  1. Tulis test Feature (nama file ikuti 08 §3): buat/ubah tindak lanjut sesuai hak dokter/delegasi; notifikasi ke pemilik akun saat dibuat/diubah (tanpa isi klinis, menyebut nama pasien); riwayat versi, pengubah, waktu tersedia (MED-10).
  2. Buat Action `SaveFollowUp` + route + Policy.
  3. Riwayat versi tindak lanjut (MED-10) dicatat di activitylog log `medical-records` (nilai lama/baru, pengubah, waktu), seperti DL-24; tanpa tabel revisi [D-28, schema §4.8.8].
- **File boleh diubah/dibuat:** `app/Actions/MedicalRecords/SaveFollowUp.php`, `app/Notifications/FollowUpScheduled.php`, controller/route terkait, test terkait
- **Bergantung pada:** MT-T6.7-03
- **Bukti selesai:** test sempat merah lalu hijau; test MED-07, MED-10 lulus; F2 hijau.
- **Blokir:** Siap (MED-10: D-28)

### MT-T6.8-02 — `patient/follow-ups/index`, tab Kontrol petugas, kartu "Kontrol berikutnya"

- **Tiket induk:** T6.8
- **Requirement / TC:** MED-07; PRD §11.1 Tindak lanjut
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §3 baris `patient/follow-ups/index`, `patient/dashboard` butir (4); §4 baris `staff/visits/show`; [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §3 (akses Kontrol)
- **Pekerjaan:**
  1. Tulis test Feature lebih dulu [08 §0]: route & akses (role/permission, scope → 403/404), props Inertia (`assertInertia`: komponen + key props sesuai `design/06` dan `03-system-design.md`), Resource tanpa kolom sensitif [DL-32]. Jalankan → merah. Tambah juga Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk isi baris `design/06`: `h1`, tombol utama, state kosong/galat, dialog/sheet, alur keyboard [08 §0].
  2. `Patient/FollowUpController` + halaman `patient/follow-ups/index` (daftar baris; tab tautan `Kunjungan | Kontrol` **belum** dibuat di sini karena `patient/visits/index` baru ada di MT-T6.9-02 — tab ditambahkan di sana [D-36]; badge `FollowUpStatus`, tombol "Daftar ke dokter", state kosong).
  3. Tab Kontrol di `staff/visits/show` dan `staff/patients/show`; kartu "Kontrol berikutnya" di Beranda pasien.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Patient/FollowUpController.php`, `resources/js/pages/patient/follow-ups/index.tsx`, `resources/js/pages/patient/dashboard.tsx`, `resources/js/pages/staff/{visits,patients}/show.tsx`, test terkait (`tests/Feature/*`, `tests/Browser/*`)
- **Bergantung pada:** MT-T6.8-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T6.9-01 — Riwayat kunjungan pasien & riwayat lintas dokter + log baca

- **Tiket induk:** T6.9
- **Requirement / TC:** MED-11, ACCESS-12; TC-51
- **Baca dulu:** [`03-system-design.md`](../03-system-design.md) §4 butir 4; [`07-security.md`](../07-security.md) §7 (`medical-records` baca riwayat lintas dokter); [`08-testing.md`](../08-testing.md) §4 baris TC-51
- **Pekerjaan:**
  1. Tambah bagian **HTTP portal** ke `tests/Feature/Patient/VisitHistoryPrivacyTest.php` lebih dulu [D-36]: props/JSON `patient/visits/index` dan `patient/visits/show` tidak memuat `internal_note`, field tersembunyi, odontogram yang tidak terlihat, atau kunjungan pasien di luar akun. Tulis juga `tests/Feature/MedicalRecords/CrossDoctorHistoryTest.php`: dokter membaca riwayat pasien dari dokter lain, tidak bisa mengubah, pembacaan tercatat activitylog; pemilik akun hanya pasien dalam akunnya; asisten hanya pasien dalam scope.
  2. `Patient/VisitHistoryController` (index/show lewat `PatientVisitResource`) + bagian riwayat lintas dokter di sisi staf.
- **File boleh diubah/dibuat:** `app/Http/Controllers/Patient/VisitHistoryController.php`, controller staf terkait, `app/Policies/*`, routes, test terkait
- **Bergantung pada:** MT-T6.8-02
- **Bukti selesai:** test sempat merah lalu hijau; TC-51 dan bagian HTTP `VisitHistoryPrivacyTest` lulus; F2 hijau.
- **Blokir:** Siap

### MT-T6.9-02 — Halaman `patient/visits/index`, `patient/visits/show` + riwayat di `staff/visits/show`

- **Tiket induk:** T6.9
- **Requirement / TC:** MED-07, MED-11, FILE-05, ODONTO-07; PRD §11.2 Catatan; D-36
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) §3 baris `patient/visits/index`, `patient/visits/show`, `patient/follow-ups/index`; §4 baris `staff/visits/show` (riwayat dokter lain), `staff/patients/show` (tab Kunjungan); [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §6
- **Pekerjaan:**
  1. Tulis test lebih dulu [08 §0]: Browser test halaman ini (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) yang memeriksa isi baris `design/06` halaman ini — `h1`, tombol utama, teks state kosong, dialog/sheet, dan alur keyboard; tambah Feature test `assertInertia` bila microtask ini menambah props. Jalankan → merah.
  2. `patient/visits/index`: tab tautan `Kunjungan | Kontrol`, filter anggota keluarga (chip), daftar baris, state kosong.
  3. `patient/visits/show`: kartu per field yang ditandai terlihat pasien; **odontogram** (chart hanya-baca) tampil bila ditandai terlihat [PRD ODONTO-07, D-36]; lampiran terlihat + tombol unduh; kontrol berikutnya; field tersembunyi tidak disebut sama sekali.
  4. Daftar riwayat dari dokter lain di `staff/visits/show`.
  5. Tab tautan "Kunjungan" di `patient/follow-ups/index` (menaut ke `patient/visits/index`) [D-36].
  6. Tab "Kunjungan" di `staff/patients/show`: daftar baris kunjungan pasien (tanggal, dokter, cabang) → `staff/visits/show`, dalam scope petugas [D-36].
- **File boleh diubah/dibuat:** `resources/js/pages/patient/visits/{index,show}.tsx`, `resources/js/pages/patient/follow-ups/index.tsx`, `resources/js/pages/staff/visits/show.tsx`, `resources/js/pages/staff/patients/show.tsx`, `app/Http/Controllers/Staff/PatientController.php`, test terkait
- **Bergantung pada:** MT-T6.9-01
- **Bukti selesai:** test sempat merah lalu hijau; F2 hijau; cek UI standar (README).
- **Blokir:** Siap

### MT-T6.10-01 — Cetak/ekspor ringkasan kunjungan + odontogram (PDF internal)

- **Tiket induk:** T6.10
- **Requirement / TC:** ODONTO-09; D-28, D-36
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §6.6A baris ODONTO-09; [`02-trd.md`](../02-trd.md) §2.2 (`barryvdh/laravel-dompdf`); [`07-security.md`](../07-security.md) §5 (baris Ekspor), §7 (`medical-records`, cetak PDF)
- **Pekerjaan:**
  1. Tulis test Feature: PDF sesuai data kunjungan dan izin akses (pengguna tanpa akses klinis/di luar scope ditolak; pasien tidak bisa); setiap cetak tercatat activitylog `medical-records` (kunjungan & pencetak) [D-28]. Tambah juga Browser test (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk elemen tampilan yang ditambah microtask ini sesuai `design/06` (teks, tombol, dialog, keyboard) [08 §0].
  2. Buat ekspor PDF internal (dompdf) lewat tombol sekunder "Cetak PDF" di kanan header `staff/visits/show` (`design/06` §4) [D-36].
- **File boleh diubah/dibuat:** controller/route staf terkait, view PDF di `resources/views/`, `resources/js/pages/staff/visits/show.tsx`, test terkait, `tests/Browser/*`
- **Bergantung pada:** MT-T6.9-02
- **Bukti selesai:** test sempat merah lalu hijau; test ODONTO-09 lulus (termasuk audit cetak); F2 hijau.
- **Blokir:** Siap

### MT-T6.11-01 — MED-12: arahan "minta informasi lengkap ke petugas klinik"

- **Tiket induk:** T6.11
- **Requirement / TC:** MED-12; OQ-10
- **Baca dulu:** [`01-prd.md`](../01-prd.md) §6.6 baris MED-12, §12.6; [`07-security.md`](../07-security.md) §12 (OQ-10); [`08-testing.md`](../08-testing.md) §4 baris TC-30 (`VisitHistoryPrivacyTest`)
- **Pekerjaan:**
  1. Tambah test di `VisitHistoryPrivacyTest`: halaman portal kunjungan menampilkan arahan; tidak ada data tersembunyi yang ikut terkirim. Tambah juga Browser test (`tests/Browser/<Halaman>Test.php`, nama ikuti 08 §3) untuk elemen tampilan yang ditambah microtask ini sesuai `design/06` (teks, tombol, dialog, keyboard) [08 §0].
  2. Tampilkan arahan sebagai **alert info** di `patient/visits/show` di bawah header (`design/06` §3, teks draf di sana) [D-36]. Prosedur formal = [TERBUKA OQ-10]; jangan membuat alur permintaan data.
- **File boleh diubah/dibuat:** `resources/js/pages/patient/visits/show.tsx`, `tests/Feature/Patient/VisitHistoryPrivacyTest.php`, `tests/Browser/*`
- **Bergantung pada:** MT-T6.10-01
- **Bukti selesai:** test sempat merah lalu hijau; `VisitHistoryPrivacyTest` lulus; F2 hijau.
- **Blokir:** Siap (prosedur formal menunggu OQ-10; bukan bagian microtask ini)
