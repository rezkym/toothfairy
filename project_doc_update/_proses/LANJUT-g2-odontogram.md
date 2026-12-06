# Catatan lanjut — unit G2-odontogram (JEDA)

Dibuat saat perintah JEDA (disk eksternal akan dicabut). Pekerja: Claude Sonnet 5.5. Tugas: `task_e569d72edbd6`, dispatch `ctx_f79a93a59fab`.

## Keadaan

- Berkas selesai: **tidak ada**.
- Berkas setengah jadi: **tidak ada**. Lima berkas target belum dibuat; folder `project_doc_update/domains/07-odontogram/` belum ada.
- Kode tidak diubah. Fase membaca/verifikasi kode selesai (lihat daftar di bawah).
- Baris peta yang belum ditulis: **seluruh 210 baris** (`/private/tmp/claude-501/s/140810427671/scratchpad/c/g2/baris-odontogram.md`; folder scratchpad bisa hilang bila disk dicabut, ambil ulang dari C).

## Langkah berikutnya

1. Tulis berurutan dengan tool Write: `data.md` → `backend.md` → `spec.md` → `tests.md` → `ui.md` di `project_doc_update/domains/07-odontogram/`.
2. `wc -c` tiap berkas. Bila mendekati 50 KB (terutama `ui.md`), `orca orchestration ask` usulan pemecahan.
3. `git add` berkas sendiri (tanpa commit).
4. Tulis laporan `/private/tmp/claude-501/s/140810427671/scratchpad/c/laporan/G2-odontogram.md` (7 butir: bukti baca, daftar berkas + `wc -c`, tabel cakupan, selisih peta/kode/keputusan, teks OQ baru untuk A, hal tak pasti + semua `[VERIFIKASI]`, `git status --short`). Catat: tidak ada bagian keterlambatan yang ditandai.
5. Kirim satu `worker_done` (`--report-path`, `--files-modified` lima berkas).

## Keputusan yang wajib diterapkan

- D-439: kelola kondisi gigi hanya Superadmin + `settings.manage`, izin langsung dihapus. Tulis aturan disetujui + keadaan kode sekarang (path:baris), "belum diterapkan di kode; pekerjaan terpisah, lihat `09-open-items.md`".
- D-441 (riwayat jenis gigi = jejak medis permanen; tautkan 06 / 04-security-privacy), D-442, D-443 (+T-B020), D-446, D-447 (collation; bagian lingkungan milik `07-environments.md`, cukup tautkan), D-449, D-450, D-448, D-425, D-426.
- D-445: fitur perbandingan riwayat akan dibuat; JANGAN merancang perilakunya → OQ baru/tautan 09.
- D-473 12.21: asisten mengajukan perubahan periodontal = terbuka; definisi "resesi" = terbuka (perlu dokter klinik); riwayat antarkunjungan = D-445. D-473 12.20: ambang 17,5 rem & pil 32px terbuka.
- Pemilik lintas domain: kunjungan/rekam medis = domain 06; asisten (pasangan dokter+cabang dari undangan) = domain 02 → tautkan, jangan tulis ulang.
- Pesan koordinator: bagian keterlambatan = keadaan sekarang + tanda 'menunggu hasil sesi keterlambatan' (odontogram: tidak ada).
- Aturan dokumen D-474: satu pemilik, tautan tanpa anchor kecuali ke 09; keadaan-sekarang tanpa anotasi riwayat; `[VERIFIKASI]` untuk yang tak pasti.

## Fakta kode yang sudah diverifikasi (jangan baca ulang semuanya)

- Controller tipis: `app/Http/Controllers/Staff/{OdontogramController,PatientDentitionController,PeriodontalController}.php`, `Admin/ToothConditionController.php` (index `Gate::authorize('viewAny')`, props `toothConditions` urut sort_order,id). Toast `trans('medical-records.odontogram_saved', ['name'=>...])`.
- Actions: `app/Actions/MedicalRecords/SaveOdontogram.php` (`FIELD='odontogram'`, replace-set dengan `superseded_at`, tanpa hard delete, konteks delegasi), `app/Actions/Periodontal/{SavePeriodontalTooth,SetPatientDentition}.php` (audit dentition selalu di log `patients`, `SetPatientDentition.php:29-35`), `app/Actions/Admin/{CreateToothCondition,UpdateToothCondition}.php`.
- Support: `app/Support/{OdontogramEntries,LatestOdontogram,PeriodontalMeasurements,DentitionSuggestion,FdiTooth}.php` (kondisi terakhir via `ROW_NUMBER()`; saran umur <6/6–12/≥13).
- Policy: `app/Policies/VisitPolicy.php::updateOdontogram` (dokter pemilik, 404 selain pemilik; asisten via delegasi field `odontogram`; Superadmin 403); `ToothConditionPolicy` hanya `settings.manage`; `database/seeders/RoleAndPermissionSeeder.php:27-29,36` (selisih D-439).
- Model: `OdontogramEntry`, `PeriodontalMeasurement`, `PatientDentitionPreference`, `ToothCondition`; `Visit::odontogramEntries()` = `hasMany(...)->active()` (`Visit.php:120-123`), `periodontalMeasurements()` aktif urut tooth_number,id (`Visit.php:126-129`).
- Pasien: `PatientVisitResource.php:40` (odontogram hanya bila field terlihat; `condition_label/code/symbol/color`, tanpa tombol Unduh), `Patient/VisitHistoryController.php:47-62` (`OdontogramDetailResource` dengan `canUpdate: false`).
- Migrasi: `2026_11_12_013013` tooth_conditions, `_013014` odontogram_entries, `2026_11_12_150000` superseded_at, `2026_11_20_100000` periodontal_measurements, `2026_11_20_120000` patient_dentition_preferences. Rute: `routes/staff.php:42-44`, `routes/admin.php:19-21`.
- Frontend: `resources/js/components/odontogram/*` (kunci: `odontogram-panel.tsx`, `odontogram-options.ts`, `use-odontogram-draft.ts` [draf, galat 422 `entries.N.*` atau `proposed_values.odontogram.N.*`, status "tidak ada perubahan"], `dentition.ts`, `use-dentition-choice.ts`, `probing-footer.tsx`, `odontogram-transition.ts`), `resources/css/odontogram.css`, `resources/js/pages/{staff/visits/show,admin/tooth-conditions,patient/visits/show}.tsx`, `components/admin/tooth-condition-*.tsx`.
- Sumber ui.md yang kuat: `project_doc/design/04-components.md` §12 (baris 538–589). Dokumen lama: `project_doc/01-prd.md` §6.6A (498–514), §5.6 (338–347), §6.6 (483–497); `project_doc/08-testing.md` TC-30/48/51.

## Selisih yang sudah ditemukan (untuk laporan butir 4)

- D-439 belum diterapkan di kode (izin langsung `tooth-conditions.manage` masih ada di seeder/policy).
- Klaim lama "tombol Unduh di odontogram pasien" tidak ada di kode → jangan dibawa.
- OQ-26 dan OQ-46 tidak ada di baris peta → hanya dilaporkan.

## Pertanyaan belum dijawab

Tidak ada pertanyaan tertunda ke C/A. Satu hal yang dilaporkan nanti: tidak ada bagian keterlambatan pada unit ini.
