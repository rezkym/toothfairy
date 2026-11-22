# M12 jalur B — Backend odontogram dan periodontal

Dasar D-253, D-178, D-179, D-218, `handoff/README.md` §3, dan laporan arsip odontogram R4–R5. Titik awal jalur `70db48c`. Sebelum MT-02, jalur menarik `staging` `ba27a92` lewat merge `7994021`.

## Persiapan

Composer dan npm memasang dependensi terkunci. Build lulus. Migrasi awal dan seed memakai `toothfairy_poli_gigi_wt_m12b`, dikonfirmasi lewat `php artisan db:show`. Pest konfigurasi lulus 475 test dengan 4.177 assertion. Pemeriksaan MySQL menemukan 47 tabel di `toothfairy_poli_gigi_wt_m12b_testing`. Status worktree bersih sesudah setup. Log tersimpan di `storage/logs/orca/m12-b/`.

## MT-T12.2-01 — Test merah

Branch `test/t12-2-01-test-periodontal`, commit `5ca8e49`, merge ke jalur `1824afd`.

- `tests/Feature/Database/PeriodontalMeasurementsSchemaTest.php`
- `tests/Feature/Periodontal/AdditionalToothSurfaceSaveTest.php`
- `tests/Feature/Periodontal/OdontogramDetailPropsTest.php`
- `tests/Feature/Periodontal/PatientDentitionTest.php`
- `tests/Feature/Periodontal/SavePeriodontalToothTest.php`
- `tests/Unit/Enums/AdditionalToothSurfaceTest.php`
- `tests/Unit/Enums/PeriodontalSiteTest.php`
- `tests/Feature/Access/IdorTest.php`
- `tests/Concurrency/ParallelPatientDentitionTest.php`
- `tests/Support/set-patient-dentition.php`

Bukti TDD sebelum kode produksi tersedia.

| Perintah | Hasil | Log |
|---|---|---|
| `php artisan test -c phpunit.lane.xml` pada berkas skema, periodontal, dua test enum dan IDOR, filter `D-253` | Exit 2, 46 test merah, 81 assertion. Contoh `Route [staff.visits.periodontal.update] not defined`, tabel belum ada, dan Action belum terdaftar. | `mt-t12-2-01-red-verified.log` |
| `php artisan test --testsuite=Concurrency --filter=ParallelPatientDentitionTest` dengan kunci giliran | Exit 1, 1 test merah, 6 assertion. Subproses siap memasuki Action dan keluar 1 dengan `Target class [App\Actions\Periodontal\SetPatientDentition] does not exist.` | `mt-t12-2-01-concurrency-red-verified.log` |

Harapan test lama tetap. Dataset TC-36 ditambahkan untuk kedua route. Sebelum merekam bukti merah, data uji diperbaiki agar dua sesi dokter memiliki jam mulai berbeda dan pemilik akun pasien dicari melalui relasi `accountUser`. Harapan test tetap sama. Keputusan koordinator mengizinkan merge lokal test merah agar implementasi berikutnya dimulai dari branch jalur.

## MT-T12.2-02 — Skema, enum, cast, dan Action

Branch `feat/t12-2-02-skema-periodontal`, commit `e0a4860`, merge ke jalur `40d777a`.

- `app/Actions/MedicalRecords/SaveOdontogram.php`
- `app/Actions/Periodontal/SavePeriodontalTooth.php`
- `app/Actions/Periodontal/SetPatientDentition.php`
- `app/Casts/ToothSurfaceCast.php`
- `app/Enums/AdditionalToothSurface.php`
- `app/Enums/Dentition.php`
- `app/Enums/PeriodontalSite.php`
- `app/Models/OdontogramEntry.php`
- `app/Models/Patient.php`
- `app/Models/PatientDentitionPreference.php`
- `app/Models/PeriodontalMeasurement.php`
- `app/Models/Visit.php`
- `app/Support/DentitionSuggestion.php`
- `app/Support/FdiTooth.php`
- `app/Support/OdontogramEntries.php`
- `app/Support/PeriodontalMeasurements.php`
- `database/factories/PeriodontalMeasurementFactory.php`
- `database/migrations/2026_11_20_100000_create_periodontal_measurements_table.php`
- `database/migrations/2026_11_20_120000_create_patient_dentition_preferences_table.php`
- `lang/id/audit-log.php`

