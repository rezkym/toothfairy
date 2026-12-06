# LANJUT — worker w-booking (domain 04-booking)

Worker: term_c9ab2ae4-1b22-492c-a0f6-b5c79c77332b · Task task_14941bbb3b44 · Dispatch ctx_e43df24fb732 · Pelapor: orchestrator B (term_4369e1a1-0f87-4452-8f20-4e9c4cfb9ab4)
Dihentikan atas permintaan orchestrator B (disk eksternal akan dicabut). Tidak ada berkas yang setengah jadi. `worker_done` BELUM dikirim.

## Berkas

Folder: `project_doc_update/domains/04-booking/`

| Berkas | Status | Ukuran |
|---|---|---|
| `data.md` | selesai | 12.676 B |
| `backend.md` | selesai (sentuhan akhir: frasa berulang soal kunci `pendingApprovalsReminderCount` di tabel §5; jalankan `rg 'D-[0-9]'`) | 33.880 B |
| `spec.md` | BELUM ditulis | - |
| `ui.md` | BELUM ditulis | - |
| `tests.md` | BELUM ditulis (bahan sudah siap, lihat di bawah) | - |
| laporan `/private/tmp/claude-501/s/749564821581/scratchpad/g2/laporan-w-booking.md` | BELUM ditulis | - |

Belum ada yang di-commit, tidak ada `git add`.

## Instruksi tambahan dari B yang berlaku (catat di laporan §6)

Bagian keterlambatan DITAHAN: toleransi terlambat, penandaan Terlambat oleh scheduler (D-452), sesi lewat jam. Tulis KEADAAN SEKARANG sesuai kode saja, tandai dengan kalimat 'Menunggu hasil sesi diskusi keterlambatan; lihat [09-open-items](../../09-open-items.md#oq).' Jangan menulis aturan baru final. Sudah diterapkan di data.md (baris `approved_at`) dan backend.md (§6 polling / `mark-late`). Terapkan juga di spec.md, ui.md, tests.md.

## Langkah berikutnya (urutan)

1. `tests.md` — bagian: 1 TC PRD → berkas test, 2 Test wajib keamanan/tampilan, 3 Pola khusus domain. Bahan:
   - Sumber peta: `/private/tmp/claude-501/s/749564821581/scratchpad/g2/tmp-w-booking/tuj-tests.md` (33 KB), `baris-peta.md`.
   - TC → berkas (sudah dicek ada di disk, direktori `tests/`):
     - TC-01 `Browser/PatientBookingFlowTest.php`
     - TC-02 `Feature/Appointments/CreateOnlineAppointmentTest.php`
     - TC-03 dan TC-19 `Feature/Appointments/CancelAppointmentTest.php` (dataset 'batas waktu pembatalan mandiri', test berlabel "TC-03/19") dan `CreateOnlineAppointmentTest.php`
     - TC-10, TC-45, TC-54 `CreateStaffAppointmentTest.php` (TC-10 dan walk-in juga `WalkInTest.php`, `CreateWalkInAppointmentTest.php`)
     - TC-17/18 `Concurrency/ParallelBookingTest.php`
     - TC-20 `RescheduleAppointmentTest.php`
     - TC-39 `Feature/Patients/FamilyMemberTest.php`, `Feature/Appointments/FamilyBookingTest.php`, `Browser/FamilyMemberFlowTest.php`
     - TC-40 `CreateOnlineAppointmentTest.php`
     - TC-41 `ApproveAppointmentTest.php`, `RejectAppointmentTest.php`
     - TC-42 `ApproveAppointmentTest.php`, `CancelUndecidedAppointmentsTest.php`
     - TC-46 `Feature/Schedules/GenerateSessionsTest.php`, `CreateOnlineAppointmentTest.php`
     - TC-50 `Feature/Access/DoctorWithoutAssistantTest.php`, `Feature/Queue/QueueActionHttpTest.php`
     - TC-36 (IDOR) `Feature/Access/IdorTest.php` (dataset walk-in sekitar baris 340–368) + `AppointmentApprovalIndexTest`, `StaffAppointmentShowTest`, `PatientAppointmentShowTest`, `RescheduleAppointmentTest`, `ApproveAppointmentTest`, `DashboardPendingApprovalsTest`, `SelectedAppointmentsAccessTest`, `Polling/MyAppointmentStatusTest`
   - Berkas lain: `Feature/Numbering/ReserveNextNumberTest.php` (bukan `tests/Numbering`), `GenerateAppointmentReferenceTest`, `Feature/DashboardTest.php`, `Feature/HomeRedirectTest.php` (BUKAN `Feature/Auth/HomeRedirectTest.php`, tidak ada), `Feature/Staff/StaffDashboardTest.php`, `Feature/Polling/MyAppointmentStatusTest.php`, `Feature/Database/{AppointmentsSchemaTest,AppointmentEventsSchemaTest,AppointmentSessionsSchemaTest,NumberSequencesSchemaTest,NearNowScheduleSeederTest,NearNowScheduleSeederAppointmentDataTest}`, `Concurrency/ParallelSelectedAppointmentsTest.php`, Browser: AppointmentApprovalFlowTest, ApprovalOriginEndedFlowTest, PatientAppointmentShowTest, PatientBookingCreateTest, PatientBookingFlowTest, PatientHomeTest, ResponsiveLayoutTest, SelectedAppointmentsActionsTest, StaffAppointmentShowTest, StaffDashboardTest, StaffOperationalListsTest, StaffWalkInCreateTest.
   - Semua `Feature/Appointments/*`: AppointmentApprovalIndexTest, ApprovalOriginEndedTest, ApprovalSearchTest, ApprovalSortTest, ApproveAppointmentTest, ApproveSelectedAppointmentsTest, CancelAppointmentTest, CancelUndecidedAppointmentsTest, CreateOnlineAppointmentTest, CreateStaffAppointmentTest, CreateWalkInAppointmentTest, DashboardEntryTest, DashboardPendingApprovalsTest, FamilyBookingTest, GenerateAppointmentReferenceTest, InactivePracticeBookingTest, OnlineBookingHttpTest, PatientAppointmentShowTest, PendingRescheduleAlertFlagTest, RecordAppointmentEventTest, RejectAppointmentTest, RescheduleAppointmentTest, SelectedAppointmentsAccessTest, StaffAppointmentShowTest, StaffRescheduleReasonTest, StaffShortcutLinksTest, WalkInRoleGateTest, WalkInTest.
   - "belum ada test": staff reschedule tanpa alasan ditolak (D-434; aplikasi masih mengizinkan), pembatalan otomatis saat sesi dibatalkan (D-436), notifikasi WhatsApp perubahan janji.
