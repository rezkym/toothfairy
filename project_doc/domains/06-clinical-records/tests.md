# 06 Rekam medis — tests

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: test mana yang membuktikan tiap kebutuhan rekam medis, test keamanan dan tampilan yang wajib ada, dan pola test khusus domain. |
| Sumber kebenaran | `tests/Feature/{MedicalRecords,MedicalFiles,FollowUps,Assistants,Access,Patient,Patients,Database,Numbering}/`, `tests/Concurrency/ParallelMedicalRecordNumberTest.php`, `tests/Support/create-patient.php`, `tests/Browser/`, `resources/js/**/*.test.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) · [backend.md](backend.md) · [data.md](data.md) · [ui.md](ui.md) · [../07-odontogram/tests.md](../07-odontogram/tests.md) · [../../06-testing.md](../../06-testing.md) |

Strategi test umum (urutan TDD, jenis test, perintah lokal ringan, suite penuh hanya di GitHub Actions, pembagian shard Browser) ada di [06-testing](../../06-testing.md). Dokumen ini hanya memuat pemetaan dan pola yang khusus domain. Harapan test berasal dari [spec.md](spec.md), bukan dari perilaku kode.

Berkas test memakai Pest (PHP) dan Vitest (React). Pada tabel di bawah, kolom "Berkas" memuat berkas yang menyebut ID kebutuhan atau TC pada nama test-nya (diperiksa dengan `rg -l` pada `tests/` dan `resources/js/`). Kebutuhan yang tidak punya test tertulis "belum ada test".

## 1. TC-PRD → berkas test

### 1.1 Kebutuhan (ID di [spec.md §3](spec.md#3-kebutuhan))

| ID | Berkas Pest (Feature, Browser) | Berkas Vitest |
|---|---|---|
| AUTH-17 | `tests/Feature/Patients/CreatePatientTest.php`, `tests/Feature/Database/PatientsSchemaTest.php`, `tests/Feature/Database/PatientFactoryNumberTest.php`, `tests/Concurrency/FactoryNumberingTest.php`, `tests/Feature/Numbering/ReserveNextNumberTest.php`, `tests/Concurrency/ParallelMedicalRecordNumberTest.php` (TC-49) | Tidak berlaku |
| MED-01 | `tests/Feature/MedicalRecords/SaveMedicalRecordTest.php`, `tests/Feature/Database/MedicalRecordsSchemaTest.php`, `tests/Feature/Database/VisitsSchemaTest.php` | Tidak berlaku |
| MED-02 | `tests/Feature/MedicalRecords/SaveMedicalRecordTest.php`, `tests/Feature/MedicalRecords/ClinicalVersionTest.php`, `tests/Feature/MedicalRecords/StaffVisitShowTest.php`, `tests/Feature/Database/MedicalRecordsSchemaTest.php`, `tests/Browser/StaffVisitShowTest.php` | `pages/staff/visits/show.test.tsx`, `components/visits/medical-record-form.test.tsx`, `components/visits/medical-record-card.test.tsx` |
| MED-03 | `tests/Feature/MedicalRecords/SaveMedicalRecordTest.php` (TC-27) | `components/visits/medical-record-form.test.tsx` |
| MED-04 | `tests/Feature/MedicalRecords/RequestMedicalRecordChangeTest.php` (TC-25), `tests/Feature/MedicalRecords/ChangeRequestIndexTest.php`, `tests/Feature/Database/MedicalChangeRequestsSchemaTest.php`, `tests/Browser/StaffVisitShowTest.php` | `components/visits/request-change-dialog.test.tsx`, `components/visits/change-request-alerts.test.tsx`, `pages/staff/visits/show.test.tsx` |
| MED-05 | `tests/Feature/MedicalRecords/ReviewMedicalChangeRequestTest.php` (TC-26), `tests/Feature/MedicalRecords/ChangeRequestIndexTest.php`, `tests/Feature/MedicalRecords/ChangeRequestSearchTest.php`, `tests/Feature/MedicalRecords/ChangeRequestSortTest.php`, `tests/Browser/StaffChangeRequestsIndexTest.php` | `components/change-requests/*.test.tsx`, `pages/staff/change-requests/index.test.tsx` |
| MED-06 | `tests/Feature/Assistants/MedicalEditDelegationTest.php` (TC-28), `tests/Feature/MedicalRecords/StaffVisitShowTest.php` | `components/visits/medical-record-form.test.tsx` |
| MED-07 | `tests/Feature/FollowUps/SaveFollowUpTest.php`, `tests/Feature/MedicalRecords/ClinicalVersionTest.php`, `tests/Feature/FollowUps/StaffFollowUpsPropsTest.php`, `tests/Feature/FollowUps/PatientFollowUpsTest.php`, `tests/Feature/Database/FollowUpsSchemaTest.php`, `tests/Browser/StaffVisitFollowUpsTest.php`, `tests/Browser/PatientFollowUpsTest.php` | `components/follow-ups/*.test.tsx`, `pages/patient/follow-ups/index.test.tsx` |
| MED-08 | `tests/Feature/MedicalRecords/UpdateMedicalRecordVisibilityTest.php`, `tests/Feature/MedicalRecords/StaffVisitVisibilityTabTest.php`, `tests/Feature/Database/MedicalRecordVisibilitiesSchemaTest.php`, `tests/Feature/Patient/VisitHistoryPrivacyTest.php`, `tests/Browser/StaffVisitVisibilityTest.php` | `components/visits/visibility-panel.test.tsx` |
| MED-09 | Lihat [§2](#2-test-wajib-keamanantampilan) | Lihat [§2](#2-test-wajib-keamanantampilan) |
| MED-10 | `tests/Feature/FollowUps/SaveFollowUpTest.php`. Delegasi tindak lanjut belum ada, sehingga tidak ada test untuknya. | `components/follow-ups/follow-up-sheet.test.tsx`, `components/follow-ups/follow-up-status-dialog.test.tsx` |
| MED-11 | `tests/Feature/MedicalRecords/CrossDoctorHistoryTest.php` (TC-51), `tests/Feature/Patient/VisitHistoryPrivacyTest.php`, `tests/Feature/Patient/PatientHistoryListsTest.php`, `tests/Feature/Patients/StaffPatientTabListsTest.php`, `tests/Feature/Calendar/CalendarVisitHistoryTest.php`, `tests/Browser/PatientVisitsTest.php`, `tests/Browser/StaffPatientShowTest.php` | `pages/patient/visits/index.test.tsx`, `components/visits-history/patient-visit-table.test.tsx`, `components/visits-history/staff-visit-history-*.test.tsx` |
| MED-12 | Lihat [§2](#2-test-wajib-keamanantampilan) | Lihat [§2](#2-test-wajib-keamanantampilan) |
| FILE-01 | `tests/Feature/MedicalFiles/UploadMedicalFileTest.php` (TC-29) | `components/medical-files/medical-file-upload.test.tsx` |
| FILE-02 | `tests/Feature/MedicalFiles/UploadMedicalFileTest.php`, `tests/Feature/MedicalFiles/StaffMedicalFilesPropsTest.php`, `tests/Browser/StaffVisitFilesTest.php` | `components/medical-files/medical-file-list.test.tsx`, `components/medical-files/visit-files-panel.test.tsx` |
| FILE-03 | `tests/Feature/MedicalFiles/UploadMedicalFileTest.php`, `tests/Feature/MedicalFiles/UpdateMedicalFileVisibilityTest.php`, `tests/Feature/MedicalFiles/DownloadMedicalFileDualRoleTest.php` | Tidak berlaku |
| FILE-04 | `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php` (TC-30), `tests/Feature/MedicalFiles/MedicalDiskConfigTest.php`, `tests/Feature/MedicalFiles/UploadMedicalFileTest.php` | Tidak berlaku |
| FILE-05 | `tests/Feature/MedicalFiles/UpdateMedicalFileVisibilityTest.php`, `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php`, `tests/Feature/Patient/VisitHistoryPrivacyTest.php`, `tests/Browser/PatientVisitsTest.php` | `components/visits-history/patient-visit-file-list.test.tsx` |
| FILE-06 | `tests/Feature/MedicalFiles/UploadMedicalFileTest.php` | Tidak berlaku |
| FILE-07 | `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php`, `tests/Feature/MedicalFiles/UpdateMedicalFileVisibilityTest.php`, `tests/Feature/MedicalFiles/UploadMedicalFileTest.php` | `components/medical-files/medical-file-upload.test.tsx` |
| FILE-08 | `tests/Feature/MedicalFiles/UploadMedicalFileTest.php` | Tidak berlaku |
| ACCESS-10 | `tests/Feature/Assistants/MedicalEditDelegationTest.php` (TC-28), `tests/Feature/Assistants/MedicalEditDelegationRequestTest.php`, `tests/Feature/Assistants/DelegationIndexTest.php`, `tests/Feature/Assistants/DelegationAttentionTest.php`, `tests/Feature/Database/MedicalEditDelegationsSchemaTest.php`, `tests/Feature/Database/MedicalEditDelegationRequestsSchemaTest.php`, `tests/Browser/StaffDelegationsIndexTest.php`, `tests/Browser/AssistantDelegationsIndexTest.php` | `components/delegations/*.test.tsx`, `pages/staff/delegations/index.test.tsx`, `lib/format-date.test.tsx` (`isoToZonedDateTimeLocal`) |
| ACCESS-12 | `tests/Feature/MedicalRecords/CrossDoctorHistoryTest.php` (TC-51), `tests/Feature/Access/SuperadminMedicalAccessTest.php`, `tests/Feature/Access/SuperadminMedicalReadTest.php`, `tests/Feature/Calendar/CalendarVisitHistoryTest.php`, `tests/Browser/StaffVisitShowTest.php` | `components/visits-history/staff-visit-history-list.test.tsx` |
| ODONTO-09 | `tests/Feature/MedicalRecords/PrintVisitSummaryTest.php`, `tests/Browser/StaffVisitShowTest.php` | `components/visits/visit-detail-header.test.tsx` |

### 1.2 TC dari matriks uji PRD

| TC | Topik | Berkas |
|---|---|---|
| TC-25 | Asisten mengajukan perubahan catatan medis | `tests/Feature/MedicalRecords/RequestMedicalRecordChangeTest.php` |
| TC-26 | Dokter menyetujui atau menolak permintaan perubahan | `tests/Feature/MedicalRecords/ReviewMedicalChangeRequestTest.php` |
| TC-27 | Dokter menyimpan catatan medis | `tests/Feature/MedicalRecords/SaveMedicalRecordTest.php` |
| TC-28 | Delegasi edit (beri, cabut, kedaluwarsa, masa berlaku wajib) | `tests/Feature/Assistants/MedicalEditDelegationTest.php` |
| TC-29 | Unggah lampiran (tipe, ukuran, banyak berkas) | `tests/Feature/MedicalFiles/UploadMedicalFileTest.php`, `tests/Feature/MedicalFiles/UpdateMedicalFileVisibilityTest.php` |
| TC-30 | Unduh lampiran terotorisasi | `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php`, `tests/Feature/Patient/VisitHistoryPrivacyTest.php` |
| TC-36 | Pengubahan ID di URL/body (IDOR) pada kunjungan, permintaan perubahan, tindak lanjut | `tests/Feature/Access/IdorTest.php` (blok kunjungan, permintaan perubahan, tindak lanjut), `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php` |
| TC-49 | Sepuluh No. RM paralel tanpa ganda | `tests/Concurrency/ParallelMedicalRecordNumberTest.php` |
| TC-51 | Dokter membaca riwayat lintas dokter, tidak dapat mengedit | `tests/Feature/MedicalRecords/CrossDoctorHistoryTest.php`, `tests/Browser/StaffVisitShowTest.php` |

TC-48 milik domain odontogram ([../07-odontogram/tests.md](../07-odontogram/tests.md)).

### 1.3 Aturan yang belum punya test

| Aturan | Keterangan |
|---|---|
| Audit jenis gigi dan hak ubah rekam medis sebagai kelompok audit tersendiri | Lima aksi delegasi tercatat di `medical-edit-rights` (`MedicalEditDelegationTest.php`, `MedicalEditDelegationRequestTest.php`, `RevokeAssignmentTest.php`); jenis gigi di `medical-records` dan tersembunyi dari Admin, dokter, dan asisten (`PatientDentitionTest.php`); pemindahan catatan lama (`tests/Feature/Database/AuditLogGroupMigrationTest.php`). Rincian di [10-reports-audit/tests.md](../10-reports-audit/tests.md). |
| Enum `DelegationRequestStatus` | Belum ada test unit khusus enum ini di `tests/Unit/Enums`; nilainya diperiksa tidak langsung lewat test permintaan delegasi. |

## 2. Test wajib keamanan/tampilan

Test berikut wajib ada dan hijau; menghapus atau melonggarkannya melanggar aturan produk di [spec.md](spec.md).

| Topik | Yang dibuktikan | Berkas |
|---|---|---|
| Catatan internal tidak sampai ke pasien (MED-09) | Respons Inertia portal pasien tidak memuat `internal_note`; field berstatus tersembunyi tidak ada di props pasien; field bawaan terlihat hanya `summary` dan `recommendation`. | `tests/Feature/Patient/VisitHistoryPrivacyTest.php`, `tests/Feature/MedicalRecords/UpdateMedicalRecordVisibilityTest.php`, `resources/js/pages/patient/visits/show.test.tsx` |
| Arahan informasi medis lengkap (MED-12) | Halaman detail kunjungan pasien menampilkan alert "Untuk informasi medis lengkap, silakan minta ke petugas klinik." | `tests/Feature/Patient/VisitHistoryPrivacyTest.php`, `tests/Browser/PatientVisitsTest.php`, `resources/js/pages/patient/visits/show.test.tsx` |
| 403 tanpa izin, 404 di luar lingkup | Pasien dan akun tanpa izin mendapat 403; kunjungan, permintaan, tindak lanjut, dan lampiran milik dokter lain atau yang tidak ada mendapat 404 tanpa data dan tanpa perubahan. | `tests/Feature/Access/IdorTest.php`, `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php`, `tests/Feature/MedicalFiles/UploadMedicalFileTest.php` |
| Lampiran privat | Disk `medical` privat dan tidak punya URL publik; unduhan lewat route terotorisasi; lampiran tersembunyi tidak dapat diunduh pasien. | `tests/Feature/MedicalFiles/MedicalDiskConfigTest.php`, `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php` |
| Tipe berkas dari isi, nama acak | Berkas dengan ekstensi menipu ditolak; nama di disk acak. | `tests/Feature/MedicalFiles/UploadMedicalFileTest.php` |
| Tanpa hard delete | Semua kunci asing tabel klinis memakai `restrictOnDelete` (tidak ada `cascade` atau `nullOnDelete`). | `tests/Feature/Database/MedicalRecordsSchemaTest.php`, `tests/Feature/Database/VisitsSchemaTest.php`, `tests/Feature/Database/FollowUpsSchemaTest.php`, `tests/Feature/Database/MedicalChangeRequestsSchemaTest.php`, `tests/Feature/Database/MedicalEditDelegationsSchemaTest.php`, `tests/Feature/Database/MedicalEditDelegationRequestsSchemaTest.php`, `tests/Feature/Database/MedicalRecordVisibilitiesSchemaTest.php` |
| Delegasi hanya pada field, dokter, cabang, dan waktu yang ditentukan | Delegasi dokter lain, cabang lain, dicabut, kedaluwarsa, atau penugasan tidak aktif tidak berlaku; masa berlaku wajib, di masa depan, dan paling lama 30 hari (tepat 30 hari diterima, lebih satu menit ditolak; D-502, D-597); delegasi masih berlaku tepat di `valid_until`; permintaan ganda yang menunggu ditolak, juga yang tanggalnya sudah lewat, dan yang beda cabang, dokter, asisten atau sudah diputuskan tidak menahan (D-505, D-598). | `tests/Feature/Assistants/MedicalEditDelegationTest.php`, `tests/Feature/Assistants/MedicalEditDelegationRequestTest.php` |
| Permintaan perubahan tidak mengubah catatan aktif sebelum disetujui | Status `pending` tidak mengubah catatan; persetujuan menerapkan perubahan sekali; `base_version` yang berbeda menjadi `conflict`. | `tests/Feature/MedicalRecords/RequestMedicalRecordChangeTest.php`, `tests/Feature/MedicalRecords/ReviewMedicalChangeRequestTest.php` |
| Audit | Simpan catatan, ajuan, keputusan, unggah, unduh, ubah visibilitas, dan aksi delegasi tercatat pada log yang benar dengan pelaku dan sasaran. | `tests/Feature/MedicalRecords/SaveMedicalRecordTest.php`, `tests/Feature/MedicalRecords/ReviewMedicalChangeRequestTest.php`, `tests/Feature/MedicalFiles/UploadMedicalFileTest.php`, `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php`, `tests/Feature/Assistants/MedicalEditDelegationTest.php` |
| Kunci `tab` tetap setelah aksi | Setelah aksi pada tab Permintaan delegasi (setujui, tolak), tab tetap Permintaan dan fokus kembali ke pemicu tab; pindah tab membawa cari dan paginasi tiap tab. | `tests/Browser/StaffDelegationsLayoutTest.php`, `tests/Browser/StaffDelegationsIndexTest.php`, `resources/js/pages/staff/delegations/index.test.tsx` |
| Tab kunjungan ber-URL | Tab aktif mengikuti `?tab=`; nilai tak dikenal jatuh ke Pemeriksaan; `aria-current` pada tab aktif. | `resources/js/pages/staff/visits/show.test.tsx`, `tests/Browser/StaffVisitShowTest.php` |
| Penanda menu aktif (`use-current-url`) | Tautan dengan query (misalnya `?tab=`) hanya aktif bila query cocok; kecocokan awalan path memakai path tanpa query. | `resources/js/hooks/use-current-url.test.tsx` |
| Sheet form | Isi sheet delegasi, jadwal kontrol, dan detail permintaan, pengiriman, galat 422 per field (termasuk galat batas 30 hari), batas `max` "Berlaku sampai" dalam jam cabang, dan penutupan. | `resources/js/components/delegations/grant-delegation-sheet.test.tsx`, `resources/js/components/delegations/request-delegation-sheet.test.tsx`, `resources/js/components/delegations/delegation-request-sheet.test.tsx`, `resources/js/components/follow-ups/follow-up-sheet.test.tsx`, `resources/js/components/change-requests/change-request-sheet.test.tsx` |
| URL notifikasi permintaan delegasi | Notifikasi permintaan delegasi untuk dokter menuju `/staff/delegations?tab=permintaan`; penerima lain tanpa URL. | `tests/Feature/Notifications/MarkNotificationReadTest.php`, `tests/Feature/Assistants/MedicalEditDelegationRequestTest.php` |
| Superadmin hanya membaca, Admin tanpa akses klinis | Superadmin ditolak 403 di semua endpoint tulis klinis, juga bila izin `medical-*` diberikan manual; endpoint baca terbuka selama role-nya memegang `medical-records.view`; Admin tidak memegang izin klinis. | `tests/Feature/Access/SuperadminMedicalAccessTest.php` |
| Pencatatan baca Superadmin | Setiap pembukaan menulis satu `view_medical_records` tanpa isi klinis; gagal menulis menggagalkan permintaan; hanya muat ulang notifikasi yang tidak dicatat. | `tests/Feature/Access/SuperadminMedicalReadTest.php` |
| Akun dokter sekaligus asisten (D-485, D-599, [spec.md §4.4](spec.md#44-siapa-boleh-menyimpan-langsung)) | Di praktik penugasan asisten aktif: halaman terbuka dengan catatan internal, tanpa log lintas dokter dan kartu riwayat dokter lain, kondisi terakhir odontogram hanya dokter dan cabang yang sama; simpan catatan, odontogram, periodontal, jenis gigi, dan visibilitas hanya lewat izin edit dengan audit `method: delegation`; field di luar izin dan catatan internal 422; tanpa izin 403; PDF tanpa log lintas dokter; ajukan perubahan boleh; tindak lanjut 403; lampiran seperti asisten. Penugasan dicabut atau praktik tidak sah: kembali ke aturan dokter lain. Kunjungan sendiri: aturan dokter pemilik, tidak mengajukan perubahan (403). Perilaku dokter murni dan asisten murni dijaga test lama di baris MED-03 sampai MED-08, FILE-03, ACCESS-12, dan ODONTO-09. | `tests/Feature/MedicalRecords/DualRoleDelegationTest.php`, `tests/Feature/Odontogram/DualRoleOdontogramTest.php`, `tests/Feature/MedicalFiles/DualRoleMedicalFileTest.php` |
| Cek versi simpanan klinis ([spec.md §4.18](spec.md#418-cek-versi-pada-simpanan-klinis)) | Keempat jalur: simpan dari versi lama ditolak pada `base_version` dengan data, versi, audit, dan notifikasi tidak berubah; simpan pertama ganda; `base_version` tidak ada atau tidak sah; isi sama dengan versi lama ditolak dan dengan versi cocok tanpa naik versi; tiga simpan beruntun memakai `saved_version`; permintaan perubahan disetujui lalu layar lama ditolak; bentuk flash `saved_version`; data dengan versi 0; izin tetap 403/404. Dua proses serentak: tepat satu berhasil; simpan pertama di dua kunjungan berbeda sama-sama berhasil. | `tests/Feature/MedicalRecords/ClinicalVersionTest.php`, `tests/Concurrency/ParallelClinicalSaveTest.php`, `tests/Feature/Database/{VisitsSchemaTest,FollowUpsSchemaTest,PeriodontalToothVersionsSchemaTest}.php` |
| Layar memegang versi ([spec.md §4.18](spec.md#418-cek-versi-pada-simpanan-klinis)) | Versi saat layar dibuka tetap dikirim walau props berubah; sukses memakai `saved_version` yang identitasnya cocok; tanpa yang cocok tampil "belum pasti"; isian yang diketik tetap; tambah tindak lanjut tanpa versi; muat ulang hanya dari klik, pada tab yang sama. Browser 390/768/1440: simpan orang lain lalu simpan dari layar. | `resources/js/lib/clinical-version.test.tsx`, `components/visits/medical-record-form.test.tsx`, `components/follow-ups/{follow-up-sheet,follow-up-status-dialog,visit-follow-ups-panel}.test.tsx`, `tests/Browser/ClinicalVersionConflictTest.php` |
| Responsif 390/768/1440 | Layout delegasi, profil pasien, dan kunjungan petugas diperiksa di lebar ponsel dan desktop oleh Browser. | `tests/Browser/StaffDelegationsLayoutTest.php`, `tests/Browser/StaffPatientProfileLayoutTest.php`, `tests/Browser/StaffVisitShowTest.php` |

## 3. Pola khusus domain

- **No. RM paralel.** Test `tests/Concurrency/ParallelMedicalRecordNumberTest.php` menjalankan sepuluh proses PHP terpisah (`Process::pool`) yang masing-masing menjalankan `tests/Support/create-patient.php` pada database `toothfairy_poli_gigi_testing`, lalu memeriksa sepuluh No. RM `RM-2026-NNNNN` berurutan tanpa ganda dan `number_sequences.last_number` bertambah sepuluh. Dua kasus data: urutan kosong dan urutan di ambang lima digit (`last_number` 99995). Test ini serial, tidak boleh dijalankan dengan `--parallel`, dan hanya dijalankan di CI atau saat perubahan menyentuh penomoran ([06-testing](../../06-testing.md)).
- **Simpan klinis serentak.** `tests/Concurrency/ParallelClinicalSaveTest.php` menjalankan dua proses `tests/Support/save-clinical-record.php` dengan versi yang sama: rekam medis pertama dan yang sudah ada, odontogram, gigi periodontal yang sama, dan tindak lanjut menghasilkan tepat satu simpan dan satu audit; dua gigi berbeda, dan isian pertama rekam medis serta gigi di dua kunjungan berbeda, sama-sama berhasil. Pada dua kunjungan berbeda, tiap proses menunggu yang lain tepat sebelum `INSERT` pertamanya, tanpa jeda waktu.
- **Waktu dibekukan.** Test yang bergantung pada tahun No. RM atau `valid_until` delegasi memakai `travelTo`/`now()` tetap agar tidak bergantung jam sistem; zona waktu cabang diuji secara eksplisit.
- **Factory.** Data dibuat lewat factory yang tercantum di [data.md](data.md) bagian 5 (`VisitFactory`, `MedicalRecordFactory`, `MedicalRecordVisibilityFactory`, `MedicalChangeRequestFactory`, `MedicalEditDelegationFactory`, `MedicalEditDelegationRequestFactory`, `FollowUpFactory`, `PatientFactory`). Factory pasien mengisi No. RM dengan penomoran aplikasi yang sama (urutan yang sama dengan `CreatePatient`, tahun menurut zona klinik, nilai eksplisit dihormati, `make()` dan `raw()` belum bernomor); ini diuji di `tests/Feature/Database/PatientFactoryNumberTest.php`, dan di suite tanpa transaksi test oleh `tests/Concurrency/FactoryNumberingTest.php`. Seeder demo diuji di `tests/Feature/Database/DemoDataSeederTest.php` dan `tests/Feature/Database/NearNowScheduleSeederTest.php`.
- **Dataset IDOR.** `IdorTest.php` memakai dataset `with([...])` berisi nama route, metode, dan payload; saat menambah route klinis baru, tambahkan barisnya ke dataset yang sesuai (kunjungan, permintaan perubahan, tindak lanjut).
- **Keterbatasan server uji multipart (Pest Browser).** Server uji Pest Browser (`LaravelHttpServer::parseMultipartBody`) meratakan nama bertingkat `files[0]` dan `files[1]`, sehingga server tidak pernah menerima array `files` dan selalu membalas 422 pada key `files`. Karena itu `tests/Browser/StaffVisitFilesTest.php` hanya membuktikan isi permintaan dari sisi browser dan tampilan 422 nyata. Unggah banyak berkas dengan toast sukses dibuktikan oleh `tests/Feature/MedicalFiles/UploadMedicalFileTest.php`, urutan pesan `files.N` oleh `components/medical-files/medical-file-upload.test.tsx`, dan unggah nyata dicek manual saat uji penerimaan pengguna.
- **Vitest.** Komponen domain di `resources/js/components/{visits,change-requests,delegations,follow-ups,medical-files,visits-history}/*.test.tsx` dan halaman di `resources/js/pages/{staff/visits,staff/change-requests,staff/delegations,patient/visits,patient/follow-ups}/*.test.tsx` diuji dengan Vitest dan Testing Library: peran dan nama aksesibel, teks UI pada [ui.md](ui.md) bagian 2 dan 4, serta keadaan kosong.
- **Browser (Pest Browser).** Berkas `tests/Browser/{StaffVisit*,StaffChangeRequestsIndexTest,StaffDelegations*,AssistantDelegationsIndexTest,PatientVisitsTest,PatientFollowUpsTest,StaffPatientShowTest,StaffPatientProfileLayoutTest}.php` memeriksa alur nyata, fokus keyboard, dan lebar 390/768/1440. Di Mac hanya berkas halaman yang disentuh yang dijalankan, serial; suite penuh di GitHub Actions (tiga shard) ([06-testing](../../06-testing.md#cara-menjalankan)).

## 4. Bank tindakan

Harapan dari [spec-bank-tindakan.md](spec-bank-tindakan.md). Matriks pelaku ada di dataset `pelaku bank tindakan` di `tests/Feature/Admin/TreatmentManagementTest.php`: Superadmin, Admin cabang pemilik, Admin cabang lain, Admin tanpa cabang, dokter, asisten, pasien, Admin sekaligus dokter tanpa cabang, dan Superadmin tanpa `settings.manage`.

### 4.1 Siapa boleh apa

| Aksi ([spec-bank-tindakan.md §3](spec-bank-tindakan.md#3-siapa-boleh-apa)) | Berkas test |
|---|---|
| Melihat halaman | `tests/Feature/Admin/TreatmentManagementTest.php` (hak lihat tiap pelaku, tamu, saringan cabang, isi halaman) |
| Menambah | `tests/Feature/Admin/TreatmentManagementTest.php` (hak menambah tiap pelaku, cabang yang dipilih atau terisi otomatis, semua cabang nonaktif) |
| Menonaktifkan dan mengaktifkan tindakan bawaan | `tests/Feature/Admin/TreatmentManagementTest.php` (hak mengubah tiap pelaku), `tests/Browser/TreatmentManagementFlowTest.php` |
| Mengganti nama tindakan bawaan | `tests/Feature/Admin/TreatmentManagementTest.php` (nama bawaan, cabang, dan kode ditolak), `resources/js/components/admin/treatment-sheet.test.tsx` |
| Mengubah tindakan tambahan Superadmin | `tests/Feature/Admin/TreatmentManagementTest.php` (hak mengubah tiap pelaku) |
| Mengubah tindakan cabang | `tests/Feature/Admin/TreatmentManagementTest.php` (hak mengubah tiap pelaku), `tests/Feature/Access/IdorTest.php` |
| Menghapus (tidak ada) | `tests/Feature/Admin/TreatmentManagementTest.php` (tidak ada route hapus), `resources/js/components/admin/treatment-sheet.test.tsx`, `resources/js/pages/admin/treatments.test.tsx` |

### 4.2 Perilaku

| Perilaku | Berkas test |
|---|---|
| Data bawaan pada instalasi baru; dijalankan dua kali tidak menggandakan atau menimpa; kode baru ditambahkan; nama bentrok masuk nonaktif dan dilaporkan; berkas tidak sah ditolak | `tests/Feature/Database/TreatmentSeederTest.php`, `tests/Feature/Database/DatabaseSeederTest.php` |
| Bentuk tabel, indeks unik nama aktif, dan cabang yang punya tindakan tidak dapat dihapus | `tests/Feature/Database/TreatmentsSchemaTest.php` |
| Nama: rapi spasi, wajib, paling panjang 100, kembar ditolak per lingkup, pesan menyebut cabang hanya untuk Superadmin | `tests/Feature/Admin/TreatmentManagementTest.php` |
| Nama sama bersamaan (dua orang menambah, atau satu menambah dan satu mengaktifkan): tepat satu berhasil | `tests/Concurrency/ParallelTreatmentNameTest.php` dengan `tests/Support/attempt-treatment-name.php` |
| Kiriman dipalsukan (ID tindakan cabang lain, cabang lain saat menambah, `code`, status, urutan) | `tests/Feature/Access/IdorTest.php`, `tests/Feature/Admin/TreatmentManagementTest.php` |
| Catatan aktivitas: dicatat, batal bila catatan gagal, tidak dicatat bila nilai sama; hanya terlihat Superadmin | `tests/Feature/Admin/TreatmentManagementTest.php`, `tests/Feature/Admin/AuditLogTest.php`, `tests/Feature/Admin/AuditLogBranchScopeTest.php`, `tests/Feature/Admin/AuditLogPracticeScopeTest.php` |
| Masa simpan catatan kelompok `treatments` | `tests/Unit/Support/AuditRetentionTest.php` |
| Jumlah query daftar tetap | `tests/Feature/Admin/TreatmentManagementTest.php` |
| Menu per peran | `tests/Browser/AuditLogFlowTest.php`, `resources/js/components/app-sidebar.test.tsx`, `resources/js/components/app-sidebar-nested.test.tsx` |
| Halaman, tabel, saringan, dan panel | `resources/js/pages/admin/treatments.test.tsx`, `resources/js/components/admin/{treatment-table,treatment-filters,treatment-sheet}.test.tsx`, `resources/js/lib/data-table-adoption.test.tsx` |
| Alur nyata, keyboard, lebar 390/768/1440 halaman, dan badge status lurus di ponsel | `tests/Browser/TreatmentManagementFlowTest.php` |
| [Kotak pilihan banyak](../../design/04-components/01-buttons-forms.md#12-kotak-pilihan-banyak-multicombobox): keyboard, fokus, pengumuman pembaca layar, petunjuk tidak ditemukan | `resources/js/components/multi-combobox.test.tsx`, `resources/js/components/ui/command.test.tsx` |
| Kotak pilihan banyak di browser pada lebar 390/768/1440 | belum ada test (komponen belum dipakai halaman mana pun) |
| Tindakan cabang tidak dapat dipakai di cabang lain; tindakan Superadmin dapat dipilih di semua cabang | belum ada test (belum ada form yang memilih tindakan) |