Simpan periodontal mengunci kunjungan, menerapkan otorisasi, membandingkan set situs aktif per gigi, lalu menandai set yang diganti dengan `superseded_at` dan menulis set baru dalam satu `insert()`. Set identik melewati penulisan dan audit. Set kosong menandai situs aktif sebagai riwayat. Audit `medical-records/save_periodontal` dan pembaruan situs satu transaksi.

Penyimpanan preferensi mengunci kunjungan untuk otorisasi lalu mengunci **baris pasien yang sudah ada**. Dua kunjungan berbeda mengunci pasien yang sama walaupun preferensi belum dibuat. Kueri preferensi memakai pembacaan terkunci setelah kunci pasien, sehingga permintaan kedua membaca nilai terbaru sebelum menyimpan. `unique(patient_id)` tetap menjaga satu baris per pasien. Reset otomatis menyimpan `dentition = null` pada baris yang sama. Audit `patients/update_patient_dentition` mencatat nilai sebelum dan sesudah dalam transaksi yang sama. Keduanya membaca ulang delegasi berlaku dengan kunci melalui `SaveOdontogram::delegationContext()` untuk penulisan oleh asisten.

**Bukti.** Skema dan enum 13/13, 36 assertion (`mt-t12-2-02-green.log`). Kedua Action 2/2, 16 assertion (`mt-t12-2-02-actions-green.log`). Concurrency 1/1, 14 assertion (`mt-t12-2-02-concurrency-green.log`) menjalankan dua proses untuk dua kunjungan pasien yang sama dan memeriksa satu baris serta urutan audit. Kedua migrasi berhasil pada database pengembangan jalur dengan `migrate`, `migrate:rollback --step=2`, dan `migrate` kembali (log `mt-t12-2-02-{migrate,rollback,remigrate}.log`).

## MT-T12.2-03 — Endpoint dan props

Branch `feat/t12-2-03-endpoint-periodontal`, commit `f751ea2`, merge ke jalur `67bd4d4`.

- `app/Http/Controllers/Patient/VisitHistoryController.php`
- `app/Http/Controllers/Staff/PatientDentitionController.php`
- `app/Http/Controllers/Staff/PeriodontalController.php`
- `app/Http/Controllers/Staff/VisitController.php`
- `app/Http/Requests/Staff/RequestMedicalRecordChangeRequest.php`
- `app/Http/Requests/Staff/SaveOdontogramRequest.php`
- `app/Http/Requests/Staff/SavePeriodontalToothRequest.php`
- `app/Http/Requests/Staff/SetPatientDentitionRequest.php`
- `app/Http/Resources/AuditLogResource.php`
- `app/Http/Resources/OdontogramDentitionResource.php`
- `app/Http/Resources/OdontogramDetailResource.php`
- `app/Models/Visit.php`
- `app/Support/OdontogramEntries.php`
- `database/factories/PeriodontalMeasurementFactory.php`
- `lang/id/medical-records.php`
- `routes/staff.php`

`Patient/VisitHistoryController.php` hanya berubah di `show()`. Baris 46–50 pada `f751ea2` mengambil data kunjungan, memeriksa visibilitas, lalu memuat ukuran aktif bila terlihat. Baris 53–54 memakai data yang sama dan menambahkan `odontogram_detail`. `routes/staff.php` bertambah tepat dua baris dan tanpa impor. Route memakai nama controller lengkap agar mengikuti batas perubahan dan format Pint.

| Nama route | Method dan URL | Body |
|---|---|---|
| `staff.visits.periodontal.update` | `PUT /staff/visits/{visit}/periodontal/{tooth}` | `{ sites: SiteInput[] }`. Tiap entri memiliki `site` enum, opsional `probing_depth_mm` 0–12 atau 13 sebagai penanda >12, opsional `recession_mm` −5..12, serta `bleeding`, `plaque`, `pus`, `tartar` opsional dengan bawaan false. Kedua ukuran menerima null. Daftar memuat 0–6 situs unik. |
| `staff.visits.dentition.update` | `PUT /staff/visits/{visit}/dentition` | `{ dentition: Dentition \| null }`. Null kembali ke saran otomatis. |

Kedua route memakai `web`, `auth`, dan `can:updateOdontogram,visit`. FDI sah pada path meliputi gigi permanen dan susu dari `FdiTooth`. Nomor gigi tidak sah mendapat 404. Validasi payload yang gagal mendapat 422 untuk kiriman JSON. Keduanya mengalihkan kembali dan memakai status simpan dari pemanggil. Validasi permukaan lama dan tambahan berlaku pada simpan odontogram dan pengajuan odontogram yang sudah ada.

### Tipe props untuk jalur E2

