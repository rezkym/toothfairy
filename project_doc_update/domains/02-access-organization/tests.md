# Akses & organisasi — pemetaan test

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: ID kebutuhan dan kasus uji PRD domain ini diuji di berkas test mana, apa yang wajib diuji (keamanan, tampilan), dan pola khusus di domain ini. |
| Sumber kebenaran | `tests/Feature/Access/`, `tests/Feature/Admin/`, `tests/Feature/Assistants/`, `tests/Feature/Database/`, `tests/Browser/`, `tests/Concurrency/`, `resources/js/**/*.test.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [ui.md](ui.md), [../../06-testing.md](../../06-testing.md) |

Aturan umum pengujian (TDD, tingkat test, cara menjalankan, CI) ada di [../../06-testing.md](../../06-testing.md); di sini hanya pemetaan dan kekhususan domain ini. Kolom "Berkas test" hanya memuat berkas yang ada di repositori. Kebutuhan tanpa test ditulis "belum ada test".

## 1. TC PRD → berkas test

Awalan path: `tests/Feature/…` (Pest), `tests/Browser/…` (browser), `tests/Concurrency/…`. Nama berkas ditulis tanpa awalan folder bila folder disebut di kolom pertama.

### 1.1 Kebutuhan ACCESS, SCHED, OPS, BR

| ID | Folder | Berkas test |
|---|---|---|
| ACCESS-01 | `Feature/Database/` | `RoleAndPermissionSeederTest` |
| ACCESS-02 | `Feature/Auth/`, `Feature/Database/` | `CreateSuperadminCommandTest`; `RoleAndPermissionSeederTest`, `DemoDataSeederTest` |
| ACCESS-03 | `Feature/Assistants/`, `Feature/Database/`, `Browser/` | `AssistantInviteTest`, `AssistantInviteRevokeByAdminTest`; `DoctorAssistantInvitesSchemaTest`; `AssistantInviteFlowTest` |
| ACCESS-04 | `Feature/Database/`, `Feature/Assistants/`, `Feature/Access/`, `Browser/` | `DoctorAssistantAssignmentsSchemaTest`; `AssistantInviteTest`, `RevokeAssignmentTest`; `PracticeScopeTest`; `AssignmentOnboardingFlowTest` |
| ACCESS-05 | `Feature/Schedules/`, `Feature/Assistants/`, `Feature/Access/`, `Browser/` | `PracticeScheduleManagementTest`; `AssignmentOnboardingTest`; `IdorTest`, `PracticeScopeTest`; `AssignmentOnboardingFlowTest` |
| ACCESS-06 | `Feature/Admin/`, `Feature/Assistants/`, `Feature/Access/`, `Browser/` | `UserAccountStatusTest`, `UserAccessManagementTest`; `MedicalEditDelegationTest`, `RevokeAssignmentTest`; `IdorTest`; `AssistantInviteFlowTest` |
| ACCESS-07 | `Feature/Access/` (tersebar di banyak domain) | `IdorTest`, `PracticeScopeTest`, `AdminBranchScopeTest`, `AdminBranchWorkAreasTest` |
| ACCESS-08 | `Feature/Admin/` | `UserManagementTest`, `UserListFilterTest`, `DoctorManagementTest`, `UserAccountStatusTest`, `BranchManagementTest`, `DoctorStatusManagementTest`; `ToothCondition…` dan `ConsentText…` milik [../11-admin-settings/tests.md](../11-admin-settings/tests.md) |
| ACCESS-09 | `Feature/Admin/`, `Feature/Access/` | `UserManagementTest`, `DoctorManagementTest`, `DoctorBranchManagementTest`, `BranchManagementTest`; `AdminWithoutBranchGateTest` |
| ACCESS-10 | milik domain 06 | `MedicalEditDelegationTest`, `MedicalEditDelegationRequestTest`, `DelegationIndexTest`, `IdorTest`, `AdminBranchScopeTest` (lihat [../06-clinical-records/tests.md](../06-clinical-records/tests.md)); pencabutan berantai: §2 |
| ACCESS-11 | `Feature/Access/` | `DoctorWithoutAssistantTest` |
| ACCESS-12 | milik domain 06 | `CrossDoctorHistoryTest`, `SuperadminMedicalAccessTest`, dan lain-lain (lihat [../06-clinical-records/tests.md](../06-clinical-records/tests.md)) |
| SCHED-01 | `Feature/Admin/`, `Feature/Database/`, `Browser/` | `BranchManagementTest`; `ClinicSeederTest`, `BranchesSchemaTest`, `ClinicsSchemaTest`; `BranchManagementFlowTest` |
| SCHED-02 | `Feature/Admin/`, `Feature/Database/`, `Browser/` | `DoctorManagementTest`; `DoctorsSchemaTest`, `DoctorBranchesSchemaTest`; `DoctorManagementFlowTest` |
| SCHED-14 | `Feature/Schedules/`, `Feature/Database/` | `DoctorLateToleranceTest`; `DoctorsSchemaTest` |
| OPS-07 | `Feature/Admin/`, `Browser/` | `BranchManagementTest`, `DoctorStatusManagementTest`, `DoctorBranchManagementTest`; `DoctorStatusBranchFlowTest`, `BranchManagementFlowTest` |
| BR-09, BR-10, BR-17, BR-28 | mengikuti kebutuhan terkait | BR-09 → ACCESS-05, SCHED-14; BR-10 → ACCESS-04; BR-17 → SCHED-01; BR-28 → ACCESS-11 |
| Q12 | — | belum ada test (keputusan klinik dan PIC adalah data, bukan perilaku) |
| Q6, Q11, Q18, Q31, Q33, Q37, Q60 | mengikuti kebutuhan terkait | Q6 → ACCESS-01; Q11 → ACCESS-02; Q18/Q31 → SCHED-01; Q33 → ACCESS-05; Q37 → ACCESS-04; Q60 → ACCESS-11 |

### 1.2 Kasus uji PRD (TC)

| TC | Isi singkat | Berkas test |
|---|---|---|
| TC-11 | Banyak dokter dan cabang tanpa kebocoran | `Feature/Access/PracticeScopeTest`, `Feature/Schedules/PracticeScheduleManagementTest` |
| TC-12 | Undangan dibuat dokter, diterima asisten | `Feature/Assistants/AssistantInviteTest`, `Concurrency/ParallelAssistantInviteTest`, `Browser/AssistantInviteFlowTest` |
| TC-13 | Onboarding tanpa toleransi atau jadwal ditolak | `Feature/Assistants/AssignmentOnboardingTest`, `Browser/AssignmentOnboardingFlowTest` |
| TC-14 | Toleransi tunggal per dokter, perubahan tercatat | `Feature/Schedules/DoctorLateToleranceTest` (milik [../03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md)) |
| TC-36 | Ubah ID di URL di luar lingkup ditolak | `Feature/Access/IdorTest` (dataset semua route berparameter) — katalog milik domain ini; [../../04-security-privacy.md](../../04-security-privacy.md) menaut ke sini |
| TC-50 | Dokter tanpa asisten menjalankan jadwal, persetujuan, antrean | `Feature/Access/DoctorWithoutAssistantTest`; tiap domain membawa bagiannya sendiri |

### 1.3 Berkas test lain milik domain ini

Berkas yang tidak membawa ID kebutuhan sendiri, dikelompokkan menurut perilaku.

| Perilaku | Berkas test |
|---|---|
| Admin cabang: relasi, lingkup, area kerja | `Feature/Access/AdminBranchRelationTest`, `AdminBranchScopeTest`, `AdminBranchWorkAreasTest`; `Feature/Admin/AdminBranchAssignmentTest`, `AdminBranchOwnManagementTest`, `AdminBranchUserManagementTest`, `AdminDoctorPracticeTest`; `Browser/AdminBranchOwnFlowTest`, `AdminBranchUserFlowTest`, `AdminBranchWorkAreasFlowTest`, `AdminDoctorPracticeFlowTest` |
| Superadmin tanpa rekam medis | `Feature/Access/SuperadminMedicalAccessTest` (milik 06 untuk sisi klinis) |
| Kelola pengguna | `Feature/Admin/UserActionRulesTest`, `UserPhoneChangeTest`, `UserAccessManagementTest`; `Browser/UserManagementFlowTest`, `UserAccessManagementFlowTest` |
| Kelola dokter dan cabang praktik | `Feature/Admin/DoctorListTest`, `CheckDoctorHasUnfinishedAppointmentsTest`, `DoctorBranchManagementTest`, `DoctorStatusManagementTest` |
| Undangan dan daftar asisten | `Feature/Admin/DoctorAssistantInviteListTest`; `Feature/Assistants/AssistantInviteAcceptThrottleTest`, `AssistantInviteCanRevokeFlagTest`, `AssistantInviteRevokeByAdminTest`, `AssistantInviteRevokeDualAccountTest`, `AssistantListPaginationTest`, `AssistantListSortTest`, `AssistantRevokeRedirectQueryTest`; `Browser/DoctorAssistantInvitesFlowTest`, `StaffAssistantsLayoutTest` |
| Audit perubahan domain ini | `Feature/Admin/ActivityLogBranchesTest`, `ActivityLogPracticesTest` |
| Seeder, factory, skema | `Feature/Database/AdminBranchesSchemaTest`, `AdminRolePackageSeederTest`, `DatabaseSeederTest`, `DemoAdminSeederTest`, `ReleaseAdminDirectPermissionsTest`, `UsersPrimarySuperadminSchemaTest` |
| Halaman pertama akun tanpa akses | `Browser/FirstPageNoAccessFlowTest` |
| Komponen dan halaman (Vitest) | `resources/js/pages/admin/{users,branches,doctors}.test.tsx`, `pages/staff/assistants/index.test.tsx`, `pages/staff/onboarding/show.test.tsx`, `pages/dashboard.test.tsx`; komponen di `components/admin/user-*`, `components/branches/`, `components/doctors/`, `components/assistants/`, `components/onboarding/` |

Catatan: `ReleaseAdminDirectPermissionsTest` menguji pelepasan izin langsung dari Admin (peristiwa lama); setelah izin langsung per akun dihapus seluruhnya, cakupannya menyesuaikan pekerjaan kode terpisah di [spec.md §4.1](spec.md#41-model-hak-akses).

## 2. Test wajib

### 2.1 Keamanan

Setiap butir wajib punya test; keterangan "ada" merujuk berkas di §1, "belum ada test" berarti pekerjaan kode terpisah.

| Butir | Status |
|---|---|
| Setiap route berparameter di luar lingkup dokter/cabang ditolak (404/403) tanpa kebocoran data (TC-36) | ada (`IdorTest`) |
| Admin tanpa cabang ditolak untuk semua kemampuan; props izin kosong | ada (`AdminWithoutBranchGateTest`) |
| Admin cabang hanya melihat dan mengubah objek di cabangnya; di luar lingkup 404 | ada (`AdminBranchScopeTest`, `AdminBranchWorkAreasTest`) |
| Admin cabang tidak dapat membuat cabang/akun/dokter, mengubah role atau cabang Admin, zona waktu, status cabang; ditolak dengan galat validasi | ada (`AdminBranchOwnManagementTest`, `AdminBranchUserManagementTest`) |
| Superadmin utama tidak dapat diubah, dinonaktifkan, di-reset siapa pun; Superadmin aktif terakhir tidak dapat dicabut atau dinonaktifkan | ada (`UserActionRulesTest`, `UserAccountStatusTest`) |
| Ganti nomor HP hanya Superadmin, hanya akun nonaktif, bukan Superadmin utama atau akun sendiri; nomor tidak masuk audit | ada (`UserPhoneChangeTest`) |
| Asisten tanpa penugasan `active` tidak mengakses data dokter itu; asisten yang dicabut kehilangan akses seketika | ada (`PracticeScopeTest`, `RevokeAssignmentTest`) |
| Asisten belum onboarding hanya dapat membuka halaman yang diizinkan gerbang | ada (`AssignmentOnboardingTest`) |
| Pencabutan penugasan mencabut berantai semua delegasi edit medis aktif pasangan yang sama dalam satu transaksi | ada (`RevokeAssignmentTest`); aturan delegasi diuji di [../06-clinical-records/tests.md](../06-clinical-records/tests.md) |
| Kode undangan: hanya hash tersimpan, tampil satu kali, tidak masuk audit; kode salah/kedaluwarsa/dicabut/terpakai memberi pesan seragam | ada (`AssistantInviteTest`) |
| Penerimaan undangan dibatasi 5 percobaan per menit per akun | ada (`AssistantInviteAcceptThrottleTest`) |
| Dua penerimaan paralel untuk pasangan yang sama diserialkan | ada (`Concurrency/ParallelAssistantInviteTest`) |
| Dokter tidak dapat membuat undangan di cabang yang bukan praktiknya; Superadmin/Admin tidak membuat undangan | ada (`AssistantInviteTest`) |
| Pembatalan undangan: dokter pemilik, Admin cabang undangan, Superadmin; Admin cabang lain 404, Admin tanpa cabang 403 | ada (`AssistantInviteRevokeByAdminTest`, `AssistantInviteRevokeDualAccountTest`) |
| Pendaftaran baru ke praktik nonaktif ditolak semua pelaku | ada (`Feature/Appointments/InactivePracticeBookingTest`; milik [../04-booking/tests.md](../04-booking/tests.md)); akibat nonaktif pada tampilan dan sesi diuji di `DoctorStatusManagementTest`, `DoctorBranchManagementTest` |
| Melepas/menonaktifkan praktik ditolak bila ada jadwal rutin aktif atau pendaftaran belum selesai | ada (`DoctorBranchManagementTest`, `CheckDoctorHasUnfinishedAppointmentsTest`) |
| Role `doctor` dan `patient` tidak dapat diubah dari halaman pengguna; role `assistant` tidak dapat dicabut bila penugasan masih ada | ada (`UserAccessManagementTest`) |
| Operasi khusus Superadmin mensyaratkan role `superadmin` (bukan izin) | belum ada test (keadaan aplikasi: Policy masih memeriksa izin; [spec.md §4.1](spec.md#41-model-hak-akses)) |
| Tidak ada pemberian izin langsung per akun | belum ada test (aplikasi masih memiliki jalurnya) |
| Admin cabang mengelola WhatsApp cabangnya; nomor utama hanya Superadmin | belum ada test (aplikasi belum memiliki hak ini) |
| Admin cabang mengubah batas kuota cabangnya | belum ada test (aplikasi belum memiliki batas per cabang) |
| Nomor kontak cabang diisi Admin cabang/Superadmin | belum ada test (aplikasi belum memiliki kolomnya) |
| Akun dokter-sekaligus-asisten menyunting rekam medis dokter lain lewat delegasi | belum ada test (aplikasi belum mengikuti aturan ini; milik 06) |

### 2.2 Tampilan

Pemeriksaan tampilan dikerjakan sesuai [ui.md §6](ui.md#6-responsif-3907681440) dan [../../design/06-accessibility.md](../../design/06-accessibility.md).

| Butir | Status |
|---|---|
| Halaman cabang, dokter, pengguna, asisten, onboarding: tabel dan sheet/dialog benar di 390/768/1440px | ada (`Browser/*FlowTest`, `pages/admin/*.test.tsx`) |
| Halaman Asisten: Asisten dan Undangan berdampingan mulai 768px, segmen di ponsel; ambang lebar kolom 560px | ada (`Browser/StaffAssistantsLayoutTest`) |
| Dialog dan menu aksi mengembalikan fokus ke pemicu; galat tampil di dalam dialog | ada (test komponen `components/assistants/`, `components/admin/user-*`) |
| Nomor HP daftar pasien satu baris mulai 768px | milik [../04-booking/tests.md](../04-booking/tests.md) |
| Halaman keterangan akun tanpa cabang/peran/akses | ada (`Browser/FirstPageNoAccessFlowTest`, `pages/dashboard.test.tsx`) |

## 3. Pola khusus domain ini

1. **Katalog IDOR (TC-36):** `Feature/Access/IdorTest` memakai dataset yang memuat semua route berparameter aplikasi, termasuk milik domain lain. Route baru berparameter wajib ditambahkan ke dataset; domain lain menaut ke katalog ini, bukan menyalin.
2. **Uji keyboard menu "Ubah cabang praktik":** tidak boleh bergantung pada dua ketikan dalam satu detik; setiap langkah menunggu keadaan menu, bukan jeda waktu.
3. **Redirect setelah cabut penugasan:** `AssistantRevokeRedirectQueryTest` memastikan redirect mempertahankan kunci query daftar putih (daftar asisten) dan membuang yang lain.
4. **Tata letak 1600px:** `StaffAssistantsLayoutTest` memeriksa dua kolom berdampingan di lebar besar, ambang 560px, dan segmen di 390px.
5. **Test Browser kelola pengguna** mengikuti aplikasi terkini (Data Table); kegagalan timeout lama pada test Browser masih berupa dugaan penyebab dan dicatat di [../../09-open-items.md](../../09-open-items.md#oq), bukan dilonggarkan di test.
6. **Daftar pasien:** aturan "20 per halaman" dan tombol "Cari" tidak berlaku lagi; kini 10 per halaman dengan pencarian otomatis (milik [../04-booking/tests.md](../04-booking/tests.md)).
7. **Data demo:** test yang memakai seeder demo memeriksa nomor fixture `62800000…`, bukan nama.
8. **Ketergantungan lingkungan:** seeder demo hanya jalan di `local`, `testing`, `staging`; test memastikan seeder berhenti diam-diam di lingkungan lain (`DemoDataSeederTest`).
