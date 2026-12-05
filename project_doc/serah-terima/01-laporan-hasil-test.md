# 01 — Laporan Hasil Test TC-01..TC-54 (T9.1)

| Metadata | Nilai |
|---|---|
| Microtask | MT-T9.1-01 (M9, T9.1) |
| Build yang diuji | branch `staging`, commit `d3be75a506b818494dbbd691575b0de1bfec0a16` (dijalankan dari branch `docs/t9.1-laporan-hasil-test` yang dibuat dari commit yang sama; tidak ada file kode/test diubah) |
| Tanggal | 15 November 2026 (run mulai 21:16 WIB) |
| Sumber | PRD §14, §19.2; `08-testing.md` §4, §5, §5A, §6; `06-code-style.md` §F2 |
| Aturan | Kata "lulus" hanya dipakai bila ada keluaran perintah di bagian 3 [PRD §14.1] |

## 1. Ringkasan

Build `staging` commit `d3be75a` dijalankan penuh pada 15 November 2026. Suite Unit + Feature + Browser: 5.038 test, 5.038 lulus, 0 gagal, 0 dilewati (42.224 assertion). Suite Concurrency: 6/6 lulus. Vitest: 997/997 lulus di 136 file. Test service WhatsApp: 73/73 lulus. Pemeriksaan kode (Pint, PHPStan, `npm run check`, `npm run types:check`, typecheck service WhatsApp) semuanya bersih.

Dari 54 nomor TC: 48 lulus penuh, 4 lulus pada bagian otomatisnya dan sisanya menunggu pekerjaan lain (TC-01 durasi menunggu T9.4; TC-04 ≤ 5 dtk menunggu T9.2; TC-05 TLS menunggu T9.3/deployment; TC-31 performa menunggu T9.2), 1 menunggu T9.2 sepenuhnya (TC-38, skrip k6 belum ada), dan 1 dihapus (TC-37, D-26). Tidak ada TC gagal dan tidak ada TC yang file test-nya hilang.

Ada 10 temuan (T91-01..T91-10), semuanya soal dokumen atau bukti proses, bukan test yang gagal: 2 file k6 belum ada (wajar, dibuat di T9.2), 3 catatan dokumen yang tidak cocok dengan keadaan sebenarnya, dan 5 file test (satu lagi sebagian) tanpa bukti "pernah merah" tertulis di `08-testing.md` §4. Tidak ada test yang gagal atau tidak stabil pada run ini (hanya satu kali jalan; tidak ada yang perlu diulang). Hasil ini berlaku untuk commit `d3be75a` saja.

## 2. Kondisi uji

| Hal | Nilai | Sumber |
|---|---|---|
| Commit | `d3be75a506b818494dbbd691575b0de1bfec0a16` (`chore(git): gabungkan minggu penuh seeder uji ke staging`) | `t91-env.log` |
| `git status --short` sebelum dan sesudah semua run | kosong (bersih) di keduanya | `t91-env.log` |
| Mesin | macOS 15.3.2 (build 24D81), arsitektur arm64 | `t91-env.log` |
| PHP | 8.5.2 (cli, NTS) | `t91-env.log` |
| Node / npm | v24.19.0 / 11.17.0 | `t91-env.log` |
| Pest / plugin browser | v5.3.5 / pest-plugin-browser 5.2.0 | `composer show` dan `08-testing.md` §2.1 |
| Database | image `mysql:8.4` (dari `docker-compose.yml`), container `toothfairy-mysql`, status "Up 9 days (healthy)" | `t91-docker.log` |
| Database test | `toothfairy_poli_gigi_testing` dan `..._testing_test_{1..N}` (mode paralel) | `08-testing.md` §6 |

Waktu jalan (jam dinding, detik; dari baris `durasi_dtk` di tiap log):

| Perintah | Detik |
|---|---|
| `npm run build` | 8 |
| `php artisan test --parallel --testsuite=Unit,Feature,Browser` | 513 |
| `php artisan test --testsuite=Concurrency` | 17 |
| `npm run test` (Vitest) | 25 |
| `npm --prefix whatsapp-service test` | < 1 |
| `npm --prefix whatsapp-service run typecheck` | 1 |
| `vendor/bin/pint --test` | < 1 |
| `vendor/bin/phpstan analyse --memory-limit=1G` | 2 |
| `npm run check` | 1 |
| `npm run types:check` | 4 |

Catatan waktu: `08-testing.md` §6 menulis suite paralel "±1 menit", sedangkan run ini 513 dtk (8,5 menit). Pada saat itu mesin sedang dipakai worker penelusur lain (rata-rata beban CPU terbaca 16–17 pada akhir run), jadi angka ini bukan ukuran kecepatan suite. Satu run saja; tidak dibuktikan sebab pasti.

## 3. Hasil per suite

Semua keluaran mentah ada di bagian 7. Kutipan baris ringkasan:

| Suite | Perintah | Kutipan baris ringkasan | Exit |
|---|---|---|---|
| Unit + Feature + Browser (paralel) | `php artisan test --parallel --testsuite=Unit,Feature,Browser --log-junit storage/logs/orca/m9/t91-junit.xml` | `{"tool":"pest","result":"passed","tests":5038,"passed":5038,"assertions":42224,"duration_ms":512257}` | 0 |
| Concurrency (serial) | `php artisan test --testsuite=Concurrency --log-junit storage/logs/orca/m9/t91-junit-concurrency.xml` | `{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":426,"duration_ms":16103}` | 0 |
| Vitest | `npm run test` | `Test Files  136 passed (136)` / `Tests  997 passed (997)` / `Duration  23.22s` | 0 |
| WhatsApp service | `npm --prefix whatsapp-service test` | `ℹ tests 73` `ℹ suites 20` `ℹ pass 73` `ℹ fail 0` `ℹ skipped 0` | 0 |
| WhatsApp typecheck | `npm --prefix whatsapp-service run typecheck` | `> tsc --noEmit` (tanpa galat) | 0 |
| Pint | `vendor/bin/pint --test` | `{"tool":"pint","result":"passed"}` | 0 |
| PHPStan | `vendor/bin/phpstan analyse --memory-limit=1G` | `{"tool":"phpstan","result":"passed","errors":0}` | 0 |
| `npm run check` | — | `pass: All 417 files are correctly formatted` / `pass: Found no warnings or lint errors in 408 files` | 0 |
| `npm run types:check` | — | `> tsc --noEmit` (tanpa galat) | 0 |
| Build | `npm run build` | build selesai tanpa galat (8 dtk) | 0 |