2. `spec.md` — 8 bagian sesuai kontrak §4. Bahan: `tuj-spec.md` (44 KB), enum (cek `app/Enums/AppointmentStatus.php`, `AppointmentSource.php`, `AppointmentEventType.php`, `SelectedAppointmentOutcome.php`, `lang/id/`), daftar D-xx di §7 (hanya di spec §7), OQ di §8 (tautan `../../09-open-items.md#oq`; "OQ baru: <judul>" untuk yang belum bernomor, jelaskan di laporan §5). Ringkasan fakta enum/transisi/konfigurasi ada di ringkasan sesi sebelumnya (transkrip: `/Users/rezky/.claude/projects/-Volumes-Work-Project-Orca-toothfairy-w-booking/911f7981-1625-4015-8914-0c64bbc613bf.jsonl`).
3. `ui.md` — 6 bagian. Bahan: `tuj-ui.md` (59 KB). Teks UI yang SUDAH diverifikasi: `patient/booking/create.tsx` ("Daftar ke dokter", "Ubah jadwal", "Daftar", panel "Pilih sesi"/"Detail pendaftaran", "Pilih pasien dulu", "Pilih sesi dulu", "Pilih sesi lain atau ganti pasien dulu", "Sesi ini sudah ditutup", "Kuota tinggal 1. Segera kirim pendaftaran.", SUBMIT_FAILED, `data-test="booking-patient-locked"`, `booking-back`, flash `booking` membuka `booking-summary-sheet`). BELUM diverifikasi di komponen (cek dengan `rg`/`sed`): teks dialog, sheet, dashboard staf, walk-in, label tersembunyi date-strip (D-438, `components/booking/date-strip.tsx`), petunjuk Alasan D-436 ("Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.").
4. Ukur `wc -c` semua berkas. Bila ada yang mendekati ~50 KB: kirim `orca orchestration ask` berisi estimasi + usulan pecah, jangan pecah sendiri.
5. Pemeriksaan U6: `rg -n 'sebelumnya|diubah D-|\[diubah|dulu |diganti'`, `rg -n 'D-[0-9]+'` (hanya spec §7), cek tautan relatif, daftar tautan ke berkas yang belum ada.
6. Laporan §0–§8 (isi rinci di ringkasan tugas awal): bukti baca U3 (butir 1–9), §2 cakupan SEMUA baris peta (generate dari `baris-peta.md`; baris P05-110 tujuannya `03-data-model.md`, tangani manual), §3 D-xx → berkas §bagian, §4 tautan ke berkas belum ada, §5 OQ baru + pekerjaan kode terpisah (alasan staf wajib D-434, batal otomatis D-436, WhatsApp + pop-up konfirmasi, D-475 kuota tidak hadir), §6 pertanyaan ask + instruksi jeda keterlambatan, §7 [VERIFIKASI] (batas id aksi massal: dokumen lama "1–20" vs `ListPagination::MAX_PER_PAGE`; klaim seeder/aktor P06-051), §8 hasil U6.
7. Kirim tepat SATU `worker_done` (`--report-path` + `--files-modified` nyata), lalu diam.

## Pertanyaan belum dijawab

Tidak ada `ask` yang sedang menunggu. Belum ada konflik sumber yang perlu ditanyakan.

## Catatan kerja

- Dilarang: ubah kode, jalankan test/build/artisan/docker, commit/branch/push, baca `reference/`, nomor D/OQ baru, subagent; kirim pesan orca dengan `--body-file`, bukan heredoc.
- Berkas scratch: `/private/tmp/claude-501/s/749564821581/scratchpad/g2/tmp-w-booking/` (`baris-peta.md`, `split.py`, `tuj-*.md`). Jika scratchpad hilang, hasilkan ulang dari peta migrasi di `project_doc_update/`.
- Setelah worker_done: lepas terminal (worker-release) sesuai catatan memori.
