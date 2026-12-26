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
| Admin cabang: relasi, lingkup, area kerja | `Feature/Access/AdminBranchRelationTest`, `AdminBranchScopeTest`, `AdminBranchWorkAreasTest`; `Feature/Admin/AdminBranchAssignmentTest`, `AdminBranchOwnManagementTest`, `AdminBranchUserManagementTest`, `AdminDoctorPracticeTest`, `AdminBranchDoctorRightsTest`, `AdminBranchAssistantCreationTest`, `AdminBranchAssistantInviteTest`; `Browser/AdminBranchOwnFlowTest`, `AdminBranchRightsFlowTest`, `AdminBranchUserFlowTest`, `AdminBranchWorkAreasFlowTest`, `AdminDoctorPracticeFlowTest` |
| Superadmin hanya membaca rekam medis | `Feature/Access/SuperadminMedicalAccessTest`, `SuperadminMedicalReadTest`; `Feature/Database/GrantSuperadminMedicalViewTest` (milik 06 untuk sisi klinis) |
| Kelola pengguna | `Feature/Admin/UserActionRulesTest`, `UserPhoneChangeTest`, `UserAccessManagementTest`; `Browser/UserManagementFlowTest`, `UserAccessManagementFlowTest` |
| Kelola dokter dan cabang praktik | `Feature/Admin/DoctorListTest`, `CheckDoctorHasUnfinishedAppointmentsTest`, `DoctorBranchManagementTest`, `DoctorStatusManagementTest` |
| Undangan dan daftar asisten | `Feature/Admin/DoctorAssistantInviteListTest`; `Feature/Assistants/AssistantInviteAcceptThrottleTest`, `AssistantInviteCanRevokeFlagTest`, `AssistantInviteRevokeByAdminTest`, `AssistantInviteRevokeDualAccountTest`, `AssistantListPaginationTest`, `AssistantListSortTest`, `AssistantRevokeRedirectQueryTest`; `Browser/DoctorAssistantInvitesFlowTest`, `StaffAssistantsLayoutTest` |
| Audit perubahan domain ini | `Feature/Admin/ActivityLogBranchesTest`, `ActivityLogPracticesTest`; audit jam buka dan labelnya di `BranchOpeningHoursTest` dan `BranchOpeningExceptionTest` |
| Jam buka cabang | `Feature/Admin/BranchOpeningHoursTest`, `BranchOpeningExceptionTest`; `Feature/Database/BranchOpeningHoursSchemaTest`; `Unit/Support/BranchOpeningHoursTest`; `Browser/BranchOpeningHoursTest`, `Browser/BranchTableActionsLayoutTest` (menu titik tiga per baris tidak memecah nama cabang dan posisinya stabil di 390/768/1440px); Vitest `components/branches/{branch-opening-hours-sheet,opening-exception-dialog,delete-opening-exception-dialog,branch-opening-hours-action}.test.tsx` |
| Seeder, factory, skema | `Feature/Database/AdminBranchesSchemaTest`, `AdminRolePackageSeederTest`, `DatabaseSeederTest`, `DemoAdminSeederTest`, `ReleaseAdminDirectPermissionsTest`, `ReleaseAllDirectPermissionsTest`, `UsersPrimarySuperadminSchemaTest` |
| Halaman pertama akun tanpa akses | `Browser/FirstPageNoAccessFlowTest` |
| Komponen dan halaman (Vitest) | `resources/js/pages/admin/{users,branches,doctors}.test.tsx`, `pages/staff/assistants/index.test.tsx`, `pages/staff/onboarding/show.test.tsx`, `pages/dashboard.test.tsx`; komponen di `components/admin/user-*`, `components/branches/`, `components/doctors/`, `components/assistants/`, `components/onboarding/` |

Catatan: `ReleaseAdminDirectPermissionsTest` menguji migration lama yang melepas izin non-klinis dari akun Admin dan tetap dipertahankan apa adanya; `ReleaseAllDirectPermissionsTest` menguji pelepasan semua izin langsung beserta auditnya, termasuk baris izin yang akunnya sudah tidak ada (dilepas dan dicatat tanpa subjek dan pelaku) (D-579). Gerbang role Superadmin dan penghapusan izin langsung diuji di `Feature/Access/SuperadminRoleGateTest` dan `DirectPermissionRemovalTest`.

