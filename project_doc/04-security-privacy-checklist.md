# Keamanan & privasi: checklist

| Kunci | Isi |
|---|---|
| Tujuan | Daftar kontrol keamanan dan privasi beserta status dan bukti test; rujukan ASVS 5.0 hanya baseline. |
| Sumber kebenaran | Sama dengan [04-security-privacy.md](04-security-privacy.md) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [04-security-privacy.md](04-security-privacy.md) (induk), [04-security-privacy-keputusan.md](04-security-privacy-keputusan.md) (keputusan & alasan), [07-environments.md](07-environments.md#produksi-sebelum-data-nyata) |

## Checklist

Kolom "Bab ASVS 5.0" hanya rujukan area, bukan klaim kepatuhan; pemetaan nomor bab kasar dan perlu dicocokkan dengan teks ASVS 5.0 [VERIFIKASI]. Status: `Terpenuhi`, `Sebagian`, `Belum`, atau `Sebelum data nyata` (harus beres sebelum data nyata dimasukkan; prosedur di [07-environments.md](07-environments.md#produksi-sebelum-data-nyata)). Test per kontrol didaftarkan di `tests.md` domain pemilik.

| No | Kontrol | Bab ASVS 5.0 | Status | Bukti test |
|---|---|---|---|---|
| 1 | Sandi di-hash (bcrypt), tidak ada enkripsi reversibel | V6 Authentication [VERIFIKASI] | Terpenuhi | `tests/Feature/Security/PasswordHashingTest.php` |
| 2 | Sandi minimal 8 karakter di semua lingkungan; sandi baru tidak boleh sandi awal bersama | V6 Authentication | Terpenuhi | `tests/Feature/AppServiceProviderTest.php`, `tests/Feature/Auth/TemporaryPasswordGateTest.php` |
| 3 | Pembatas login (5 per menit per nomor + IP), pesan gagal netral, akun nonaktif tidak bisa login | V6 Authentication | Terpenuhi | `tests/Feature/Auth/LoginTest.php`, `tests/Feature/Admin/UserAccountStatusTest.php` |
| 4 | Pembatas OTP: jeda bertahap dan batas per jam per nomor dan IP (angkanya: [01-auth-account AUTH-11](domains/01-auth-account/spec.md#3-kebutuhan)); anti-enumerasi pesan dan waktu seragam | V6 Authentication | Sebagian (jeda bertahap dan batas per jam sudah; hasil kirim nyata belum ditampilkan) | `tests/Feature/Otp/PasswordResetOtpTest.php`, `tests/Unit/OtpResendCooldownTest.php` |
| 5 | OTP, token reset, kode reset hanya hash dan tidak masuk log | V6 Authentication; V16 Security Logging and Error Handling | Terpenuhi | `tests/Feature/Otp/PasswordResetOtpTest.php`, `tests/Feature/Otp/SendPasswordResetOtpJobTest.php`, `tests/Feature/Auth/ManualPasswordResetTest.php` |
| 6 | Sesi: regenerasi saat login, sesi lain dihapus setelah ganti atau reset sandi, sesi dihapus saat akun dinonaktifkan (risiko tulis ulang sesi pada permintaan paralel: [OQ-111](09-open-items.md#oq-111)) | V7 Session Management | Terpenuhi | `tests/Feature/Auth/LoginTest.php`, `tests/Feature/Settings/SecurityUpdateTest.php`, `tests/Feature/Admin/UserAccountStatusTest.php` |
| 7 | Cookie sesi atribut `Secure` saat HTTPS (`SESSION_SECURE_COOKIE` di contoh konfigurasi, prosedur deploy, respons HTTPS diperiksa) | V7 Session Management | Sebelum data nyata | `tests/Feature/Security/EnvironmentExamplesTest.php` untuk contoh konfigurasi. Periksa respons HTTPS saat deploy |
| 8 | CSRF aktif; kegagalan menampilkan halaman 419 netral | V3 Web Frontend Security [VERIFIKASI] | Terpenuhi | `tests/Feature/Errors/ErrorPagesTest.php` (halaman 419) |
| 9 | HTTPS TLS 1.2 atau lebih baru untuk akses non-lokal; HSTS | V12 Secure Communication [VERIFIKASI] | Sebelum data nyata | `tests/Feature/Security/SecurityHeadersTest.php` untuk HSTS. Periksa TLS saat deploy |
| 10 | Header keamanan global (CSP mode laporan saja, anti-clickjacking, referrer, HSTS di produksi HTTPS) dipasang di aplikasi dan diperiksa pada respons akhir ([aturan](04-security-privacy.md#header-keamanan-global)) | V3 Web Frontend Security [VERIFIKASI]; V13 Configuration | Sebelum data nyata | `tests/Feature/Security/SecurityHeadersTest.php`. Periksa respons akhir saat deploy |
| 11 | Alamat asli pengunjung hanya dari perantara tepercaya yang terdaftar di server di balik perantara ([aturan](04-security-privacy.md#alamat-asli-pengunjung)); batas OTP, login, reset, polling memakai IP yang benar | V13 Configuration [VERIFIKASI] | Sebelum data nyata | `tests/Feature/Security/TrustedProxiesTest.php`, `tests/Feature/Security/EnvironmentExamplesTest.php` untuk contoh konfigurasi. Isi `TRUSTED_PROXIES` dan periksa alamat tercatat saat deploy |
| 12 | `APP_ENV=production`, `APP_DEBUG=false`; seeder demo tidak berjalan di production | V13 Configuration | Sebelum data nyata | `tests/Feature/Database/DatabaseSeederTest.php`, `tests/Feature/Database/DemoDataSeederTest.php` |
| 13 | Production: `zend.exception_ignore_args=On` dan `SESSION_ENCRYPT=true` | V13 Configuration; V14 Data Protection | Sebelum data nyata | belum ada test |
| 14 | Policy untuk setiap aksi tulis dan rute berlogin (kecuali pengecualian akun sendiri) | V8 Authorization | Terpenuhi (Settings tanpa Policy: pengecualian akun sendiri yang diputuskan) | `tests/Feature/Access/IdorTest.php` |
| 15 | Lingkup di server: ubah ID di URL tidak membuka data lintas dokter, cabang, atau pasien | V8 Authorization | Terpenuhi | `tests/Feature/Access/IdorTest.php`, `tests/Feature/Access/PracticeScopeTest.php`, `tests/Feature/Access/AdminBranchScopeTest.php` |
| 16 | Superadmin dan Admin tanpa akses klinis; Admin tanpa cabang ditolak | V8 Authorization | Terpenuhi | `tests/Feature/Access/SuperadminMedicalAccessTest.php`, `tests/Feature/Access/AdminWithoutBranchGateTest.php` |
| 17 | Model hak: izin langsung per akun tidak ada; operasi khusus Superadmin memeriksa role | V8 Authorization | Terpenuhi | `Feature/Access/SuperadminRoleGateTest`, `DirectPermissionRemovalTest`, `Feature/Database/ReleaseAllDirectPermissionsTest` |
| 18 | 403 tanpa izin, 404 di luar lingkup; halaman galat tanpa detail | V8 Authorization; V16 Security Logging and Error Handling | Terpenuhi | `tests/Feature/Access/IdorTest.php`, `tests/Feature/Errors/ErrorPagesTest.php` |
| 19 | Resource whitelist; `internal_note` tidak pernah ke pasien | V14 Data Protection | Terpenuhi | `tests/Feature/Patient/VisitHistoryPrivacyTest.php`, `tests/Feature/MedicalRecords/UpdateMedicalRecordVisibilityTest.php` |
| 20 | Validasi input lewat FormRequest; urut dan cari hanya kolom whitelist | V2 Validation and Business Logic | Terpenuhi | `tests/Feature/Requests/SearchListRequestTest.php`, `tests/Feature/Admin/AuditLogSortTest.php` |
| 21 | Ekspor tanpa kolom klinis dan anti injeksi rumus | V1 Encoding and Sanitization; V14 Data Protection | Terpenuhi | `tests/Feature/Reports/ReportExportTest.php` |
| 22 | File medis: disk privat, tipe dinilai dari isi, batas 10 MB, nama acak | V5 File Handling | Terpenuhi | `tests/Feature/MedicalFiles/UploadMedicalFileTest.php`, `tests/Feature/MedicalFiles/MedicalDiskConfigTest.php` |
| 23 | Unduh lampiran lewat Policy, header aman, audit setiap unduhan | V5 File Handling; V8 Authorization | Terpenuhi | `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php`, `tests/Feature/MedicalFiles/DownloadMedicalFileDualRoleTest.php` |
| 24 | Cadangan lampiran dan basis data produksi | V14 Data Protection | Sebelum data nyata | belum ada test |
| 25 | Audit aksi sensitif tanpa data sensitif; halaman audit memakai whitelist dan lingkup | V16 Security Logging and Error Handling | Terpenuhi | `tests/Feature/Admin/AuditLogTest.php`, `tests/Feature/Admin/AuditLogFailClosedTest.php` |
| 26 | Masa simpan audit per kelompok dengan kelompok terkunci | V16 Security Logging and Error Handling | Belum (satu batas 365 hari + dua kelompok simpan) | `tests/Feature/Admin/CleanAuditLogsTest.php` (perilaku yang ada saja) |
| 27 | Log aplikasi tanpa data sensitif; level log per lingkungan | V16 Security Logging and Error Handling | Sebagian (level ada di berkas lingkungan) | belum ada test |
| 28 | API internal service WhatsApp ber-HMAC: arah aplikasi ke service ada untuk semua rute; service juga menandatangani laporan hasilnya; akun database dibatasi pada database WhatsApp (skrip `docker/mysql/whatsapp-database.sh`, diuji manual) dan port staging tidak dipublikasikan; penerima laporan yang memeriksa tanda tangan di Laravel belum | V4 API and Web Service [VERIFIKASI] | Sebagian (penerima laporan di Laravel belum) | `whatsapp-service/test/signature.test.ts`, `whatsapp-service/test/server.test.ts`, `whatsapp-service/test/http-routes.test.ts`, `whatsapp-service/test/session-routes.test.ts`, `whatsapp-service/test/queue-routes.test.ts`, `whatsapp-service/test/final-reporter.test.ts`, `whatsapp-service/test/startup.test.ts`, `tests/Feature/Integrations/WhatsappServiceClientTest.php` |
| 29 | Polling terotorisasi dan dibatasi; ringkasan publik hanya membaca | V4 API and Web Service | Terpenuhi | `tests/Feature/Polling/SessionSummaryTest.php`, `tests/Feature/Polling/StaffQueuePollingTest.php`, `tests/Feature/Polling/MyAppointmentStatusTest.php` |
| 30 | Secret tidak di repo; berkas env service `0600` | V13 Configuration | Terpenuhi | `tests/Feature/Console/WhatsappSetupCommandTest.php` |
| 31 | Sandi awal bersama: wajib ganti sebelum akses lain | V6 Authentication | Sebagian (risiko diterima) | `tests/Feature/Auth/TemporaryPasswordGateTest.php` |
| 32 | Persetujuan data terikat versi teks dan dicek pada setiap request | V14 Data Protection | Terpenuhi | `tests/Feature/Consents/ConsentTextVersionTest.php` |
| 33 | Teks persetujuan versi 1 yang aktif harus diganti sebelum data nyata (masih memuat tempat kosong alamat dan nomor kontak klinik); tinjauan privasi teks persetujuan | V14 Data Protection | Sebelum data nyata | belum ada test; lihat [11-admin-settings](domains/11-admin-settings/spec.md) |
| 34 | Kebijakan retensi dan penghapusan data nyata ([OQ-10](09-open-items.md#oq-10)) diputuskan | V14 Data Protection | Sebelum data nyata | tidak berlaku |
| 35 | Uji beban dan uji keamanan resmi | V15 Secure Coding and Architecture [VERIFIKASI] | Sebelum data nyata | belum ada test (ditunda) |
| 36 | Pembatas laju per menit untuk endpoint publik `POST /verify-otp` dan `POST /reset-password`; endpoint kode reset manual staf dan admin sengaja tidak dibatasi (hanya pengguna login berizin) | V6 Authentication | Terpenuhi | `tests/Feature/Otp/PasswordResetRateLimitTest.php` |