Rincian Unit + Feature + Browser dari JUnit (`t91-junit.xml`, 5.038 test, 0 gagal/error, 0 dilewati): Browser 668 test (58 file), Feature 4.064 test (170 file), Unit 306 test (25 file); Concurrency 6 test (3 file). Pembagian paralel/serial:

- **Perintah paralel dengan `--log-junit` berhasil**: file JUnit lengkap (5.038 `testcase`, sama dengan angka ringkasan Pest). Fallback serial yang disiapkan orchestrator **tidak dipakai**. Semua angka suite dan jumlah test per file di laporan ini berasal dari run paralel dan JUnit-nya.
- Jumlah test per file service WhatsApp tidak ada di keluaran total, jadi tiap file dijalankan sendiri (`node --test test/<file>.test.ts`, log `t91-whatsapp-perfile.log`): signature 12, mask-phone 5, server 28, whatsapp-connection 28 (total 73, cocok dengan run penuh).
- Bagian "Tes M/P" (manual/performa) **tidak dijalankan** pada microtask ini: k6 belum dipasang dan `tests/Load/` belum ada (T9.2); UAT = T9.4; TLS = T9.3/deployment.

## 4. Tabel TC-01..TC-54

Keterangan kolom: **Level** dan **File test** dari `08-testing.md` §4 (kolom "File test"); angka dalam kurung = jumlah test di file itu pada run ini (JUnit). **File ada?** = hasil `ls` per file (`t91-ls.log`). **Hasil** = "lulus" bila semua test di file itu lulus pada run ini (0 gagal, 0 dilewati). Satu file yang dipakai beberapa TC dihitung penuh di tiap barisnya. Kolom Catatan merujuk ke temuan di bagian 6.