```ts
type AdditionalToothSurface =
    | 'root' | 'cervical_buccal' | 'cervical_lingual'
    | 'class_four_mesial' | 'class_four_distal'

type PeriodontalSite =
    | 'disto_buccal' | 'mid_buccal' | 'mesio_buccal'
    | 'disto_lingual' | 'mid_lingual' | 'mesio_lingual'

type PeriodontalMeasurement = {
    tooth_number: number
    site: PeriodontalSite
    probing_depth_mm: number | null
    recession_mm: number | null
    bleeding: boolean
    plaque: boolean
    pus: boolean
    tartar: boolean
}

type OdontogramDetail = {
    additional_surfaces: { value: AdditionalToothSurface, label: string, anterior_only: boolean }[]
    periodontal: {
        sites: { value: PeriodontalSite, label_upper: string, label_lower: string }[]
        measurements: PeriodontalMeasurement[]
        limits: {
            probing_depth_max: number
            probing_depth_over: number
            recession_min: number
            recession_max: number
        }
        can: { update: boolean }
    }
}

type Dentition = 'permanent' | 'primary' | 'mixed'

type OdontogramDentition = {
    preference: Dentition | null
    suggested: Dentition | null
    age_years: number | null
    can: { update: boolean }
}

type StaffOdontogramProps = {
    odontogram_detail: OdontogramDetail
    odontogram_dentition: OdontogramDentition
}

type PatientOdontogramProps = {
    odontogram_detail: OdontogramDetail | null
}
```

`measurements` memuat baris aktif kunjungan, diurutkan menurut nomor gigi lalu ID di SQL. Staf mendapat relasi periodontal dan preferensi pasien lewat eager loading. Flag kedua props memakai izin yang dihitung untuk props `odontogram`. Portal pasien mendapat `odontogram_detail` hanya ketika odontogram terlihat, dengan `can.update = false`. Tanggal lahir, ID pencatat dan baris riwayat tidak masuk props. Saran umur dihitung saat kunjungan di zona cabang dari batas bernama 6 dan 13 di `DentitionSuggestion`. Bila tanggal lahir kosong, `age_years` dan `suggested` bernilai null.

**Bukti.** Pest sempit terintegrasi 306/306, 2.256 assertion (`mt-t12-2-03-green.log`). Test props mengaktifkan pemeriksaan lazy loading serta membuktikan jumlah query HTTP yang sama untuk nol dan delapan ukuran aktif. Pemeriksaan awal Larastan menemukan tipe union pada `findOrFail()` di factory baru. Kueri diselaraskan dengan `VisitFactory` memakai `whereKey()->firstOrFail()`. Larastan terarah kemudian lulus dengan 0 galat dan Pint lulus (`mt-t12-2-03-phpstan-verified.log`, `mt-t12-2-03-pint.log`). `route:list` memverifikasi kedua nama, metode, path dan middleware.

## MT-T12.2-04 — Catatan dan F2

Branch `docs/t12-2-04-catatan-periodontal`, berkas `project_doc/microtask/jalur/m12-b-catatan.md`.

### Perubahan dokumen untuk T12.8

| Berkas | Kebutuhan |
|---|---|
| `04-erd.md` §3–4 | Tambahkan relasi Visit, Patient, dan User pencatat ke banyak `periodontal_measurements`. Tambahkan Patient ke satu opsional `patient_dentition_preferences` serta User penyimpan ke banyak preferensi. |
| `05-backend-schema.md` §4.8 | Tambahkan kedua tabel, seluruh kolom, tipe, null, default, FK restrict dan enum sesuai dua migrasi. Catat indeks `(visit_id, superseded_at)`, `(patient_id, tooth_number)`, dan unik `patient_id` untuk preferensi. Ubah deskripsi `odontogram_entries.surface` agar mencakup kedua enum tanpa perubahan tipe SQL. Catat transaksi replace-set dan kunci pasien pada penyimpanan preferensi. |
| `03-system-design.md` §2.2, §5.4 | Tambahkan dua endpoint, status, payload, audit dan tipe props di atas. Catat bahwa visibilitas data periodontal mengikuti visibilitas odontogram pada portal pasien. |
| `08-testing.md` §2.2, §4 dan §6 | Daftarkan test baru dan dataset TC-36, sertakan bukti merah/hijau. Catat Concurrency dua kunjungan, pemeriksaan satu preferensi dan rantai audit, serta perbandingan query props. |
| `11-glossary.md` §2, §5–6 | Definisikan enam situs probing, kedalaman poket dan penanda >12, resesi bertanda, perdarahan, plak, pus, karang, permukaan akar/servikal/kelas 4 anterior, jenis gigi Permanen/Susu/Campuran, dan `superseded_at`. |
| `07-security.md` §5 dan §7 | Catat kedua endpoint di Policy `updateOdontogram`, tidak ada permission baru, visibilitas portal, serta pembatasan isi pada AuditLogResource. `save_periodontal` membatasi audit UI ke nomor gigi dan metadata metode/delegasi. `update_patient_dentition` menyembunyikan seluruh nilai preferensi di audit UI. |