## 2. Test wajib

### 2.1 Keamanan

Setiap butir wajib punya test; keterangan "ada" merujuk berkas di §1, "belum ada test" berarti pekerjaan kode terpisah.

| Butir | Status |
|---|---|
| Setiap route berparameter di luar lingkup dokter/cabang ditolak (404/403) tanpa kebocoran data (TC-36) | ada (`IdorTest`) |
| Admin tanpa cabang ditolak untuk semua kemampuan; props izin kosong | ada (`AdminWithoutBranchGateTest`) |
| Admin cabang hanya melihat dan mengubah objek di cabangnya; di luar lingkup 404 | ada (`AdminBranchScopeTest`, `AdminBranchWorkAreasTest`) |
| Admin cabang tidak dapat membuat cabang, mengubah role atau cabang Admin, mengganti nomor HP, atau mengubah status dokter global; Admin cabang dapat mengubah zona waktu (tiga zona, terkunci bila ada sesi mendatang) dan status cabangnya, dan cabang lain 404 | ada (`AdminBranchOwnManagementTest`, `AdminBranchUserManagementTest`) |
| Superadmin utama tidak dapat diubah, dinonaktifkan, di-reset siapa pun; Superadmin aktif terakhir tidak dapat dicabut atau dinonaktifkan | ada (`UserActionRulesTest`, `UserAccountStatusTest`) |
| Ganti nomor HP hanya Superadmin, hanya akun nonaktif, bukan Superadmin utama atau akun sendiri; nomor tidak masuk audit | ada (`UserPhoneChangeTest`) |
| Asisten tanpa penugasan `active` tidak mengakses data dokter itu; asisten yang dicabut kehilangan akses seketika | ada (`PracticeScopeTest`, `RevokeAssignmentTest`) |
| Asisten belum onboarding hanya dapat membuka halaman yang diizinkan gerbang | ada (`AssignmentOnboardingTest`) |
| Pencabutan penugasan mencabut berantai semua delegasi edit medis aktif pasangan yang sama dalam satu transaksi | ada (`RevokeAssignmentTest`); aturan delegasi diuji di [../06-clinical-records/tests.md](../06-clinical-records/tests.md) |
| Kode undangan: hanya hash tersimpan, tampil satu kali, tidak masuk audit; kode salah/kedaluwarsa/dicabut/terpakai memberi pesan seragam | ada (`AssistantInviteTest`) |
| Penerimaan undangan dibatasi 5 percobaan per menit per akun | ada (`AssistantInviteAcceptThrottleTest`) |
| Dua penerimaan paralel untuk pasangan yang sama diserialkan | ada (`Concurrency/ParallelAssistantInviteTest`) |
| Ubah cabang praktik, onboarding, undangan, aktif/nonaktif praktik, dan cabut penugasan yang serentak tidak saling menunggu | ada (`Concurrency/ParallelPracticeLockOrderTest`) |
| Dokter tidak dapat membuat undangan di cabang yang bukan praktiknya; Superadmin tidak membuat undangan | ada (`AssistantInviteTest`) |
| Pembatalan undangan: dokter pemilik, Admin cabang undangan, Superadmin; Admin cabang lain 404, Admin tanpa cabang 403 | ada (`AssistantInviteRevokeByAdminTest`, `AssistantInviteRevokeDualAccountTest`) |
| Pendaftaran baru ke praktik nonaktif ditolak semua pelaku | ada (`Feature/Appointments/InactivePracticeBookingTest`; milik [../04-booking/tests.md](../04-booking/tests.md)); akibat nonaktif pada tampilan dan sesi diuji di `DoctorStatusManagementTest`, `DoctorBranchManagementTest` |
| Melepas/menonaktifkan praktik ditolak bila ada jadwal rutin aktif atau pendaftaran belum selesai | ada (`DoctorBranchManagementTest`, `CheckDoctorHasUnfinishedAppointmentsTest`) |
| Role `doctor` dan `patient` tidak dapat diubah dari halaman pengguna; role `assistant` tidak dapat dicabut bila penugasan masih ada | ada (`UserAccessManagementTest`) |
| Operasi khusus Superadmin mensyaratkan role `superadmin` dan izinnya; pemegang izin langsung tanpa role, role lain, dan Superadmin yang izinnya dicabut ditolak 403; Admin cabang tidak membuat cabang, tidak mengubah status dokter global, dan tidak menyimpan masa simpan audit, kontak bantuan, atau kuota semua cabang | ada (`Feature/Access/SuperadminRoleGateTest`; matriks Policy di `UserActionRulesTest`) |
| Tidak ada pemberian izin langsung per akun: isian `permissions` diabaikan, audit hanya role dan cabang, props tanpa `permission_options` dan `permissions` per baris, `auth.user.permissions` hanya dari role | ada (`Feature/Access/DirectPermissionRemovalTest`, `UserAccessManagementTest`, `UserListFilterTest`, `Ui/SharedPropsTest`) |
| Izin langsung yang ada dilepas sekali: semua izin semua akun, satu audit per akun tanpa pelaku, idempoten, cache izin dibersihkan, `down()` tidak mengembalikan | ada (`Feature/Database/ReleaseAllDirectPermissionsTest`) |
| Admin cabang mengelola WhatsApp cabangnya; nomor utama hanya Superadmin (403); cabang lain atau tidak ada 404; Admin tanpa cabang dan peran lain 403; tanpa panggilan service dan tanpa audit saat ditolak | ada (`Feature/Admin/WhatsappSessionAccessTest`, `WhatsappNumberTableTest`; `Feature/Access/SuperadminRoleGateTest` untuk Admin cabang di nomor utama) |
| Admin cabang membuat akun dokter dan asisten, menambah dokter dengan cabang praktik di cabangnya, mengubah zona waktu dan status cabangnya, dan membuat undangan asisten untuk cabangnya (jam buka cabangnya diatur sekarang, lihat baris jam buka di bawah); tidak membuat cabang, tidak mengatur akun Admin lain, tidak membaca atau mengubah rekam medis; untuk dokter yang juga praktik di cabang lain hanya hubungan dengan cabangnya yang berubah ([spec.md §4.3](spec.md#43-admin-cabang), D-627, D-628) | ada: `Feature/Admin/AdminBranchDoctorRightsTest` (tambah dokter dan hubungan cabang praktik, hubungan cabang lain dipertahankan, id di luar lingkup 422), `AdminBranchAssistantCreationTest` (akun asisten dengan cabang pembuat, tampil di daftar Pengguna cabangnya, penanda berhenti dipakai setelah ada penugasan, audit `branch_id`), `AdminBranchAssistantInviteTest` (undangan untuk dokter berpraktik di cabangnya, 404 dan 403, audit tanpa kode), `AdminBranchOwnManagementTest` (zona waktu dan status); `IdorTest` (dataset buat undangan asisten oleh Admin); layar: Vitest `branch-sheet`, `doctor-invites-sheet`, `invite-dialog`, `user-sheet`, `pages/admin/{branches,doctors,users}`, `Browser/AdminBranchRightsFlowTest`. |
| Admin cabang mengubah kuota awal dan batas maksimal cabangnya; cabang lain 404, terapkan ke semua cabang 403 (D-623, D-625) | ada (`tests/Feature/Admin/SystemSettingManagementTest.php`; `tests/Feature/Access/IdorTest.php`, dataset `route cabang admin berparameter` dan "Admin cabang lain mendapat 404 pada kuota cabang"; `tests/Browser/SystemSettingFlowTest.php`, Admin cabang dengan keyboard saja) |
| Memasang, mengubah, dan menghapus jadwal mundur hanya oleh pemegang hak menjalankan antrean praktik itu; Admin cabang hanya di cabangnya, cabang lain 404 ([../03-schedule-sessions/spec.md §4](../03-schedule-sessions/spec.md#jadwal-mundur)) | `tests/Feature/Queue/SessionDelayAccessTest.php`, `tests/Feature/Access/IdorTest.php` |
| Nomor kontak cabang diisi Admin cabang/Superadmin; opsional dan dapat dikosongkan; format dan panjang ditolak tanpa mengulang nilai; audit hanya `contact_phone_changed` tanpa nomor | ada (`Feature/Admin/BranchContactPhoneTest`, `Feature/Database/BranchContactPhoneSchemaTest`, `BranchesSchemaTest`; layar: `Browser/BranchManagementFlowTest`, `Browser/AdminBranchOwnFlowTest`, `resources/js/components/branches/branch-sheet.test.tsx`) |
| Akun dokter-sekaligus-asisten menyunting rekam medis dokter lain lewat delegasi | ada (`Feature/MedicalRecords/DualRoleDelegationTest`, `Feature/Odontogram/DualRoleOdontogramTest`, `Feature/MedicalFiles/DualRoleMedicalFileTest`; milik 06) |
| Zona waktu cabang hanya `Asia/Jakarta`, `Asia/Makassar`, `Asia/Jayapura`; penggantian zona ditolak dengan penjelasan bila cabang punya sesi mendatang, termasuk yang Dibatalkan ([spec-aturan-operasional.md §4.6](spec-aturan-operasional.md#46-kelola-cabang-dokter-dan-cabang-praktik)) | ada (`BranchManagementTest`: tiga zona diterima, `Europe/London` dan `UTC` ditolak, nilai lama di luar tiga ditolak, kunci sesi untuk sesi terbuka, ditutup, Dibatalkan, dan sedang berlangsung, sesi berakhir atau milik cabang lain tidak mengunci, zona sama tidak ditolak; `AdminBranchOwnManagementTest`: Admin cabang mengubah zona cabangnya ke tiga zona itu, zona lain ditolak, dan penggantian zona ditolak selama masih ada sesi yang belum berakhir; Vitest `branch-sheet.test.tsx`: pemilih hanya tiga zona). |
| Menerima undangan tetap berhasil dan menampilkan peringatan bila penugasan baru membuat asisten bertugas pada sesi beririsan di cabang lain; di cabang yang sama tanpa peringatan ([spec-aturan-operasional.md §4.10](spec-aturan-operasional.md#410-penugasan-asisten-dan-onboarding)) | ada (`Feature/Assistants/AssistantClashPracticeTest` untuk terima undangan dan onboarding, `Feature/Schedules/AssistantClashWarningTest` untuk jadwal dan sesi; penerimaan tetap berhasil, cabang yang sama dan jam bersambung tanpa peringatan, undangan yang ditolak tanpa toast; aturan milik [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md)) |
| Dokter nonaktif menutup praktik di semua jalur: `canOperatePractice` sama dengan `scopeOperableBy` | ada: `Feature/Access/PracticeScopeTest` ("dokter nonaktif menutup praktik bagi dokter pemilik, asisten, dan Admin pemegang cabang" dengan perbandingan ke `scopeOperableBy`; "Superadmin tetap mengoperasikan praktik dokter nonaktif"; "dokter nonaktif menutup kunjungan dan lampiran dalam scope klinis asisten"), `Feature/MedicalRecords/RequestMedicalRecordChangeTest` (pengajuan asisten 404 tanpa permintaan, notifikasi, dan perubahan catatan), `StaffVisitShowTest`, `ChangeRequestIndexTest`, dan `Feature/Assistants/DelegationIndexTest` (detail, daftar permintaan, dan opsi dokter tertutup bagi asisten, histori dokter pemilik tetap terbaca, aktif lagi membuka kembali) |
| Jam buka cabang: tabel, hak, endpoint, validasi, audit, dan pembaca ([spec-aturan-operasional.md §4.14](spec-aturan-operasional.md#414-jam-buka-cabang), D-618 sampai D-622) | ada: skema dan relasi (`Feature/Database/BranchOpeningHoursSchemaTest`), pembaca tiga keadaan (`Unit/Support/BranchOpeningHoursTest`), JSON baca, simpan tujuh hari, hak per peran, validasi, audit, dan rollback audit (`Feature/Admin/BranchOpeningHoursTest`), pengecualian tambah/ubah/hapus, aturan tanggal lokal, tanggal lewat, "mencakup jam mingguan dan lebih panjang", dan audit (`Feature/Admin/BranchOpeningExceptionTest`), IDOR lima route (`Feature/Access/IdorTest`, kumpulan data "route jam buka cabang berparameter"). Test di baris ini memastikan penyimpanan jam buka, bukan akibatnya ke sesi. Aturan semua sesi di dalam jam buka dan akibat perubahan jam buka ke sesi diuji di domain jadwal: [../03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md) (baris Jam buka cabang dan horizon sesi). |

### 2.2 Tampilan

Pemeriksaan tampilan dikerjakan sesuai [ui.md §6](ui.md#6-responsif-3907681440) dan [../../design/06-accessibility.md](../../design/06-accessibility.md).

| Butir | Status |
|---|---|
| Halaman cabang, dokter, pengguna, asisten, onboarding: tabel dan sheet/dialog benar di 390/768/1440px | ada (`Browser/*FlowTest`, `pages/admin/*.test.tsx`) |
| Halaman Asisten: Asisten dan Undangan berdampingan mulai 768px, segmen di ponsel; ambang lebar kolom 560px | ada (`Browser/StaffAssistantsLayoutTest`) |
| Dialog dan menu aksi mengembalikan fokus ke pemicu; galat tampil di dalam dialog | ada (test komponen `components/assistants/`, `components/admin/user-*`) |
| Nomor HP daftar pasien satu baris mulai 768px | milik [../01-auth-account/tests.md](../01-auth-account/tests.md) |
| Halaman keterangan akun tanpa cabang/peran/akses | ada (`Browser/FirstPageNoAccessFlowTest`, `pages/dashboard.test.tsx`) |
| Sheet jam buka cabang di 390/768/1440px (tanpa gulir samping di halaman, sheet, dan dialog; kontrol 44/40px), simpan dengan keyboard dan cincin fokus, footer "Simpan jam buka" dan "Kembali" bertumpuk di ponsel dan sebaris rata kanan mulai 768 px, tambah dan hapus pengecualian lewat menu baris, fokus kembali ke pemicu menu baris | ada (`Browser/BranchOpeningHoursTest`; tabel cabang dengan menu titik tiga per baris: `Browser/BranchTableActionsLayoutTest`; komponen: Vitest `branch-opening-hours-sheet`, `opening-exception-dialog`, `delete-opening-exception-dialog`, `branch-opening-hours-action` di `components/branches/`). Kontras mengikuti token ([../../design/06-accessibility.md](../../design/06-accessibility.md)); tidak ada pemeriksaan kontras terpisah. |

## 3. Pola khusus domain ini

1. **Katalog IDOR (TC-36):** `Feature/Access/IdorTest` memakai dataset yang memuat semua route berparameter aplikasi, termasuk milik domain lain. Route baru berparameter wajib ditambahkan ke dataset (termasuk `staff.sessions.whatsapp-recipients` untuk `change=time` dan `change=cancel`, dan pratinjau `staff.appointments.whatsapp-recipients` yang membuang id cabang lain); domain lain menaut ke katalog ini, bukan menyalin. Termasuk empat rute WhatsApp cabang (`admin.whatsapp.branches.qr`, `.connect`, `.reset`, `.destroy`): dataset `route WhatsApp cabang berparameter`, Admin cabang lain dan ID hilang 404 tanpa nama cabang, panggilan layanan, atau audit.
2. **Uji keyboard menu "Ubah cabang praktik":** tidak boleh bergantung pada dua ketikan dalam satu detik; setiap langkah menunggu keadaan menu, bukan jeda waktu.
3. **Redirect setelah cabut penugasan:** `AssistantRevokeRedirectQueryTest` memastikan redirect mempertahankan kunci query daftar putih (daftar asisten) dan membuang yang lain.
4. **Tata letak 1600px:** `StaffAssistantsLayoutTest` memeriksa dua kolom berdampingan di lebar besar, ambang 560px, dan segmen di 390px.
5. **Test Browser kelola pengguna** mengikuti aplikasi terkini (Data Table); kegagalan timeout lama pada test Browser masih berupa dugaan penyebab dan dicatat di [../../09-open-items.md](../../09-open-items.md#oq), bukan dilonggarkan di test.
6. **Data demo:** test yang memakai seeder demo memeriksa nomor fixture `62800000…`, bukan nama.
7. **Ketergantungan lingkungan:** seeder demo hanya jalan di `local`, `testing`, `staging`; test memastikan seeder berhenti diam-diam di lingkungan lain (`DemoDataSeederTest`).