| TC | Judul (PRD §14) | Level | File test di 08 §4 | File ada? | Hasil | Catatan |
|---|---|---|---|---|---|---|
| TC-01 | Pendaftaran dari pilih dokter, pilih sesi, hingga konfirmasi | B + M | `Browser/PatientBookingFlowTest.php` (2) | ya | lulus (bagian Browser). Durasi ≤ 4 menit: menunggu T9.4 (UAT). | Browser/PatientBookingFlowTest hanya 2 test. |
| TC-02 | Menolak pasien ke-6 ketika kuota 5 | F | `Feature/Appointments/CreateOnlineAppointmentTest.php` (28) | ya | lulus |  |
| TC-03 | Menolak pendaftaran ganda; batal >1 jam boleh, <1 jam ditolak | F | `Feature/Appointments/CreateOnlineAppointmentTest.php` (28)<br>`Feature/Appointments/CancelAppointmentTest.php` (72) | ya<br>ya | lulus |  |
| TC-04 | Rekap pendaftaran harian otomatis | F + P | `Feature/Reports/OperationalReportTest.php` (12) | ya | lulus (ketepatan angka). Tampil ≤ 5 dtk: menunggu T9.2 (k6). |  |
| TC-05 | HTTPS/TLS, hash password, akses role | F + M | `Feature/Security/PasswordHashingTest.php` (3)<br>`Feature/Access/*` (4 file, 146 test) | ya<br>ya (folder) | lulus (bagian otomatis). TLS: menunggu T9.3/deployment. | `Feature/Access/*` = 4 file (146 test). `PasswordHashingTest`: T91-07. |
| TC-06 | Registrasi mandiri 3 field dan login nomor HP | F + B | `Feature/Auth/RegistrationTest.php` (23)<br>`Feature/Auth/LoginTest.php` (20)<br>`Browser/RegistrationFlowTest.php` (6) | ya<br>ya<br>ya | lulus | T91-05, T91-08: tanpa bukti merah tertulis. |
| TC-07 | Dua nomor HP variasi format yang sama | U + F | `Unit/Support/PhoneNumberTest.php` (34)<br>`Feature/Auth/RegistrationTest.php` (23) | ya<br>ya | lulus | T91-05, T91-10. |
| TC-08 | Petugas membuat akun dengan password 12345678 | F | `Feature/Auth/TemporaryPasswordGateTest.php` (43)<br>`Feature/Admin/*` (15 file, 638 test)<br>`Feature/Patients/CreateTemporaryAccountTest.php` (18) | ya<br>ya (folder)<br>ya | lulus | Feature/Admin/* = 15 file (638 test). |
| TC-09 | Simulasi penyerang tahu HP + password sementara | F | `Feature/Auth/TemporaryPasswordGateTest.php` (43) | ya | lulus |  |
| TC-10 | Petugas booking pasien tanpa akun | F | `Feature/Appointments/CreateStaffAppointmentTest.php` (41) | ya | lulus | Dicek terhadap D-232: tidak ada ketidakcocokan (bagian 6c). |
| TC-11 | Banyak dokter dan cabang | F | `Feature/Access/PracticeScopeTest.php` (19) | ya | lulus |  |
| TC-12 | Dokter membuat invite, asisten menerima | F + C | `Feature/Assistants/AssistantInviteTest.php` (67)<br>`Concurrency/ParallelAssistantInviteTest.php` (2) | ya<br>ya | lulus |  |
| TC-13 | Onboarding assignment tanpa toleransi/jadwal | F | `Feature/Assistants/AssignmentOnboardingTest.php` (55) | ya | lulus |  |
| TC-14 | Asisten A set toleransi 15 menit, asisten B ubah jadi 30 | F | `Feature/Schedules/DoctorLateToleranceTest.php` (36)<br>`Feature/Schedules/ScheduleLateTolerancePropsTest.php` (13) | ya<br>ya | lulus |  |
| TC-15 | Jadwal rutin + pengecualian + sesi otomatis + edit manual | U + F | `Feature/Schedules/PracticeScheduleManagementTest.php` (55)<br>`Feature/Schedules/GenerateSessionsTest.php` (42)<br>`Feature/Schedules/UpdateSessionTest.php` (117) | ya<br>ya<br>ya | lulus |  |
| TC-16 | Ubah kapasitas 5 menjadi angka lain | F | `Feature/Schedules/UpdateSessionTest.php` (117)<br>`Feature/Schedules/SessionChangedTest.php` (31) | ya<br>ya | lulus |  |
| TC-17 | Puluhan request paralel ke satu slot tersisa | C | `Concurrency/ParallelBookingTest.php` (2) | ya | lulus |  |
| TC-18 | Dua request booking oleh pasien yang sama | C + F | `Concurrency/ParallelBookingTest.php` (2) | ya | lulus |  |
| TC-19 | Cancel tepat 60 menit sebelum sesi dan sesudah cutoff | F | `Feature/Appointments/CancelAppointmentTest.php` (72) | ya | lulus | Dicek: tepat cutoff boleh, sesudahnya ditolak (bagian 6c). |
| TC-20 | Reschedule saat sesi target hampir penuh | F | `Feature/Appointments/RescheduleAppointmentTest.php` (58) | ya | lulus |  |
| TC-21 | Reorder antrean dan ubah nomor sedang dilayani | F + B | `Feature/Queue/ReorderQueueTest.php` (37)<br>`Feature/Polling/MyAppointmentStatusTest.php` (9)<br>`Browser/QueuePollingTest.php` (7) | ya<br>ya<br>ya | lulus |  |
| TC-22 | Pasien tidak hadir saat dipanggil | F | `Feature/Queue/MarkNoShowTest.php` (22) | ya | lulus |  |
| TC-23 | Pasien terlambat dipulihkan | F | `Feature/Queue/RestoreAppointmentToQueueTest.php` (36) | ya | lulus |  |
| TC-24 | Lewat toleransi → Terlambat + rekomendasi Tidak Hadir | U + F | `Unit/Support/LateDeadlineTest.php` (5)<br>`Feature/Queue/MarkLateAppointmentsTest.php` (21) | ya<br>ya | lulus |  |
| TC-25 | Asisten edit diagnosis tanpa delegasi | F | `Feature/MedicalRecords/RequestMedicalRecordChangeTest.php` (16) | ya | lulus |  |
| TC-26 | Dokter approve/reject usulan perubahan | F | `Feature/MedicalRecords/ReviewMedicalChangeRequestTest.php` (22) | ya | lulus |  |
| TC-27 | Dokter mengubah data langsung | F | `Feature/MedicalRecords/SaveMedicalRecordTest.php` (21) | ya | lulus |  |
| TC-28 | Dokter memberi dan mencabut delegasi medis | F | `Feature/Assistants/MedicalEditDelegationTest.php` (58) | ya | lulus |  |
| TC-29 | Upload JPG/PNG/PDF sampai 10 MB dan file tidak valid | F | `Feature/MedicalFiles/UploadMedicalFileTest.php` (38) | ya | lulus |  |
| TC-30 | Pasien minta berkas/catatan tersembunyi atau milik orang lain | F | `Feature/MedicalFiles/DownloadMedicalFileTest.php` (27)<br>`Feature/Patient/VisitHistoryPrivacyTest.php` (21)<br>`Feature/MedicalRecords/UpdateMedicalRecordVisibilityTest.php` (33)<br>`Feature/Access/SuperadminMedicalAccessTest.php` (44)<br>`Feature/MedicalFiles/UpdateMedicalFileVisibilityTest.php` (23) | ya<br>ya<br>ya<br>ya<br>ya | lulus | 5 file; sebagian bagian = T6.9. |
| TC-31 | Realtime via polling 2 detik, ≤3 detik | F + B + P | `Feature/Polling/SessionSummaryTest.php` (8)<br>`Feature/Polling/MyAppointmentStatusTest.php` (9)<br>`Feature/Polling/StaffQueuePollingTest.php` (11)<br>`Browser/QueuePollingTest.php` (7)<br>`tests/Load/queue-polling.js` (k6) | ya<br>ya<br>ya<br>ya<br>**tidak** | lulus (bagian Feature + Browser). Performa (k6): menunggu T9.2. | `tests/Load/queue-polling.js` belum ada (T91-01). |
| TC-32 | Baileys disconnected / WhatsApp logout | F | `Feature/Otp/SendPasswordResetOtpJobTest.php` (24)<br>`Feature/Admin/WhatsappConnectionTest.php` (43)<br>`whatsapp-service/test/server.test.ts` (28)<br>`whatsapp-service/test/whatsapp-connection.test.ts` (28) | ya<br>ya<br>ya<br>ya | lulus | Termasuk 2 file whatsapp-service (28 + 28). |
| TC-33 | OTP expired, percobaan ke-6, resend terlalu cepat | F | `Feature/Otp/PasswordResetOtpTest.php` (75) | ya | lulus |  |
| TC-34 | Reset manual oleh asisten | F | `Feature/Auth/ManualPasswordResetTest.php` (59) | ya | lulus |  |
| TC-35 | Laporan filter dan ekspor PDF/CSV/XLSX | F | `Feature/Reports/OperationalReportTest.php` (12)<br>`Feature/Reports/ReportExportTest.php` (38) | ya<br>ya | lulus |  |
| TC-36 | Akses lewat ID URL di luar scope | F | `Feature/Access/IdorTest.php` (80) | ya | lulus | Dataset route berparameter; 80 test. Kelengkapan dibanding `route:list` = T9.3. |
| TC-37 | (dihapus v1.3) | — | — | — | **dihapus (D-26)** | Nomor tidak dipakai ulang. |
| TC-38 | Load test 50 pengguna bersamaan | P | `tests/Load/schedule-page.js` | **tidak** | **menunggu T9.2** | `tests/Load/schedule-page.js` belum ada (T91-01). |
| TC-39 | 2 anggota keluarga + pemilik ke sesi yang sama | F | `Feature/Patients/FamilyMemberTest.php` (43)<br>`Feature/Appointments/FamilyBookingTest.php` (1) | ya<br>ya | lulus |  |
| TC-40 | Daftar beberapa sesi berbeda | F | `Feature/Appointments/CreateOnlineAppointmentTest.php` (28) | ya | lulus |  |
| TC-41 | Petugas menyetujui dan menolak pendaftaran | F | `Feature/Appointments/ApproveAppointmentTest.php` (45)<br>`Feature/Appointments/RejectAppointmentTest.php` (13) | ya<br>ya | lulus |  |
| TC-42 | Pending saat sesi mulai, lalu sampai sesi selesai | F | `Feature/Appointments/CancelUndecidedAppointmentsTest.php` (32)<br>`Feature/Appointments/ApproveAppointmentTest.php` (45) | ya<br>ya | lulus |  |
| TC-43 | Disetujui saat sesi berjalan | U + F | `Unit/Support/LateDeadlineTest.php` (5)<br>`Feature/Queue/MarkLateAppointmentsTest.php` (21) | ya<br>ya | lulus |  |
| TC-44 | Tandai Tidak Hadir sebelum batas toleransi | F | `Feature/Queue/MarkNoShowTest.php` (22) | ya | lulus |  |
| TC-45 | Walk-in saat kuota penuh | F | `Feature/Appointments/CreateStaffAppointmentTest.php` (41) | ya | lulus | Dicek terhadap D-232: tidak ada ketidakcocokan (bagian 6c). |
| TC-46 | Booking 12 bulan ke depan dan lebih | F | `Feature/Schedules/GenerateSessionsTest.php` (42)<br>`Feature/Appointments/CreateOnlineAppointmentTest.php` (28) | ya<br>ya | lulus |  |
| TC-47 | Registrasi tanpa centang persetujuan data | F | `Feature/Auth/RegistrationTest.php` (23) | ya | lulus | T91-05. |
| TC-48 | Odontogram per gigi/permukaan, kondisi terakhir, tersembunyi default | U + F | `Unit/Support/FdiToothTest.php` (92)<br>`Feature/Odontogram/SaveOdontogramTest.php` (49)<br>`Feature/Odontogram/LatestOdontogramTest.php` (15) | ya<br>ya<br>ya | lulus | T91-02 (format tabel 08 §4), T91-06. |
| TC-49 | No. RM paralel tanpa ganda | C + U | `Concurrency/ParallelMedicalRecordNumberTest.php` (2) | ya | lulus | T91-09. |
| TC-50 | Dokter tanpa asisten menjalankan semua alur | F | `Feature/Access/DoctorWithoutAssistantTest.php` (3) | ya | lulus |  |
| TC-51 | Dokter membaca riwayat dokter lain | F | `Feature/MedicalRecords/CrossDoctorHistoryTest.php` (24)<br>`Feature/Patient/VisitHistoryPrivacyTest.php` (21)<br>`Feature/Odontogram/LatestOdontogramTest.php` (15) | ya<br>ya<br>ya | lulus |  |
| TC-52 | Pindah anak dari akun ibu | F | `Feature/Patients/MovePatientToAccountTest.php` (36) | ya | lulus |  |
| TC-53 | Superadmin ubah teks persetujuan | F | `Feature/Consents/ConsentTextVersionTest.php` (42)<br>`Feature/Admin/ConsentTextManagementTest.php` (38) | ya<br>ya | lulus |  |
| TC-54 | Petugas membuat pendaftaran untuk pasien | F | `Feature/Appointments/CreateStaffAppointmentTest.php` (41) | ya | lulus | Dicek: status Registered + nomor antrean sesuai PRD (bagian 6c). |

Hitungan status (54 nomor TC): lulus **48**; lulus bagian otomatis + sisa menunggu T9.2/T9.3/T9.4 **4** (TC-01, TC-04, TC-05, TC-31); menunggu T9.2 **1** (TC-38); dihapus (D-26) **1** (TC-37); gagal **0**; belum ada file **0** (kecuali dua skrip k6, lihat T91-01).

## 5. Test keamanan wajib (08 §5) dan test tampilan wajib (08 §5A)

### 5.1 `08-testing.md` §5

| Kontrol | File test (jumlah test) | File ada? | Hasil |
|---|---|---|---|
| `internal_note` tidak pernah di respons pasien | `Feature/Patient/VisitHistoryPrivacyTest.php` (21) | ya | lulus |
| Pasien tidak melihat identitas pasien lain di antrean | `Feature/Polling/MyAppointmentStatusTest.php` (9) | ya | lulus |
| Kode reset manual tidak ada di log/activitylog/DB plaintext | `Feature/Auth/ManualPasswordResetTest.php` (59) | ya | lulus |
| OTP tidak ada di log/DB plaintext | `Feature/Otp/PasswordResetOtpTest.php` (75)<br>`Feature/Otp/SendPasswordResetOtpJobTest.php` (24) | ya | lulus |
| Respons netral nomor tidak terdaftar | `Feature/Otp/PasswordResetOtpTest.php` (75) | ya | lulus |
| Status/QR WhatsApp hanya untuk `whatsapp.manage` | `Feature/Admin/WhatsappConnectionTest.php` (43) | ya | lulus |
| Signature HMAC & timestamp di klien Laravel | `Feature/Integrations/WhatsappServiceClientTest.php` (70) | ya | lulus |
| Signature HMAC & timestamp di service | `whatsapp-service/test/signature.test.ts` (12)<br>`whatsapp-service/test/mask-phone.test.ts` (5)<br>`whatsapp-service/test/server.test.ts` (28)<br>`whatsapp-service/test/whatsapp-connection.test.ts` (28) | ya | lulus (73/73; 08 §5 menulis 58, lihat T91-03) |
| File tidak dapat diakses dari URL publik | `Feature/MedicalFiles/DownloadMedicalFileTest.php` (27) | ya | lulus |
| Superadmin tidak membaca catatan medis tanpa izin klinis | `Feature/Access/SuperadminMedicalAccessTest.php` (44) | ya | lulus |
| Assignment dicabut langsung kehilangan akses | `Feature/Assistants/RevokeAssignmentTest.php` (25) | ya | lulus |
| Tidak bisa menandai notifikasi milik user lain | `Feature/Notifications/MarkNotificationReadTest.php` (11) | ya | lulus |
| Permintaan delegasi (D-32, D-36) | `Feature/Assistants/MedicalEditDelegationRequestTest.php` (44) | ya | lulus |

### 5.2 `08-testing.md` §5A

| Kontrol | File test (jumlah test) | File ada? | Hasil |
|---|---|---|---|
| Tanpa scroll horizontal di 390/768/1440px | `Browser/ResponsiveLayoutTest.php` (9) | ya | lulus |
| Alur booking dengan keyboard saja; fokus terlihat | `Browser/PatientBookingFlowTest.php` (2) | ya | lulus |
| Error validasi di bawah field + `aria-describedby` | `Browser/RegistrationFlowTest.php` (6) | ya | lulus |
| Polling tidak memindah fokus/scroll | `Browser/QueuePollingTest.php` (7) | ya | lulus |
| Flash `toast` 4 jenis lewat `page.flash.toast` | `Feature/Ui/FlashToastTest.php` (6) | ya | lulus |
| Lonceng membuka panel di tempat; Esc; fokus kembali | `Browser/NotificationPanelTest.php` (5) | ya | lulus |
| Tidak ada kelas `dark:` di `resources/js` (`it('D-17: …')`, baris 53) | `Feature/Settings/AppearanceRemovedTest.php` (6) | ya | lulus |

Catatan: kontrol "Hex mentah di komponen" di §5A sengaja tidak punya test otomatis (dokumen menyebut `grep` di checklist review F3); tidak dijalankan di microtask ini. Kontrol "Tidak ada kelas `dark:`" dicek lewat test (baris di atas).

## 6. Temuan

Tidak ada yang diperbaiki. Setiap temuan hanya dicatat; perbaikan menunggu persetujuan (MT-T9.1-02).

### 6a. File test / dokumen yang tidak cocok

- **T91-01 — Dua skrip k6 belum ada.** `ls tests/Load/queue-polling.js tests/Load/schedule-page.js` → keduanya tidak ada (folder `tests/Load/` tidak ada; `t91-ls.log`). `08-testing.md` §4 baris TC-31 dan TC-38 menyebutnya sebagai bukti performa. Ini sesuai rencana (dibuat di MT-T9.2-01), jadi bukan kesalahan; dicatat agar TC-31 (bagian P) dan TC-38 tidak dianggap lulus.
- **T91-02 — Format tabel baris TC-48 di `08-testing.md` §4 rusak.** Baris `| TC-48 | … | U + F | … | — bagian simpan + kondisi terakhir + …` punya kolom ke-5 tambahan (`| — |` di dalam kolom "File test"), sehingga teks bukti ikut terbaca sebagai kolom lain. Isi file test-nya tetap terbaca (`Unit/Support/FdiToothTest.php`, `Feature/Odontogram/SaveOdontogramTest.php`, `LatestOdontogramTest.php`; semuanya ada). Hanya format dokumen.
- **T91-03 — Jumlah test service WhatsApp di `08-testing.md` §5 sudah usang.** Baris "Signature HMAC & timestamp di service" menulis "58 test service seluruhnya" (sejak MT-T7.1-02). Run ini: 73 test (signature 12, mask-phone 5, server 28, whatsapp-connection 28). Kemungkinan bertambah di microtask M7 berikutnya (mis. reset pairing, D-202); asal penambahan tidak ditelusuri. Tidak ada test hilang.
- **T91-04 — Jumlah microtask di `project_doc/README.md` berbeda dengan `microtask/README.md`.** `project_doc/README.md` baris 21: "173 microtask"; `microtask/README.md` baris 7: "Total **184 microtask** untuk **79 tiket**". Tidak terkait test; ditemukan saat membaca dokumen wajib.

Tidak ada file di `08-testing.md` §4/§5/§5A yang tidak ada atau namanya berbeda (79 path dicek, 77 ada, `t91-ls.log`; yang tidak ada hanya dua skrip k6 di T91-01).

### 6b. TC yang test-nya tidak punya bukti merah tertulis di `08-testing.md` §4

Cara cek: untuk tiap file di tabel TC, dicari entri (judul `###`) di `08-testing.md` yang menyebut nama file itu **dan** kata "merah"/"MERAH" berdekatan. Dua tabel di §4 (baris TC) tidak dihitung. Artinya: **tidak ada bukti merah tertulis di dokumen itu**, bukan berarti test tidak pernah merah (bukti bisa ada di log lokal `storage/logs/mt-*-red.log`, di dokumen lain, atau memang tidak dicatat).

- **T91-05 — `Feature/Auth/RegistrationTest.php` (23 test; TC-06, TC-07, TC-47).** Nama file tidak muncul di `08-testing.md` di luar tabel TC. Catatan: file ini berasal dari commit awal scaffold (`d5fdb07`); D-51 (decision log) menyebut test registrasi bawaan kit sengaja dibiarkan merah dari T1.2 sampai MT-T1.5-01 — itu sebuah pernyataan, bukan keluaran perintah.
- **T91-06 — `Unit/Support/FdiToothTest.php` (92 test; TC-48).** Nama file tidak muncul di 08 §4 selain tabel TC. `microtask/m1-akun-auth.md` baris 65 menulis "test sempat merah lalu hijau", tetapi tanpa keluaran di 08 §4.
- **T91-07 — `Feature/Security/PasswordHashingTest.php` (3 test; TC-05).** Hanya muncul di tabel TC dan satu kalimat di entri MT-T4.9-01 bagian B ("hijau tanpa perubahan harapan"). Tidak ada entri merah untuk file ini (ditulis di T1.5 menurut tabel TC).
- **T91-08 — `Browser/RegistrationFlowTest.php` (6 test; TC-06, §5A).** Sama: hanya disebut "hijau tanpa perubahan harapan" di entri MT-T4.9-01 bagian B; tidak ada entri merah untuk file ini.
- **T91-09 — `Concurrency/ParallelMedicalRecordNumberTest.php` (2 test; TC-49).** Hanya disebut sebagai contoh pola untuk test lain (entri MT-T4.2-02) dan di §2.2; tidak ada entri merah untuk file ini.
- **T91-10 — `Unit/Support/PhoneNumberTest.php` (34 test; TC-07), sebagian.** Bukti merah tertulis hanya ada untuk bagian `mask` (3 kasus tambahan; entri MT-T7.4-01 bagian A mencatat satu keluaran merah gabungan `WhatsappConnectionTest` + `PhoneNumberTest`: 61 test, 31 lulus (test lama PhoneNumber), 26 gagal + 4 error, antara lain `PhoneNumber::mask` belum ada). Tidak ada bukti merah tertulis untuk 31 kasus lain (normalisasi/variasi format yang menjadi inti TC-07).

File lain di tabel TC punya setidaknya satu entri yang menyebut file itu beserta bukti merah (daftar lengkap ada di data kerja `t91-red-evidence.json`). Catatan: pemeriksaan ini mencocokkan teks, bukan membuktikan isi merahnya.

### 6c. Harapan test vs PRD / keputusan terbaru

Yang dibaca langsung (isi test, bukan hanya nama): `tests/Feature/Appointments/CreateStaffAppointmentTest.php` (TC-10, TC-45, TC-54) dan `tests/Feature/Appointments/CancelAppointmentTest.php` (TC-19), dibandingkan dengan PRD §14.2 dan D-232 (14 Nov 2026).

**Tidak ada ketidakcocokan yang jelas ditemukan** pada keempat TC itu:

- **TC-10** — PRD §14.2: "Masuk kuota dan laporan yang sama; dapat ditautkan kemudian secara sah". `CreateStaffAppointmentTest.php:100` (`it('TC-10, BOOK-04, D-126: online dan pasien offline memakai kuota dan urutan antrean sesi yang sama')`) membuktikan bagian kuota/urutan (kapasitas 2 dipakai satu online + satu offline; pasien ke-3 ditolak). Bagian "laporan yang sama" dipakai di `OperationalReportTest.php` (filter `source` `offline`, baris 98/178/185) dan bagian "ditautkan kemudian" tidak diperiksa di file TC-10 (ada test tautkan/pindah pasien di `tests/Feature/Patients/MovePatientToAccountTest.php`, `MovePatientToNewAccountTest.php`; isinya tidak saya cocokkan dengan TC-10). Ini soal cakupan antar-file, bukan pertentangan.
- **TC-45** — PRD: "Booking melebihi kuota ditolak; sistem menampilkan sesi alternatif yang tersedia". `CreateStaffAppointmentTest.php:141` dan `:186` memeriksa penolakan kuota penuh dan daftar sesi alternatif (urut, dibatasi `clinic.alternative_sessions_max`, hanya sesi terbuka). D-232 butir (d) menyatakan cek praktik nonaktif dilakukan lebih dulu sehingga tidak ada alternatif untuk praktik nonaktif; ini diuji di `:289` (`it('D-126, D-232: Superadmin melewati scope praktik tetapi pendaftaran baru ke praktik nonaktif ditolak')`: 422 `appointment_session_id` "Sesi ini sudah ditutup", tanpa pendaftaran baru) — cocok dengan D-232 butir (b)/(c). `beforeEach` (`:43-48`) membuat pasangan `DoctorBranch` aktif sehingga alternatif valid.
- **TC-54** — PRD: "langsung berstatus Terdaftar … dan mendapat nomor antrean". `:56` memeriksa `AppointmentStatus::Registered`, `source` offline, `queue_number` 1, `reference_number` `BK-20361120-0001`. Cocok.
- **TC-19** — PRD: "Tepat batas diizinkan; sesudahnya ditolak". `CancelAppointmentTest.php:56` (`it('BOOK-07, TC-03/19, D-130: batas waktu mandiri inklusif cutoff dan eksklusif akhir sesi')`) dengan dataset batas waktu. Cocok.

Batas pemeriksaan: tidak semua 54 TC dibaca isi test-nya. TC lain tidak dibandingkan baris demi baris terhadap PRD/D-xx dalam microtask ini; tidak berarti sudah dinyatakan cocok.

### 6d. Test gagal atau tidak stabil

**Tidak ada.** Run paralel: 0 gagal, 0 error, 0 dilewati (5.038/5.038). Concurrency 6/6, Vitest 997/997, service WhatsApp 73/73. Karena tidak ada file gagal, tidak ada pengulangan per file dan tidak ada serial fallback. Tidak dinyatakan "tidak ada test flaky": hanya satu kali jalan per suite pada microtask ini, jadi kestabilan antar-run tidak diuji.

## 7. Lampiran — lokasi log mentah

Semua di folder `storage/logs/orca/m9/` (diabaikan git, **tidak di-commit**):

| File | Isi |
|---|---|
| `t91-env.log` | commit, branch, versi PHP/Node/macOS, image MySQL, `git status` sebelum dan sesudah |
| `t91-docker.log` | `docker compose ps` |
| `t91-build.log` | `npm run build` |
| `t91-pest-parallel.log`, `t91-junit.xml` | Pest paralel Unit+Feature+Browser; JUnit (5.038 testcase) |
| `t91-concurrency.log`, `t91-junit-concurrency.xml` | Pest Concurrency |
| `t91-vitest.log` | Vitest |
| `t91-whatsapp.log`, `t91-whatsapp-perfile.log`, `t91-whatsapp-typecheck.log` | Test service WhatsApp (total dan per file) dan typecheck |
| `t91-pint.log`, `t91-phpstan.log`, `t91-npm-check.log`, `t91-types-check.log` | Pemeriksaan F2 |
| `t91-ls.log` | Pemeriksaan keberadaan 79 path (file test, folder, file whatsapp-service, skrip k6) |
| `t91-per-file.json`, `t91-red-evidence.json`, `t91-map.json` | Data kerja: jumlah test per file dari JUnit, pencocokan bukti merah, pemetaan TC → file |

Tidak ada nilai `.env` yang ditampilkan atau disalin ke laporan ini.

## 8. Kelengkapan fitur M0–M8 (diisi orchestrator)

**Cara periksa (15 Nov 2026, commit `d3be75a`, baca kode saja):**
- 6 penelusur memeriksa setiap microtask M0–M8, ditambah perbaikan T1.10, T7.6, T8.6, FIX-\*, AUTH19 dan keputusan D-207..D-236. Untuk tiap butir mereka mencatat letak kode dan file test-nya.
- 2 pemeriksa membuka ulang kode dan dokumen untuk:
  - semua temuan;
  - 110 sampel butir "Ada" (minimal satu per tiket, termasuk semua butir keamanan, akses, data medis dan kuota).
- Orchestrator menilai hasil akhirnya.
- Laporan rinci (tidak di-commit): `storage/logs/orca/m9/trace-P1..P6.md` dan `verify-V1.md`, `verify-V2.md`.

**Hasil:**
- **186 baris diperiksa** (microtask, perbaikan tambahan, dan 4 baris keputusan susulan M2/M3): 180 Ada, 6 Tidak berlaku. Yang tidak berlaku: 3 microtask proses M0, ditambah MT-T0.7-06, MT-T8.5-01 dan MT-T8.5-02 yang dihapus D-26.
- **Sampel "Ada":** semuanya terbukti. Tidak ada klaim "Ada" yang ternyata kosong.
- **Bug** (kode bertentangan dengan PRD atau keputusan terbaru): **0**.
- **Hard delete data medis:** tidak ditemukan.

**Temuan yang dibuang karena salah lapor** (kode sudah sesuai keputusan):
- AUTH-14 dianggap bertentangan dengan PRD §12.3, padahal sama-sama mengikuti D-24.
- Status `in_service` tidak bisa ke `no_show`. Ini sesuai PRD §7.3 dan D-152.
- Antrean tidak menaut ke detail pendaftaran: salah. Tautan "Lihat detail" ada di `resources/js/components/queue/queue-table.tsx:183-190`.
- FILE-03: menjawab 404, bukan 403. Ini sesuai D-184/D-185 dan PRD TC-36.
- MED-10 sesuai D-28 butir 9.
- Sesi hari ini yang jamnya sudah lewat tetap diterbitkan. Ini sesuai D-98.

### 8.1 Butuh keputusan user (fitur atau alur yang belum ada; bukan bug)

| No | Temuan | Bukti | Dampak |
|---|---|---|---|
| K-01 | Tidak ada pintasan dari antrean atau detail pendaftaran ke halaman kunjungan (`staff/visits/show`, tempat mengisi pemeriksaan). Detail pendaftaran juga tidak menaut ke halaman pasien. | `queue-table.tsx:183-190` (menu hanya "Lihat detail"); `design/06-screens.md:76,78` tidak memintanya | Dokter harus membuka Pasien → cari nama → tab Kunjungan **[Anotasi Fase 2, M11: dikerjakan OQ-25, D-241 butir 2, MT-T11.1-01/02 — menu antrean "Buka pemeriksaan" dan tautan pasien di detail pendaftaran.]** |
| K-02 | Nomor HP akun nonaktif terkunci selamanya. Nomor itu tidak bisa dipakai daftar ulang, dan tidak ada fitur Superadmin untuk mengganti nomor akun nonaktif (dijanjikan schema). PRD AUTH-03 menulis "unik untuk akun login yang aktif". | `app/Actions/Fortify/CreateNewUser.php:39-41`; `05-backend-schema.md:61`; `01-prd.md:366`; D-51/D-54/D-68 | Pasien yang akunnya dinonaktifkan tidak bisa membuat akun baru dengan nomornya sendiri |
| K-03 | ODONTO-05 "dikaitkan dengan tindakan" per gigi belum ada. Yang ada hanya catatan singkat per gigi dan satu kolom Tindakan per kunjungan. | `database/migrations/2026_11_12_013014_create_odontogram_entries_table.php:18`; `01-prd.md:502` | Dokter tidak bisa menandai tindakan mana untuk gigi mana, kecuali lewat catatan |
| K-04 | Cabut undangan asisten tidak punya tombol. Backend sudah ada, dan design/06 sudah mencatatnya sebagai temuan terbuka. | `routes/staff.php:96`; `resources/js/pages/staff/assistants/index.tsx:72-73`; `design/06-screens.md:85` | Undangan yang salah dikirim hanya bisa ditunggu sampai kedaluwarsa |
| K-05 | Admin tanpa izin pendaftaran dan akun tanpa peran mendarat di halaman "Dashboard" kosong bawaan starter kit (pola placeholder). | `app/Http/Controllers/Staff/DashboardController.php:34`; `resources/js/pages/dashboard.tsx`; `03-system-design.md:634` (D-124) | Admin melihat halaman kosong setelah login; menu sidebar tetap bisa dipakai **[Anotasi Fase 2, M11: dikerjakan OQ-28, D-241 butir 1, MT-T10.6-01 (jalur M11, D-247) — halaman keterangan menggantikan halaman kit.]** |
| K-06 (rendah) | Bila pengiriman OTP gagal setelah pemeriksaan layanan lolos, pasien tidak diberi tahu. | `app/Actions/Otp/RequestPasswordResetOtp.php:31-46`; `app/Jobs/SendPasswordResetOtp.php:76-78`; D-199(f) | Pasien menunggu OTP yang tidak datang, lalu harus minta ulang **[Anotasi Fase 2, M11: diputuskan OQ-29, D-241 butir 3 — pasien tetap tidak diberi tahu; halaman `admin/whatsapp` kini menunjukkan Sehat/Bermasalah dan jumlah OTP gagal 24 jam (MT-T11.2-02/03).]** |
| K-07 (rendah, tidak pasti) | Akun yang punya peran pasien sekaligus staf diperlakukan sebagai pasien saat mengunduh lampiran. | `app/Policies/MedicalFilePolicy.php:20-39` | Kasus langka; staf itu hanya melihat lampiran yang terlihat pasien **[Anotasi Fase 2, M11: dikerjakan OQ-30, D-241 butir 2, MT-T11.3-01 — akun ganda memakai aturan staf lebih dulu saat mengunduh lampiran.]** |
| K-08 (info) | Tambah/ubah cabang tidak dicatat di audit log. PRD §12.5 tidak mewajibkannya. | `app/Actions/Admin/CreateBranch.php`, `UpdateBranch.php` | Tidak ada jejak siapa yang mengubah cabang |

### 8.2 Sebelum go-live (bukan bug, sudah diketahui)

- Teks persetujuan aktif masih memuat `[alamat klinik]` dan `[nomor kontak klinik]`. Superadmin mengisinya lewat `admin/consent-texts` (OQ-18, D-220) di `database/seeders/ConsentTextSeeder.php:28`.
- OPS-02 (identitas nomor pengirim WhatsApp) ditunda oleh D-202 butir b. **[Anotasi Fase 2, M11: dibalik D-241 butir 2 — nomor dan nama akun pengirim kini tampil di `admin/whatsapp` (MT-T11.2-01..03).]**
- Pertanyaan terbuka yang masih memakai aturan sementara (decision log baris 382), misalnya OQ-05 batas ubah jadwal (DL-45) dan OQ-12. Dikunci saat UAT.
- Rencana T9.2 baru punya skrip beban halaman jadwal dan polling antrean. Skrip untuk rekap dashboard (NFR-08 / REPORT-09) belum direncanakan (`m9-qa-uat-serah-terima.md:48-49` vs `:58-62`).

### 8.3 Dokumen belum sinkron dengan keputusan terbaru (kode sudah benar)

- `05-backend-schema.md:635,639`: Superadmin demo (D-206).
- `design/06-screens.md:82`, `:94` dan `01-prd.md:1095`: aturan reset akun staf (D-204 butir 2 sudah diganti D-220/D-221).
- `01-prd.md:1356`: OQ-14 belum ditandai terjawab sebagian (D-220 butir 4).
- `microtask/m1-akun-auth.md` MT-T1.4-01 masih menyebut `lockForUpdate`, padahal kode memakai upsert (D-57).
- PRD §8.5: nama variabel disk berbeda dengan `.env.example` dan TRD §5.
- `project_doc/README.md` menulis 173 microtask, padahal `microtask/README.md` menulis 184 (T91-04).
- `08-testing.md` §5 menulis 58 test service, padahal jumlahnya 73 (T91-03). Baris TC-48 di tabel §4 rusak (T91-02).
- Sisa kode starter kit yang tidak terpakai (`app-header-layout.tsx`, `auth-split-layout.tsx`, dll.) masih ada. **[Anotasi Fase 2, M11: dihapus OQ-33 b, D-241 butir 2, MT-T11.7-01 (8 file).]**

### 8.4 Bukti TDD

Temuan T91-05..T91-10 (§6): enam test fondasi M0/M1 lulus, tetapi bukti "sempat merah"-nya tidak tertulis di 08 §4. Bukti itu tidak bisa dibuat ulang sekarang tanpa membongkar kode. Usulan: cukup dicatat, tanpa tindakan.

**Kesimpulan:** semua fitur yang diminta microtask M0–M8 dan perbaikan tambahannya sudah ada di kode dan diuji. Sisa temuan berupa alur yang belum dirancang (8.1), persiapan go-live (8.2) dan dokumen yang tertinggal (8.3). Perbaikan menunggu pilihan user (MT-T9.1-02).

Keputusan user atas temuan ini (16 Nov 2026): D-237. Butir yang ditunda dicatat sebagai OQ-25..OQ-33.