**Perlu konfirmasi user.** Handoff menyebut pilihan jenis gigi manual oleh dokter. D-253 juga menetapkan `updateOdontogram` untuk kedua route. Sesuai konfirmasi koordinator, asisten dengan delegasi odontogram aktif dapat menyimpan pilihan itu, seperti pada eksperimen. Tidak ada perubahan Policy atau permission baru.

Situs probing berarti posisi distal, tengah, atau mesial di sisi bukal atau sisi dalam (palatal untuk rahang atas, lingual untuk rahang bawah). Resesi positif berarti tepi gusi bergeser ke akar dari batas email–sementum. Nilai negatif berarti tepi gusi berada di sisi mahkota dari batas itu. `superseded_at = null` menandakan ukuran masih aktif.

### Verifikasi batas perubahan

Pada baris backend dan test yang ditambahkan, `rg` keluar 1 untuk pola hex, `style={{`, `<button`, `<label`, `text-white`, penanda eksperimen, `console.`, dan `TODO`. Pencarian panggilan `delete()`, `forceDelete()`, dan `truncate()` juga keluar 1. Log `mt-t12-2-04-f3.log` membuktikan `routes/staff.php` hanya bertambah dua baris dan perubahan controller pasien hanya di `show()`. Harapan test lama tetap. Hasil F2 tersimpan di `storage/logs/orca/m12-b/`.

### Hasil F2 penuh

| Pemeriksaan | Hasil |
|---|---|
| `vendor/bin/pint --test` | Lulus. |
| `vendor/bin/phpstan analyse --memory-limit=1G` | Lulus, 0 galat. |
| `php artisan test -c phpunit.lane.xml --parallel --testsuite=Unit,Feature,Browser` | **Gagal**, 5.727/5.728 lulus, 46.859 assertion. Kasus keyboard `DoctorStatusBranchFlowTest.php:244` tidak menemukan judul dialog “Ubah cabang praktik drg. Heidi Mariska” pada `/admin/doctors`. Ketidakstabilan test ini saat paralel sudah dicatat di `m12-fase-3.md`. |
| `php artisan test --testsuite=Concurrency` | Lulus, 7/7, 440 assertion. |
| `npm run check` | Putaran pertama **gagal** dengan 0 galat dan 2 peringatan tipe `Buffer` dan `NodeJS.Timeout` di service WhatsApp. `denyWarnings` membuat exit 1. Pemeriksaan ulang **lulus**, 444 berkas lolos format dan 435 berkas lolos lint tanpa galat atau peringatan. |
| `npm run types:check` | Lulus. |
| `npm run test` | Lulus, 163 berkas, 1.189/1.189 test. |
| `npm run build` sebelum F2 | Lulus. |

Kedua tahap Pest memakai kunci `/tmp/toothfairy-f2.lock` dan melepasnya saat selesai. Concurrency memakai `phpunit.xml` asli. Dua pemeriksaan khusus service WhatsApp tidak berlaku karena jalur B tidak menyentuhnya. Log seluruh perintah ada di `storage/logs/orca/m12-b/mt-t12-2-04-f2-*.log`.

Pemeriksaan serial terarah pada kasus keyboard yang gagal lulus 1/1 dengan 21 assertion (`mt-t12-2-04-browser-serial.log`). Hasil putaran paralel tetap 5.727/5.728. Koordinator menerima bukti serial untuk menutup jalur dan akan menjalankan F2 penuh di `staging` setelah integrasi A dan B. Test lama tersebut tetap aktif dengan harapan yang sama.

Koordinator mengizinkan pengecualian satu kali untuk `npm --prefix whatsapp-service ci` di worktree B. Perintah memasang dari lockfile ke `node_modules` lokal dan lulus (`mt-t12-2-04-whatsapp-ci.log`). `npm run check` kemudian lulus (`mt-t12-2-04-f2-npm-check-verified.log`). Tidak ada perubahan berkas terlacak di `whatsapp-service`, service tidak dijalankan, dan storage tidak disalin.
