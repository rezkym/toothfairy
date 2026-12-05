# 09 — Implementation Plan

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; disesuaikan D-21..D-38 (6–7 November 2026). **Status pelaksanaan per 24 November 2026:** M0–M8 selesai; M9 tahap 1 (MT-T9.1-01, laporan hasil test) selesai dan temuannya diputuskan user di D-237 (sebagian ke M10, sebagian ditunda ke OQ-25..OQ-33); sisa M9 (T9.2–T9.5) ditunda [D-241]; M10 (termasuk T10.0, D-240), M11, M12, dan M13 selesai (M13: T13.1–T13.11, keputusan D-265..D-275). |
| Sumber | PRD §15 (tahap A–J), §19 (DoD), seluruh requirement PRD §6 |
| Cara pakai | Kerjakan **berurutan** per milestone. Satu tiket = satu sesi kerja AI yang bisa diverifikasi. Jangan memulai tiket yang dependensinya belum selesai. |

## 0. Aturan eksekusi tiket (wajib untuk AI/vibe coding)

1. Baca tiket, requirement ID terkait di `01-prd.md`, dan bagian dokumen yang dirujuk.
2. Cek `10-decision-log.md`: usulan berstatus **Diusulkan** yang menyentuh tiket ini harus disetujui user dulu; bila belum, tanyakan.
3. **TDD wajib [D-36]:** tulis test **lebih dulu**, jalankan dan pastikan **merah**, baru implementasi sampai hijau, lalu rapikan. Test ditulis di tiket yang membuat fiturnya — tidak ada test yang dijadwalkan di tiket sebelum fiturnya dibuat. Harapan test (nilai, status, pesan, akses) diturunkan dari PRD, acceptance criteria, TC, dan dokumen ini, **bukan** dari perilaku kode yang sudah ditulis. Dilarang mengubah harapan test agar cocok dengan kode; bila kode berbeda dari dokumen, kode yang diperbaiki; bila dokumen yang keliru atau tidak jelas, berhenti dan lapor user. File test TC: `08-testing.md` §4; aturan lengkap: `08-testing.md` §0.
4. Implementasi mengikuti `06-code-style.md`; nama dari `11-glossary.md`; schema dari `05-backend-schema.md`. Tiket yang membuat/mengubah halaman mengikuti `DESIGN.md` + `design/06-screens.md` (halaman terkait) dan hanya memakai token `design/02`.
5. Jalankan pemeriksaan lokal ringan `06-code-style.md` F2 (di Mac hanya test yang berkaitan dengan perubahan; suite penuh hanya di GitHub Actions) [D-401], push branch kerja, buka PR ke `staging`, dan tunggu CI hijau. Semua harus hijau.
6. Perbarui dokumen bila kontrak berubah (schema, route, enum).
7. Laporkan ke user: apa yang dibuat, hasil test, usulan/penyimpangan (bila ada). **Tidak ada improve diam-diam.**
8. Definition of Done per tiket = PRD §19.1.

Dependensi milestone:

```mermaid
flowchart LR
    M0[M0 Scaffold] --> M1[M1 Akun & Auth]
    M1 --> M2[M2 Organisasi & Akses]
    M2 --> M3[M3 Jadwal & Sesi]
    M3 --> M4[M4 Pendaftaran]
    M4 --> M5[M5 Antrean & Polling]
    M5 --> M6[M6 Klinis]
    M6 --> M7[M7 OTP & WhatsApp]
    M7 --> M8[M8 Laporan, Admin, Audit]
    M8 --> M9[M9 QA, UAT, Serah terima]
```

M7 dikerjakan **setelah M6**, tidak paralel [D-36]: halaman yang dipakai M7 (area admin T2.2, `staff/patients/show` T4.10, notifikasi T3.4/T5.6) harus selesai lebih dulu. PRD §15.2 mengizinkan paralel; user memilih berurutan.

**Catatan urutan antartiket [D-29]** (tiket tetap di milestone-nya, tetapi dikerjakan pada titik berikut):

| Pekerjaan | Dikerjakan | Alasan |
|---|---|---|
| T0.2 (git) | langsung setelah T0.1 | Commit awal berisi scaffold dan dokumen awal (`d5fdb07`) |
| Konstanta `App\Support\TemporaryPassword::VALUE` (`12345678`) | dibuat di T1.7 [D-36] | Dipakai pertama kali oleh aturan "password baru tidak boleh `12345678`" (T1.7), lalu T2.2 dan T4.5; satu konstanta untuk semua akun sementara |
| Penghapusan kolom `users.email` | di T1.6 (bukan T1.2); di T1.2 kolom dibuat **nullable** bila kolom kit NOT NULL [D-34] | Login HP baru ada di T1.6; email tetap tersedia untuk autentikasi kit; registrasi HP di T1.5 tanpa email tidak gagal [D-34]. Pengecualian D-51: test registrasi kit dibiarkan merah dari T1.2 sampai MT-T1.5-01 karena `phone` langsung wajib; jangan skip atau mengubah harapan test. Semua test lain wajib hijau |
| Bukti "superadmin login" T1.3 | dicek di T1.6 | Login HP baru ada di T1.6 |
| `User::ownsPatient` | di T1.9 (bukan T2.3) | T1.9 sudah membutuhkannya |
| T2.5 (onboarding) dan tampilan T2.6 (tab toleransi) | setelah T3.1 | Form jadwal dan halaman `staff/schedules/index` dibuat di T3.1 |
| T2.8 `DemoDataSeeder` | setelah T2.7 | Butuh tabel dokter, asisten, pasien |
| Migration `appointments`, `appointment_events`, FK `current_appointment_id` (bagian T4.1) | setelah T3.1, sebelum T3.2 [D-34] | T3.2 (test "sesi berpendaftar tidak diubah") dan T3.3–T3.5 butuh tabel `appointments`; semua FK-nya (`patients` T1.2, `users`, `appointment_sessions` T3.1) sudah ada setelah T3.1 |
| T4.10 (halaman pasien petugas) | sebelum T4.8 | Menu aksi T4.8 ada di `staff/patients/show` |
| Tampilan pasien T4.6 dan T4.7 | setelah T4.9 | Tombolnya ada di `patient/appointments/show` (T4.9) |
| Migration `visits` | awal T5.1 (dipindah dari T6.1) | "Panggil" membuat baris `visits` |
| T6.3a (permintaan delegasi) | langsung setelah T6.3 | Memakai delegasi & halaman `staff/delegations/index` dari T6.3 |
| T5.7 (isi penuh `staff/dashboard`) | setelah T5.5 | Butuh data persetujuan (T4.3) dan antrean (T5.1) |
| M7 (OTP & WhatsApp, termasuk T7.5 reset manual) | setelah M6 selesai [D-36] | T7.4 butuh area admin (T2.2); T7.5 butuh `staff/patients/show` (T4.10), `admin/users` (T2.2), tabel `notifications` (T3.4) |

---

## M0 — Scaffold & fondasi (PRD tahap B)

| Tiket | Pekerjaan | Selesai bila |
|---|---|---|
| T0.1 | Cek `laravel new --help` untuk memastikan opsi React starter kit & Pest [VERIFIKASI]. Scaffold ke folder sementara di luar root (root sudah berisi `project_doc/`, `reference/`, `docker/`, `.env`), mis. `laravel new toothfairy-scaffold --react --pest --no-interaction` di folder induk, lalu pindahkan isinya ke root **tanpa menimpa** `project_doc/`, `reference/`, `docker/`, `docker-compose.yml`, `SOUL.md`, `AGENTS.md`, `DESIGN.md`, `CLAUDE.md`, `HANDOFF.md` (bila scaffold membawa file bernama sama, laporkan ke user dulu). Gabungkan `.gitignore` (tambahkan `.env`, `whatsapp-service/storage/`, `whatsapp-service/node_modules/`). Gabungkan `.env`: ambil `.env` hasil scaffold, set nilai `DB_*` dari `.env` yang sudah ada (membaca `.env` boleh [D-21]; nilainya tidak disalin ke dokumen/laporan), pertahankan `DB_ROOT_PASSWORD`. Gabungkan `.env.example` [D-30]: pakai `.env.example` scaffold sebagai dasar, set nama & nilai contoh `DB_*` mengikuti `.env.example` lama (termasuk `DB_ROOT_PASSWORD` tanpa nilai rahasia), dan baris komentar lama "Salin ke .env lalu isi password. Jangan commit .env." dipertahankan [D-35], lihat `02-trd.md` §5. Hapus folder sementara | `php artisan --version` = Laravel 13.x; `.env` berisi `DB_*` lama; `.env.example` berisi `DB_*` contoh tanpa nilai rahasia; folder dokumen utuh |
| T0.2 | Inisialisasi git [D-22], **langsung setelah T0.1**; commit awal berisi scaffold kit dan dokumen proyek yang sudah ada (`d5fdb07`; riwayat tidak diubah). Setiap commit **hanya atas nama user** (`git config` user); **dilarang** trailer `Co-Authored-By` Claude atau mencantumkan Claude/AI sebagai kontributor. Branch utama bernama `main` [Hasil VERIFIKASI (MT-T0.2-01): `git init` langsung membuat `main` karena `git config init.defaultBranch` = `main`; tidak perlu rename]; setelah commit awal buat branch tetap `staging` dari `main`; tiket berikutnya dikerjakan di branch sendiri dari `staging` lalu di-merge ke `staging` (boleh langsung) (`06-code-style.md` §F5); push dilarang, merge ke `main` hanya atas izin user [D-35] | Riwayat git dimulai dari commit `d5fdb07` (kit + dokumen awal); `git branch` memuat `main` dan `staging`; `git log --format='%an <%ae>%n%b'` hanya berisi identitas user, tanpa trailer Claude/AI |
| T0.3 | Atur `config/app.php` timezone `UTC`, locale `id`; buat `lang/id/validation.php`; `config/clinic.php` (semua key di schema §4.12, termasuk `invite_*` [D-23]) | Test unit membaca config |
| T0.4 | `phpunit.xml` ke MySQL testing, testsuite `Concurrency` & `Browser`; pasang Pest Browser plugin + Playwright [VERIFIKASI nama paket & langkah]; pasang Vitest + React Testing Library + `jsdom` untuk test komponen React [D-37] | `php artisan test` hijau dengan test bawaan kit; `npm run test` (Vitest) bisa dijalankan |
| T0.5 | Hapus fitur kit yang ditolak (2FA, passkeys, verifikasi email, reset password email, hapus akun) beserta test, route, komponen, migration/kolom [DL-01]; cek `grep -ri "two.factor\|passkey\|verify-email\|email_verified" app resources routes tests database config` kosong di `app resources routes database config`; di `tests` hanya tes negatif yang boleh memuat nama itu (`RemovedKitFeaturesTest.php`, `SecurityUpdateTest.php`) | Semua pemeriksaan F2 hijau |
| T0.6 | `AppServiceProvider`: `Model::preventLazyLoading(! app()->isProduction())`, `Date::use(CarbonImmutable::class)` [DL-40] | Test lazy-loading melempar exception di testing |
| T0.7 | Pasang paket satu per satu: permission, activitylog, medialibrary, excel, dompdf (publish migration/config seperlunya) | Composer sukses tanpa memaksa platform; isi `02-trd.md` §2.4 |
| T0.8 | Isi `02-trd.md` §2.4 versi terkunci; catat hasil VERIFIKASI (`strict_types`, `phpunit.xml`, chisel, `composer run dev`) di dokumen terkait | Dokumen ter-update |
| T0.9 | **Fondasi tampilan** (`design/02` §12, `design/03`, `design/04` §9):<br>• hapus appearance, toggle tema, blok `.dark` dan kelas `dark:` [D-17];<br>• isi token warna/radius/bayangan di `resources/css/app.css`;<br>• pasang font Plus Jakarta Sans + uji `tabular-nums` (gagal → Inter, perbarui DL-46) [DL-46];<br>• `<Toaster />` + flash `toast` 4 jenis [DL-48];<br>• varian `tone` di `ui/badge`;<br>• kerangka aplikasi (sidebar ikon+tulisan bisa diciutkan, top bar), kerangka pasien ponsel (bottom nav) [DL-49], kerangka auth;<br>• `<html lang="id">`.<br>Catat hasil VERIFIKASI design (nama layout kit, rumus radius, format warna, perilaku Sonner) di dokumen design | Browser: login & dashboard kosong tampil di 390/768/1440 tanpa scroll horizontal, fokus keyboard terlihat; Feature: flash 4 jenis terkirim lewat `page.flash.toast` (`03-system-design.md` §3); `grep -r "dark:" resources/js` kosong |

## M1 — Akun, registrasi, login, persetujuan (PRD tahap C)

Requirement: AUTH-01, AUTH-02, AUTH-03, AUTH-04, AUTH-05, AUTH-06, AUTH-07, AUTH-13, AUTH-14 (ubah HP, T1.8), AUTH-15, AUTH-16, AUTH-17, AUTH-18, OPS-09 (bagian model), ACCESS-01, ACCESS-02.

| Tiket | Pekerjaan | Test |
|---|---|---|
| T1.1 | Enum dasar (`11-glossary.md` §5) + `PhoneNumber`, `ClinicClock`, `FdiTooth` | Unit: `PhoneNumberTest`, `ClinicClockTest`, `FdiToothTest`, enum test |
| T1.2 | Migration `users` (ubah melalui migration baru; hasil VERIFIKASI MT-T1.2-01, 7 Nov 2026: migration kit `0001_01_01_000000_create_users_table.php` memuat `string('email')->unique()` **NOT NULL**, sehingga migration baru `2026_11_07_151910_update_users_table.php` membuatnya **nullable** [D-34]; kolom **belum** dihapus — dipindah ke T1.6 [D-29]), `clinics`, `branches`, `number_sequences`, `patients`, `consent_texts`, `consents`, `system_settings`; model + factory | Migration fresh sukses; pengecualian test registrasi kit sesuai D-51 |
| T1.3 | `RoleAndPermissionSeeder`, `ClinicSeeder`, `ConsentTextSeeder` (draf PRD §12.7), `SystemSettingSeeder`; command `app:create-superadmin` | Seeder idempoten; superadmin login (dicek di T1.6 [D-29]) |
| T1.4 | `ReserveNextNumber` + pembuatan No. RM `RM-YYYY-NNNNN` | TC-49 (Concurrency) |
| T1.5 | Registrasi Fortify: nama, HP, password, centang persetujuan → user + role `patient` + pasien pertama (`self`) + No. RM + consent | TC-06, TC-07, TC-47, TC-05 (bagian hash password: `Feature/Security/PasswordHashingTest.php`) [D-36] |
| T1.6 | Login HP + password, rate limit, `last_login_at`, audit log `auth`; hapus kolom `users.email` (sejak T1.2 nullable [D-34]) beserta pemakaiannya di kit [D-29, DL-20] | TC-06, AUTH-13; superadmin hasil `app:create-superadmin` (T1.3) bisa login |
| T1.7 | Konstanta tunggal password sementara `App\Support\TemporaryPassword::VALUE` = `12345678` [D-36]; middleware `EnsurePasswordIsChanged` + halaman ganti password sementara (password baru tidak boleh sama dengan konstanta itu); `EnsureConsentIsCurrent` + halaman persetujuan (juga untuk akun buatan petugas) | TC-09, TC-08 (bagian gerbang akses, akun dari factory `temporaryAccount()`; pembuatan akun oleh petugas diuji di T4.5), TC-53 (bagian persetujuan ulang) |
| T1.8 | Profil pemilik akun (tanpa email), ubah password, ubah HP dengan confirm password | AUTH-05, AUTH-14 |
| T1.9 | `User::ownsPatient` [D-29]; anggota keluarga: daftar, tambah, lengkapi identitas opsional | TC-39 (bagian data), AUTH-16, AUTH-18 |
| T1.10 | Perbaikan temuan M1 [DL-57]: backend shared role/izin dan zona waktu, pemisahan galat login, throttle password, toast bernama pasien; tampilan sidebar, fokus, judul tab, galat/alert, helper tanggal dan outline | Feature kontrak backend (D-73), Browser/Vitest tampilan; F2 hijau; cek UI 390/768/1440px |

## M2 — Organisasi, dokter, asisten, akses (PRD tahap C)

Requirement: ACCESS-03, ACCESS-04, ACCESS-05, ACCESS-06, ACCESS-07, ACCESS-08 (bagian kelola akun), ACCESS-09, ACCESS-10 (model delegasi), ACCESS-11, SCHED-01, SCHED-02, SCHED-14.

| Tiket | Pekerjaan | Test |
|---|---|---|
| T2.1 | Migration `doctors`, `doctor_branches`, `doctor_assistant_invites`, `doctor_assistant_assignments`, `medical_edit_delegations` + model/factory | — |
| T2.2 | Admin: kelola cabang, akun dokter (user + profil dokter + cabang), akun asisten [DL-38]. Akun dokter/asisten memakai **password sementara `12345678`** dari konstanta tunggal `App\Support\TemporaryPassword::VALUE` (T1.7) [D-36] (tidak dicetak di log/laporan/respons, `07-security.md` §2.1) + wajib ganti saat login pertama (`must_change_password`, middleware `EnsurePasswordIsChanged` T1.7) [D-28, D-35] | `Feature/Admin/*` |
| T2.3 | `User::canOperatePractice`; kerangka Policy (`ownsPatient` sudah dibuat di T1.9 [D-29]) | TC-11 (bagian scope `canOperatePractice` per dokter/cabang), TC-36 (kerangka `IdorTest` + route berparameter yang sudah ada). Bagian jadwal TC-11 dan TC-50 **tidak** di sini — fiturnya belum ada [D-36] |
| T2.4 | Invite: buat kode (tampil sekali) dengan masa berlaku pilihan dokter 1–30 hari (bawaan 7), sekali pakai [D-23]; terima, kedaluwarsa, cabut | TC-12 |
| T2.5 | Onboarding assignment: toleransi + jadwal wajib (jadwal dibuat di T3.1, tiket ini menyelesaikan alur setelah M3 T3.1) | TC-13 |
| T2.6 | Ubah toleransi keterlambatan dokter + activitylog `doctor-settings` | TC-14 |
| T2.7 | Cabut assignment → akses hilang | `RevokeAssignmentTest` |
| T2.8 | `DemoDataSeeder`: dokter, asisten, pasien **fiktif** (`05-backend-schema.md` §6); hanya local/testing **[diperluas D-394: local/testing/staging]**, tidak pernah di produksi [D-28, PRD §15.3, NFR-18] | Seeder membuat data fiktif; tidak berjalan di produksi |

> Catatan dependensi: T2.5 butuh form jadwal dari T3.1; kerjakan T3.1 lalu kembali ke T2.5. Tab toleransi T2.6 ada di halaman T3.1, jadi tampilannya juga setelah T3.1 [D-29].

## M3 — Jadwal & sesi (PRD tahap D)

Requirement: SCHED-03, SCHED-04, SCHED-05, SCHED-06, SCHED-07, SCHED-08, SCHED-09, SCHED-10, SCHED-11, SCHED-12, SCHED-13, OPS-07.

| Tiket | Pekerjaan | Test |
|---|---|---|
| T3.1 | Migration `practice_schedules`, `schedule_exceptions`, `appointment_sessions` (tanpa FK `current_appointment_id`); CRUD jadwal rutin & pengecualian | TC-15, TC-11 (bagian jadwal terpisah per dokter/cabang), TC-50 (bagian jadwal: dokter tanpa asisten) [D-36] |
| T3.2 | Sebelum tiket ini, kerjakan migration bagian T4.1 [D-34]. `GenerateSessions` + command `app:generate-sessions` + jadwal scheduler | TC-15, TC-46 (penerbitan 12 bulan) |
| T3.3 | Sesi manual (jadwal khusus), ubah jam/kuota/status sesi, deteksi tumpang tindih (tabel `appointments` sudah ada sejak sebelum T3.2 [D-34]) | TC-15, TC-16 |
| T3.4 | Migration tabel `notifications` (`php artisan make:notifications-table`) [D-28]; ubah kapasitas < jumlah pendaftar ditolak; perubahan sesi berpendaftar → daftar terdampak + notifikasi `SessionChanged` | TC-16, SCHED-12 |
| T3.5 | Halaman jadwal publik: cabang → dokter → tanggal → sesi + sisa kuota | BOOK-01, NFR-04 (query) |
| T3.6 | Pengaturan `default_session_capacity` (admin) | OPS-07 |

## M4 — Pendaftaran (PRD tahap D)

Requirement: BOOK-01, BOOK-02, BOOK-03, BOOK-04, BOOK-05, BOOK-06, BOOK-07, BOOK-08, BOOK-09, BOOK-10, BOOK-11, BOOK-12, BOOK-13, BOOK-14, BOOK-15, BOOK-16, BOOK-17, BOOK-18, BOOK-19, AUTH-06, AUTH-08, AUTH-09, AUTH-12, AUTH-18 (perubahan identitas oleh petugas, T4.10), AUTH-19, LIVE-01 (notifikasi pendaftaran).

| Tiket | Pekerjaan | Test |
|---|---|---|
| T4.1 | Migration `appointments`, `appointment_events`, FK `current_appointment_id` (**dikerjakan setelah T3.1, sebelum T3.2** [D-34]); `RecordAppointmentEvent`; referensi `BK-YYYYMMDD-NNNN` | — |
| T4.2 | `CreateOnlineAppointment` (pilih pasien dalam akun, semua validasi §5.1 system design) + halaman booking sesuai `design/05-booking-flow.md` (varian pasien) | TC-01 (`Browser/PatientBookingFlowTest.php`, alur; durasi diukur saat UAT), TC-02, TC-03, TC-39, TC-40, TC-46; Concurrency TC-17, TC-18 |
| T4.3 | Persetujuan: daftar pending + pengingat dashboard, approve (nomor antrean), reject (alasan) + notifikasi | TC-41, TC-42 (bagian setujui), TC-50 (bagian persetujuan) [D-36] |
| T4.4 | `CancelUndecidedAppointments` + command terjadwal | TC-42 |
| T4.5 | Walk-in petugas: cari pasien/akun, buat akun sementara, booking tanpa akun, tambah ke akun keluarga, langsung `registered`, sesi alternatif bila penuh; akun sementara memakai `App\Support\TemporaryPassword::VALUE` [D-36]; tampilan `design/05-booking-flow.md` (varian petugas) | TC-08 (lengkap), TC-10, TC-45, TC-54 |
| T4.6 | Pembatalan: tarik pending, batal ≤ cutoff, override petugas + alasan. Tombol batal petugas ada di **halaman baru `staff/appointments/show`** (detail pendaftaran petugas, dibuka dari baris antrean & persetujuan, `design/06` §4) [D-28] | TC-03, TC-19 |
| T4.7 | Reschedule pasien & petugas (booking lama dipertahankan sampai disetujui). Pintu masuk petugas: tombol "Ubah jadwal" di `staff/appointments/show` (dibuat T4.6) [D-35] | TC-20 |
| T4.8 | Tautkan pasien offline ke akun & pindah pasien ke akun lain | TC-52, AUTH-09, AUTH-12, AUTH-19 |
| T4.9 | Dashboard pasien: booking seluruh anggota keluarga + detail booking | BOOK-06, BOOK-19 |
| T4.10 | Halaman `staff/patients/index` (cari) & `staff/patients/show` (tab Ringkasan); petugas mengubah identitas pasien, diaudit log `patients` [D-28, PRD AUTH-18]. **Dikerjakan sebelum T4.8** | AUTH-18 (perubahan oleh petugas tercatat), `Feature/Patients/*` |

> Catatan dependensi [D-29, D-34]: migration T4.1 dikerjakan setelah T3.1, sebelum T3.2; T4.10 sebelum T4.8; tampilan pasien T4.6/T4.7 (tombol di `patient/appointments/show`) setelah T4.9.

## M5 — Antrean & polling (PRD tahap E)

Requirement: QUEUE-01, QUEUE-02, QUEUE-03, QUEUE-04, QUEUE-05, QUEUE-06, QUEUE-07, QUEUE-08, QUEUE-09, QUEUE-10, QUEUE-11, QUEUE-12, LIVE-02, LIVE-03, LIVE-04, LIVE-05, LIVE-06, LIVE-07, REPORT-01 (kartu angka dashboard petugas, T5.7).

| Tiket | Pekerjaan | Test |
|---|---|---|
| T5.1 | Migration `visits` (dipindah dari T6.1 [D-29]); dashboard antrean petugas: check-in, panggil (buat visit), selesai | QUEUE-01, QUEUE-04, QUEUE-10, TC-50 (bagian antrean; `DoctorWithoutAssistantTest` lengkap) [D-36] |
| T5.2 | `MarkLateAppointments` (command tiap menit + evaluasi saat baca) + rekomendasi tidak hadir | TC-24, TC-43 |
| T5.3 | Tandai Tidak Hadir kapan saja, pulihkan, reorder dengan alasan | TC-22, TC-23, TC-44, TC-21 |
| T5.4 | Endpoint `routes/polling.php` + throttle | TC-31 (feature) |
| T5.5 | Hook `usePolling` + komponen nomor dilayani, sisa kuota, indikator "terakhir diperbarui" | TC-21, TC-31 (browser) |
| T5.6 | Notifikasi in-app untuk semua role: lonceng + **panel di tempat** (bukan halaman) berisi 20 terbaru, tandai dibaca satu/semua, badge unread (poll 10 dtk) — `03-system-design.md` §9, `design/04` §8.3 [D-19, DL-53 disetujui D-31] | LIVE-01, LIVE-03; `Feature/Notifications/MarkNotificationReadTest.php`, `Browser/NotificationPanelTest.php`; kerapian panel [D-31]: padding/jarak hanya token spasi `design/02` §7.1, panel menempel rapi di bawah lonceng dan tidak keluar layar, dicek 390/768/1440px |
| T5.7 | Isi penuh `staff/dashboard` (`design/06` §4): kartu angka 4 kolom, "Sesi hari ini", "Dokter & cabang yang Anda tangani" [D-28]; pengingat BOOK-17 sudah dari T4.3 | REPORT-01, §11.2; `Feature/Staff/*` (angka sesuai data, scope praktik) |

## M6 — Klinis (PRD tahap F)

Requirement: MED-01, MED-02, MED-03, MED-04, MED-05, MED-06, MED-07, MED-08, MED-09, MED-10, MED-11, MED-12, ODONTO-01, ODONTO-02, ODONTO-03, ODONTO-04, ODONTO-05, ODONTO-06, ODONTO-07, ODONTO-08, ODONTO-09, FILE-01, FILE-02, FILE-03, FILE-04, FILE-05, FILE-06, FILE-07, FILE-08, ACCESS-10, ACCESS-12.

| Tiket | Pekerjaan | Test |
|---|---|---|
| T6.1 | Migration `medical_records`, `medical_record_visibilities`, `medical_change_requests`, `tooth_conditions`, `odontogram_entries`, `follow_ups`; `ToothConditionSeeder` (`visits` sudah dibuat di T5.1 [D-29]) | — |
| T6.2 | Form catatan medis dokter (field opsional), versi + activitylog | TC-27 |
| T6.3 | Delegasi beri/cabut (termasuk centang `can_manage_visibility` [D-25]; tanggal berakhir `valid_until` wajib [D-38]); edit asisten berdelegasi. Permintaan delegasi oleh asisten dikerjakan di T6.3a | TC-28 |
| T6.3a | Permintaan delegasi oleh asisten [D-32, DL-54]: migration `medical_edit_delegation_requests`; asisten mengajukan (field, cabang assignment aktif, berlaku sampai **wajib** [D-38], `can_manage_visibility`, alasan; field boleh kosong bila hanya meminta izin tampilan, `internal_note` tidak boleh diminta [D-36]); dokter menyetujui apa adanya (delegasi terbentuk) atau menolak dengan catatan; notifikasi `DelegationRequestSubmitted` / `DelegationRequestReviewed`; audit `access`; `staff/delegations/index` dibuka juga untuk asisten — `03-system-design.md` §5.4a | `Feature/Assistants/MedicalEditDelegationRequestTest.php` |
| T6.4 | Request perubahan asisten, review dokter (approve/reject/conflict) | TC-25, TC-26 |
| T6.5 | Odontogram: komponen chart FDI (permanen/susu), dialog kondisi & permukaan, simpan per kunjungan, kondisi terakhir, tampil responsif | TC-48 (bagian simpan & kondisi terakhir), ODONTO-08 |
| T6.6 | Visibilitas field & odontogram untuk pasien (odontogram tersembunyi default, dokter dapat menampilkannya [PRD ODONTO-07]), diatur dokter atau asisten dengan delegasi `can_manage_visibility` [D-25]; asisten tanpa izin: tombol "Minta izin ke dokter" membuka form permintaan T6.3a dengan centang visibilitas [D-36]; Resource pasien vs staf; `Feature/Access/SuperadminMedicalAccessTest.php` [D-28] | TC-30 (bagian Resource), TC-48 (bagian tersembunyi), MED-08, MED-09; `SuperadminMedicalAccessTest` |
| T6.7 | Lampiran medis: upload multi-file, validasi, disk privat, unduh terotorisasi, visibilitas per file | TC-29, TC-30 |
| T6.8 | Tindak lanjut/kontrol + tampil di portal pasien + notifikasi; riwayat versi lewat activitylog `medical-records` [D-28] | MED-07, MED-10 |
| T6.9 | Riwayat kunjungan pasien (portal) & riwayat lintas dokter (dokter) + log baca; tab "Kunjungan" di `staff/patients/show` dan tab tautan "Kunjungan" di `patient/follow-ups/index` (halaman tujuannya baru ada di tiket ini) [D-36] | TC-51, TC-30 (bagian HTTP portal), MED-11 |
| T6.10 | Cetak/ekspor ringkasan kunjungan + odontogram (internal, PDF) lewat tombol sekunder "Cetak PDF" di header `staff/visits/show` [D-36]; setiap cetak dicatat activitylog `medical-records` (`07-security.md` §7) [D-28] | ODONTO-09; audit cetak tercatat |
| T6.11 | MED-12: alert info di `patient/visits/show` menampilkan arahan "minta informasi lengkap ke petugas klinik" — prosedur formal menunggu [TERBUKA OQ-10] | `VisitHistoryPrivacyTest` |

## M7 — OTP WhatsApp (PRD tahap C; dikerjakan setelah M6 [D-36])

Requirement: AUTH-10, AUTH-11, AUTH-14 (reset), OPS-01, OPS-02, OPS-03, OPS-04, OPS-08.

| Tiket | Pekerjaan | Test |
|---|---|---|
| T7.1 | `whatsapp-service/`: package.json (`@whiskeysockets/baileys@7.0.0-rc14` exact, `qrcode`; dev: `typescript`, `@types/node` [D-36]), tsconfig, server 3 endpoint, HMAC, masking, idempotensi | `node --test` signature & routing |
| T7.2 | Migration `otp_challenges`, `whatsapp_delivery_attempts`; `WhatsappServiceClient` | Http::fake |
| T7.3 | Alur lupa password: minta OTP (netral, rate limit, jeda 60 dtk), job kirim + retry, verifikasi, reset dengan token | TC-33, TC-32 |
| T7.4 | Halaman Superadmin status koneksi & QR pairing (gambar QR dibuat service dengan paket `qrcode` [D-36]) | TC-32 |
| T7.5 | Reset password manual [D-24, D-36]: pasien oleh dokter/asisten (menu "Lainnya" `staff/patients/show`, `patients.manage`) dan Superadmin; dokter/asisten hanya oleh Superadmin (`admin/users`); isian wajib "cara verifikasi" + "alasan" tercatat di audit. Migration `manual_password_resets`; kode reset 8 karakter tampil sekali ke yang mereset (diserahkan langsung ke pemilik akun), disimpan SHA-256, 15 menit, sekali pakai, maks 5 salah, kode baru membatalkan kode lama; halaman baru `auth/reset-code` (Nomor HP + kode) → `auth/reset-password`; notifikasi `ManualPasswordResetIssued`. Tanpa config pengunci — `03-system-design.md` §5.6 | TC-34 |
| T7.6 | Perintah `php artisan app:whatsapp-setup` [DL-58]: buat kunci acak 64 hex dan tulis ke `.env` root dan `whatsapp-service/.env` tanpa menampilkan nilainya; layanan WhatsApp tetap dinyalakan manual | Feature command (folder sementara, `.env` asli tidak disentuh) |

## M8 — Laporan, admin, audit (PRD tahap G)

Requirement: REPORT-01, REPORT-02, REPORT-03, REPORT-04, REPORT-05, REPORT-06, REPORT-07, REPORT-08, REPORT-09, REPORT-10, OPS-05, OPS-09, ACCESS-08, ODONTO-02 (pengaturan kondisi).

| Tiket | Pekerjaan | Test |
|---|---|---|
| T8.1 | `BuildOperationalReport` + halaman laporan petugas (filter, periode) | TC-04, TC-35 |
| T8.2 | Ekspor PDF/CSV/XLSX + activitylog | TC-35 |
| T8.3 | Admin: kelola user/role/permission (Admin opsional), kondisi gigi, teks persetujuan berversi | TC-53 |
| T8.4 | Halaman audit log (filter log_name, aktor, waktu) dengan pembatasan isi klinis | OPS-05 |
| T8.5 | **Dihapus (D-26)** — nomor tidak dipakai ulang | — |
| T8.6 | Perbaikan temuan pasca-M8 [DL-59, D-220]: penanda Superadmin utama + aturan aksi pengguna; kalimat aktifkan versi lama teks persetujuan; teks petunjuk kolom alasan; pembersihan audit log terjadwal (365 hari, kecuali log medis) + indeks `activity_log.created_at`; simbol kondisi gigi ≤4; warna kondisi di odontogram; ubah cabang praktik dan status dokter oleh Superadmin [D-222]; tolak pendaftaran ke sesi dokter nonaktif/pasangan terlepas [D-230]; seeder uji jadwal & sesi dekat jam sekarang + minggu penuh (local/testing) [D-233, D-235] | Feature/Vitest/Browser per microtask |

## M9 — QA, UAT, serah terima (PRD tahap H–J)

**UAT bersama klinik (T9.4 pelaksanaan) dijalankan setelah seluruh pekerjaan lain selesai** [D-38]; tidak ada UAT antara.

**Status sisa M9 [D-241]:** T9.1 tahap 1 selesai; temuannya dikerjakan lewat M10/M11 (menggantikan MT-T9.1-02). T9.2 (uji beban), T9.3 (uji keamanan resmi), dan README developer (T9.5) **tidak dikerjakan**; T9.3a diuji langsung oleh user tanpa microtask; T9.4 (UAT) dan manual pengguna (T9.5) **nanti**. Semua microtask sisa M9 berstatus Ditunda (D-241).

Aturan simpan dokumen M9 [D-28]: laporan hasil test (T9.1), laporan performa (T9.2), checklist keamanan (T9.3), checklist tampilan & aksesibilitas (T9.3a), dan manual pengguna (T9.5) disimpan di folder `project_doc/serah-terima/` (nama file bernomor kebab-case [D-02]). Template UAT tetap di `project_doc/uat/` (T9.4).

| Tiket | Pekerjaan | Bukti |
|---|---|---|
| T9.1 | Jalankan seluruh TC-01..TC-54 (TC-37 dihapus, D-26) pada build aktual; perbaiki temuan | Laporan hasil test |
| T9.2 | Load test k6 [D-13]: 50 virtual user membuka jadwal + polling 2 dtk; ukur p95 halaman jadwal (NFR-04, TC-38 `tests/Load/schedule-page.js`), freshness kuota (NFR-06), rekap dashboard (NFR-08). Instal k6 di mesin developer **setelah izin user** saat T9.2 [D-28] [VERIFIKASI cara instal resmi untuk macOS; catat di `02-trd.md` §4 [D-34]] | Laporan performa + kondisi uji [PRD §13] |
| T9.3 | Uji keamanan (IDOR, privasi, OTP, file) sesuai `07-security.md` §11; `IdorTest` (TC-36) dicek mencakup semua route berparameter; TLS (TC-05 bagian transport) dicek manual | Checklist terisi |
| T9.3a | Audit tampilan & aksesibilitas: checklist `design/07` §5 per halaman `design/06`, kontras token, zoom 200%, tiga lebar layar | Checklist terisi |
| T9.4 | Template UAT di `project_doc/uat/`, pelaksanaan bersama klinik | Berita acara |
| T9.5 | README setup lokal (MySQL docker, queue, scheduler, service WA, troubleshooting Baileys), manual pengguna per role | Dokumen |

## M10 — Fase 2: Admin per cabang dan akun (D-241, D-242)

Fase 2 memperbaiki fitur yang seharusnya ada tetapi belum ada, keterbatasan fitur fase sebelumnya, tampilan/UX, dan perbaikan lain [D-241]. M10 berisi paket yang mengubah aturan dasar "siapa boleh apa", karena itu dikerjakan lebih dulu. Susunan ini **menggantikan** susunan M10 di D-239 butir 2. Microtask: `microtask/m10-fase-2.md`.

| Tiket | Pekerjaan | Status pelaksanaan |
|---|---|---|
| T10.0 | Kerapian kode dan penyelarasan dokumen [D-240] | Selesai: MT-T10.0-01, MT-T10.0-02, MT-T10.0-03 selesai; bukti di `08-testing.md` §4 |
| T10.1 | Fondasi Admin per cabang: penelusuran, tabel penghubung Admin–cabang, paket izin role `admin`, aturan lingkup praktik mengenali Admin cabang [D-242 butir 1–2] | Selesai (jalur M10, D-243): MT-T10.1-01 (D-244), MT-T10.1-02, MT-T10.1-03; staging `15e0a22`; bukti di `microtask/jalur/m10-catatan.md` |
| T10.2 | Superadmin menetapkan cabang Admin dari `admin/users` [D-242 butir 1] | Selesai (jalur M10, D-243): MT-T10.2-01, MT-T10.2-02; staging `3cccd28`; uji gabungan dengan T11.4 lulus (Pest 5.308, Concurrency 6, Vitest 1.042) |
| T10.3 | Menu dan halaman kerja harian untuk Admin dalam lingkup cabangnya; halaman klinis tetap tertutup [D-242 butir 2] | Selesai (jalur M10, D-243): MT-T10.3-01, MT-T10.3-02 (termasuk audit kelengkapan menu samping per peran, permintaan user); staging `0108361`; uji gabungan dengan T11.6/T11.7 lulus (Pest 5.349, Concurrency 6, Vitest 1.069) |
| T10.4 | Halaman pengelolaan khusus cabang: cabang (+ audit tambah/ubah cabang, OQ-31), dokter, pengguna, audit log [D-242 butir 3, D-241 butir 1] | Selesai (jalur M10, D-243): MT-T10.4-01 (cabang + audit cabang), MT-T10.4-02 (dokter per cabang), MT-T10.4-03 (pengguna per cabang), MT-T10.4-04 (audit log per cabang, `activity_log_branches`); izin `branches.manage`, `users.manage`, `audit-log.view` kini dalam paket role `admin` (D-244 urutan pemasangan); staging `a387ba0`; keterbatasan: reset/akun sementara berobjek pasien tidak tampil di audit Admin |
| T10.5 | Undangan asisten: pembatalan oleh dokter pemilik, Admin cabang, Superadmin; batas percobaan kode 5/menit [D-241 butir 1, D-238 butir 1] | Selesai (dikerjakan jalur M11, D-249): MT-T10.5-01 (merge 8b84ff6), MT-T10.5-02 bagian 1 (9835a28) dan bagian 2 (930cf67); dokumen T10.5 dituangkan; staging `0c66c16`; temuan: akun ganda Admin+dokter belum bisa membatalkan undangan dokter lain di cabangnya |
| T10.6 | Halaman pertama setelah login untuk Admin dan akun tanpa role [OQ-28, D-241 butir 1] | Selesai (dikerjakan jalur M11, D-247): MT-T10.6-01; staging `d128dc7`; juga memperbaiki test mode pemeliharaan MT-T11.5-01 yang memakai file bersama antar-proses paralel (sumber kegagalan acak) |
| T10.7 | Ganti nomor HP akun nonaktif oleh Superadmin [D-237 butir 2] | Selesai (dikerjakan jalur M11, D-248): MT-T10.7-01, MT-T10.7-02; dokumen T10.7 sudah dituangkan; staging `6357181` |
| T10.8 | Periksa ulang dan selaraskan `project_doc/` setelah M10 | Selesai (jalur M10, D-243): MT-T10.8-01, dokumen T10.1–T10.4 dituangkan; staging `3f799b9`. Dokumen T10.5 dituangkan jalur M11 di akhir MT-T10.5-02 (D-249) |

**Uji gabungan akhir (18 Nov 2026, staging `0c66c16`, F2 penuh oleh orchestrator):** pint, phpstan, build, Pest paralel **5.577/5.577**, Concurrency **6/6**, `npm run check`, `types:check`, Vitest **1.115/1.115**, WhatsApp typecheck + **86/86** — semua exit 0. M10 dan M11 selesai; tersisa T11.8 (menunggu user).

**Eksekusi paralel M10 ∥ M11 [D-243].** M10 dikerjakan worker Orca di worktree `feature#m10` (branch jalur `feature-m10`), M11 di `feature#m11` (branch jalur `feature-m11`), bersamaan.
- Di dalam tiap jalur, microtask tetap berurutan.
- Hanya orchestrator yang menggabungkan branch jalur ke `staging`, per tiket yang selesai.
- Pembagian pemilik file, database per jalur, giliran F2, dan catatan jalur: [`microtask/README.md`](microtask/README.md) §5A dan kepala file microtask masing-masing.
- Dokumen bersama diselaraskan di T10.8/T11.9 secara bergiliran.

## M11 — Fase 2: perbaikan lanjutan (D-241)

Dikerjakan **paralel** dengan M10 oleh worker Orca terpisah (jalur `feature-m11`) [D-243]. **Status 17 Nov 2026: M11 selesai** (T11.1–T11.7, T11.4 lanjutan MT-T11.4-02 [D-246], T11.9; T10.6 juga dikerjakan jalur ini [D-247]); T11.8 (D-250, jalur M10) dan T11.10 (D-251, kedua jalur) ditambahkan 18 Nov 2026 atas keputusan user dan **selesai 18 Nov 2026**. Uji gabungan akhir (staging `68939cc`, F2 penuh oleh orchestrator): pint, phpstan, build, Pest paralel **5.681/5.681**, Concurrency **6/6**, `npm run check`, `types:check`, Vitest **1.135/1.135**, WhatsApp typecheck + test — semua exit 0; Browser `DoctorStatusBranchFlowTest` yang sempat gagal sekali di jalur M10 lulus 5/5 berturut-turut di staging (dugaan beban mesin dua jalur). Susunan ini **menggantikan** susunan M11 di D-239 butir 3. Microtask: `microtask/m11-fase-2-lanjutan.md`.

| Tiket | Pekerjaan | Status pelaksanaan |
|---|---|---|
| T11.1 | Pintasan antrean/detail pendaftaran → halaman kunjungan, detail pendaftaran → halaman pasien [OQ-25] | Selesai (jalur M11, D-243): MT-T11.1-01, MT-T11.1-02; staging `5d9d2d7`; bukti di `microtask/jalur/m11-catatan.md`. Uji HTTP Admin cabang menyusul di uji gabungan setelah M10 |
| T11.2 | Halaman `admin/whatsapp`: ringkasan sehat/bermasalah dan nomor/nama akun pengirim [OQ-29, OPS-02, D-241 butir 2–3] | Selesai (jalur M11, D-243): MT-T11.2-01..03; staging `e5e2d68`; kegagalan OTP 24 jam hanya keterangan (tidak mengubah Sehat/Bermasalah) — menunggu konfirmasi user |
| T11.3 | Lampiran untuk akun pasien sekaligus staf [OQ-30] | Selesai (jalur M11, D-243): MT-T11.3-01; staging `ce097c7` |
| T11.4 | Alert ubah jadwal pada pendaftaran asal yang sudah Dibatalkan/Tidak Hadir [OQ-36] | Selesai (jalur M11, D-243): MT-T11.4-01; staging `6267b73`; OQ-38 diputuskan D-246 → MT-T11.4-02 selesai (catatan "pendaftaran asal sudah berakhir" di daftar persetujuan), staging `fb6bcb8`; uji gabungan dengan T10.3 lulus (Pest 5.367, Concurrency 6, Vitest 1.074) |
| T11.5 | Halaman galat 403/404/500/503 berbahasa Indonesia [OQ-35] | Selesai (jalur M11, D-243): MT-T11.5-01; staging `331127c`; teks 404/500/503 usulan disetujui orchestrator, dilaporkan ke user; halaman 419 bawaan Laravel (Inggris) belum ditangani |
| T11.6 | Tinggi bawaan tombol dan kolom isian 44px di ponsel [D-238 butir 3] | Selesai (jalur M11, D-243): MT-T11.6-01 (Button default + icon [D-245], Input, Select); staging `f71a183`; uji gabungan lulus (Pest 5.329, Concurrency 6, Vitest 1.055) |
| T11.7 | Hapus file sisa starter kit yang tidak dipakai [OQ-33 b] | Selesai (jalur M11, D-243): MT-T11.7-01, 8 file dihapus dengan bukti grep (termasuk jalur M10); paket npm @radix-ui/react-collapsible dan @radix-ui/react-navigation-menu mungkin tak terpakai (tidak diubah) [dicopot D-251 butir 5, MT-T11.10-03]; staging `8d952c9` |
| T11.8 | Audit log untuk dokter dan asisten [D-238 butir 2, D-250]; dikerjakan di jalur M10 karena memakai file audit log jalur itu [D-243] | Selesai (jalur M10, D-250): MT-T11.8-01 (lingkup berbasis role, tabel `activity_log_practices`, gagal-tertutup), MT-T11.8-02 (menu dan kalimat lingkup), MT-T11.8-03 (dokumen); staging `d50dd87`, dokumen `ad03668` |
| T11.9 | Periksa ulang dan selaraskan `project_doc/` setelah M11 | Selesai (jalur M11, D-243): MT-T11.9-01, 10 dokumen bersama diselaraskan; staging `ecd2ade` |
| T11.10 | Tujuh temuan kecil fase 2: batal undangan akun Admin+dokter, halaman 419 Indonesia, `APP_NAME`, toggle 44/40, hapus 2 paket npm tak terpakai, riwayat Admin untuk reset/akun sementara pasien, rapikan `CONTROL_SIZE` [D-251] | Selesai (D-251): jalur M11 MT-T11.10-01 (staging `63fb842`), -02 (`36faea2`), -03 (`9787f4e`), -05 (`84dd58b`, 148 pemakaian redundan dihapus, 1 dipertahankan), -06 dokumen (`327b7b7`); jalur M10 MT-T11.10-04 (`68939cc`) |

**Menunggu pembahasan dengan user (belum menjadi tiket):** usulan perbaikan tampilan/UX berikutnya dan rancangan ulang odontogram (OQ-26, ditunda D-241 butir 4).

---

## M12 — Fase 3: eksperimen masuk `staging`, tabel/paginasi, UI kit, menu (D-252..D-256)

Dikerjakan **paralel** oleh beberapa worker Orca di worktree terpisah; aturan jalur mengikuti D-243 (branch jalur dari `staging`, branch microtask dari branch jalur, hanya orchestrator yang menggabungkan ke `staging`). Perintah user 22 Nov 2026. Rencana lengkap, kepemilikan berkas per jalur, dan microtask: [`microtask/m12-fase-3.md`](microtask/m12-fase-3.md). **Status 22 Nov 2026: semua tiket kode M12 (T12.1–T12.7c) selesai dan masuk `staging` (`3556f21`); dokumen desain dan sistem diselaraskan (T12.8a, T12.8b); T12.8c/d (`design/03`, perapian) selesai (`e5112e1`). F2 penuh akhir di `staging` `3556f21`: Pest 5.875/5.875, Concurrency 7/7, Vitest 1.390/1.390, pint, phpstan, build, check, types hijau. **M12 selesai**; tiga worktree eksperimen dihentikan setelah arsip diverifikasi (`handoff/arsip-eksperimen/`, tidak ter-track); `main` belum disentuh dan tidak ada push.** Tiga branch eksperimen tidak di-merge: isinya dibawa ulang secara bersih (bukan salin mentah) dan worktree-nya baru dihentikan setelah arsip (`handoff/arsip-eksperimen/`) terverifikasi.

| Tiket | Pekerjaan | Status pelaksanaan |
|---|---|---|
| T12.1 | Tema UI eksperimen dibawa ke `staging` bersih (token tertata, layout, sidebar, top bar, button, breadcrumb, tab) dan komponen kit dipakai semestinya (Card, Label, Button ikon, tanpa warna mentah) pada berkas milik jalur A [D-252] | Selesai (jalur A, D-243): MT-T12.1-01..04 + penyesuaian test ukuran (D-257); staging `dd3e596`; catatan `jalur/m12-a-catatan.md` |
| T12.2 | Backend odontogram/periodontal: 2 tabel, 3 enum, 2 endpoint, tanpa hard delete, tanpa N+1 [D-253] | Selesai (jalur B): MT-T12.2-01..04 + perapian route; staging `ba94289`; catatan `jalur/m12-b-catatan.md` |
| T12.3 | Komponen bersama `ui/table`, `ui/pagination`, kolom cari, "Tampilkan selengkapnya" [D-255] | Selesai (jalur D): MT-T12.3-01..03 (MT-03 menjadi konstanta `ListPagination`); staging `ba27a92`; catatan `jalur/m12-d-catatan.md` |
| T12.4a | Usulan pengurangan menu per peran (dokumen saja, tanpa kode) [D-256] | Selesai (jalur C): `microtask/jalur/m12-usulan-menu.md`; staging `d67d490`; user memilih Opsi 2 dengan menu bersarang (D-259) |
| T12.4b | Menu bersarang sesuai Opsi 2 dan halaman Pengaturan akun pasien berkerangka pasien [D-259, D-260] — pohon menu sudah dikonfirmasi user (D-262); dikerjakan setelah gelombang odontogram dan tabel selesai | Selesai (jalur H): menu bersarang D-262, avatar pasien ponsel D-264, kerangka pasien `settings/*` D-260; staging `3556f21`; catatan `jalur/m12-h-catatan.md` |
| T12.5 | Odontogram — gambar/geometri: pecah file besar, token menggantikan hex, konstanta bernama, tanpa penanda eksperimen [D-252, D-253] | Selesai (jalur E1): MT-T12.5-01 (desain), -02a (kerangka, staging `ff4d2c5`), -02/-03 (pecah, token, konstanta; staging `799dd20`); catatan `jalur/m12-e1-catatan.md` |
| T12.6 | Odontogram — interaksi: panel/inspector/detail/probing dipecah, hapus 4 file mati, test dinamai berdasarkan perilaku, 10 test Browser ditulis ulang [D-253, D-254] | Selesai (jalur E2): MT-T12.6-01..03; staging `0ed7dcf`; catatan `jalur/m12-e2-catatan.md`; ukuran tombol gigi D-263 |
| T12.7a | Tabel berpaginasi + cari: `staff/patients` (tabel langsung), tab pasien, riwayat dan kontrol pasien [D-255] | Selesai (jalur F1): MT-T12.7a-01, -02; staging `807e6f3`; catatan `jalur/m12-f1-catatan.md` |
| T12.7b | Tabel berpaginasi + cari: halaman admin dan operasional; migrasi 3 komponen paginasi lama [D-255] | Selesai (jalur F2a admin, staging `2fe80b6`; jalur F2b operasional, staging `e9d04c7`, data uji `da4070d`); catatan `jalur/m12-f2a-catatan.md`, `m12-f2b-catatan.md` |
| T12.7c | Seragamkan pencarian daftar (pembuat pola `LIKE`, kelas request `q`, batas panjang kolom cari) — hilangkan duplikasi, tanpa mengubah perilaku [D-255; tambahan orchestrator 22 Nov 2026 setelah audit duplikasi] | Selesai (jalur G): MT-T12.7c-01; staging `4c2f632`; catatan `jalur/m12-g-catatan.md` |
| T12.8 | Selaraskan seluruh `project_doc/` dan `DESIGN.md` setelah M12, dipecah: T12.8a dokumen desain (jalur I, staging `939bffd`), T12.8b dokumen sistem/backend/test (jalur J, staging `e733365`), T12.8c `design/03` menu/bottom nav/top bar (jalur K) | Selesai: T12.8a (jalur I, `939bffd`), T12.8b (jalur J, `e733365`), T12.8c dan T12.8d (jalur K, `d7cac93`, `e5112e1`); butir `[TERBUKA]` dicatat sebagai OQ-40..OQ-47 |

## M13 — Fase 4: Data Table TanStack untuk delapan daftar + cabut walk-in dari dokter (D-265..D-275)

Dikerjakan **paralel** oleh beberapa worker Orca di worktree terpisah (D-243). Perintah user 23 Nov 2026. Rencana, kepemilikan berkas, dan microtask: [`microtask/m13-fase-4.md`](microtask/m13-fase-4.md). **Status 23 Nov 2026: Wave 0 (dokumen keputusan dan spec) selesai; Wave 1 (T13.1, T13.2) selesai dan masuk `staging` (`6f2f8f2`); Wave 2 (T13.3–T13.6) selesai dan masuk `staging` (`a0b6ab9`); Wave 3 (T13.7 integrasi test bersama dan dokumen) selesai (`9c79a6d`). F2 penuh akhir di `staging` `9c79a6d` (worktree bersih): Pest paralel 6.060/6.061 (satu kegagalan tidak stabil `DoctorStatusBranchFlowTest`, lulus 11/11 tiga kali diulang), Concurrency 7/7, Vitest 1.577/1.577 (206 berkas), pint, phpstan 0 galat, check 0 galat (2 peringatan lama `whatsapp-service`), types bersih. **M13 (T13.1–T13.7) selesai** di `9c79a6d`; **T13.8–T13.11 selesai kemudian** (jalur H–L, D-271..D-275; `staging` terakhir `d37ed82`); `main` belum disentuh dan tidak ada push.** F2 `staging` setelah Wave 1: Pest paralel 5.937 (131 gagal hanya karena server Vite `npm run dev` pengguna menyala di folder utama; 19 berkas itu lulus semua di worktree bersih), Concurrency 7/7, Vitest hijau, pint, phpstan, check, types, build hijau. `main` tidak disentuh dan tidak ada push.

**Catatan status 30 November 2026 — integrasi Data Table + ready-to-staging (D-285..D-303), sudah di `staging` (`bbb394a`):** `ready-to-staging` (D-278..D-284) dan `experimental/datatable-shadcn` (semua tabel daftar menjadi Data Table, bar atas, pemilih tanggal, paginasi bernomor; D-285..D-295) digabung di branch integrasi `chore/integrasi-staging-datatable` (dari `staging` `d37ed82`, dua commit merge tanpa konflik) dan dikerjakan di sana; keputusan tambahan D-296..D-299 dicatat 30 Nov 2026. Dokumen diselaraskan lebih dulu, lalu test lama yang harapannya diganti keputusan itu (Pest Unit/Feature, Vitest + `tsc`, Pest Browser; [D-36], `08-testing.md` §3b). Pekerjaan ini bukan tiket baru dan tidak menambah microtask; catatan kerjanya: [`microtask/jalur/integrasi-dt-catatan.md`](microtask/jalur/integrasi-dt-catatan.md). Garis awal F2 di branch integrasi sebelum test diselaraskan: Pest 135 merah, Vitest 121 gagal, `tsc` 54 galat (semuanya test); pint, phpstan, build, dan Concurrency hijau. Keputusan selama integrasi bertambah D-300..D-302 (teks kolom cari 16px, tab bawaan tidak ditulis ke URL, filter Laporan selebar penuh di ponsel) dan D-303 (saran tinjauan yang dipilih user). F2 penuh akhir di branch integrasi `c9e0056` (worktree bersih): pint, phpstan, `npm run check`, `types:check` 0 galat; Vitest 227 berkas/1.851 test; Pest paralel Unit+Feature+Browser 6.163 lulus; Concurrency 9/9; build OK; `DoctorStatusBranchFlowTest` 3× serial hijau; cek tampilan 390/768/1440 tanpa temuan. **Masuk `staging` 30 Nov 2026 lewat merge `--no-ff` `bbb394a`;** `main` belum disentuh dan tidak ada push.

**Catatan status 3 Desember 2026 — integrasi pre-staging (D-380..D-389), di `pre-staging`; `staging` menunggu izin user:** tiga branch fitur digabung ke branch tetap `pre-staging` [D-380] (dibuat dari `staging` 452a856) lewat merge `--no-ff` berurutan dengan gerbang per langkah: (1) datatable (`experimental/delegasi-tab`, D-304..D-305 dan D-330..D-334; merge `99ff7d8`), (2) profil pasien dua kolom (`experimental/profil-pasien-dua-kolom`, D-340..D-344; merge `9051422`), (3) kalender asisten v2 (`experimental/kalender-asisten-v2`, D-306..D-329 dan D-360..D-379; merge `cefd9af`, ditambah penyesuaian pemilih Posisi `6ddc7b4`). Ketiganya tidak menimbulkan konflik kode; konflik hanya di berkas dokumen (profil: tiga berkas; kalender: tujuh berkas) dan diselesaikan per hunk di langkah merge. Pekerjaan ini bukan tiket baru dan tidak menambah milestone maupun microtask. **Perapian gelombang 1 (D-382..D-389), tanpa mengubah perilaku:** props kalender yang tidak dipakai dihapus dan kontrak 03 §2.2 diperbarui lebih dulu (D-382); enam komponen kalender dipecah (D-383); logika "sesi sejak awal hari ini per zona cabang" disatukan di `AppointmentSession` (D-384); test Browser lebar `FormSheetLongSelectTest` mengikuti pola K1 dan asersi kelas yang tertulis di 08 sah sebagai pengecualian 06 §E (D-385); dua alamat JSON kalender masuk matriks `IdorTest` (D-386); pengecualian Select membungkus punya tiga pemakai dan satu konstanta (D-387); komentar yang kini salah diperbaiki (D-388); pelanggaran aturan tertulis lain dirapikan, dan dokumen diselaraskan (D-389). Paket `@dnd-kit/sortable` dan `@dnd-kit/utilities` disahkan user [D-381]. Merge gelombang 1 ke branch kerja integrasi: `c6a626e`, `58813ca`, `65a4c03`, `9891532`. Gerbang G1 di `9891532`: `npm run build`, `npm run types:check`, `npm run check`, pint, dan phpstan exit 0 (Pest dan Vitest tidak dijalankan di langkah G1). Saran peninjau yang belum dikerjakan: OQ-110. **Status:** di `pre-staging`; penggabungan ke `staging` menunggu izin user, dan `main` hanya atas izin user [D-380]. `pre-staging` memuat tiga fitur, perapian gelombang 1 (merge `c6a626e`, `58813ca`, `65a4c03`, `9891532`), dan dokumen gelombang 2.

| Tiket | Pekerjaan | Status pelaksanaan |
|---|---|---|
| T13.1 | Fondasi Data Table: paket `@tanstack/react-table`, `components/data-table/*` (urut kolom di server, cari, paginasi, pilih baris), `ListSort` backend, dokumen [D-265] | Selesai (jalur A, staging `6f2f8f2`): `components/data-table/*`, `app/Support/ListSort.php`, 67 test Vitest + 21 Pest; catatan `jalur/m13-a-catatan.md` |
| T13.2 | Cabut walk-in dan ubah jadwal dari peran dokter: gerbang peran, menu, tombol, test, PRD §5.2/Q60 [D-266, D-267] | Selesai (jalur B, staging `5efcf81`): `User::isClinicalOnlyDoctor`, gerbang `viewWalkIn`/`rescheduleForStaff`, `auth.user.can_walk_in`, route accounts tetap terbuka [D-268]; catatan `jalur/m13-b-catatan.md` |
| T13.3 | `staff/queue` dan `staff/approvals` ke Data Table [D-265] | Selesai (jalur C, staging `fcfdf37`/`91d7f91`): antrean (ruang tetap saat polling, `QueuePollingTest` tetap ukuran asli [D-270]) dan persetujuan (urut Pasien/Sesi/Diajukan, `is_priority` tetap pertama), `RowOpenButton` `md:h-auto`; catatan `jalur/m13-c-catatan.md` |
| T13.4 | `staff/patients` dan `staff/change-requests` ke Data Table [D-265] | Selesai (jalur D, staging `54e95de`, `62f6493`): pasien (urut `name` saja; Kunjungan terakhir tidak dapat diurutkan [D-128/D-132]; nomor HP satu baris [D-270]) dan permintaan perubahan; catatan `jalur/m13-d-catatan.md` |
| T13.5 | `staff/sessions`, `staff/assistants`, `staff/delegations` ke Data Table [D-265] | Selesai (jalur E, staging `5655f1f`): sesi, asisten + undangan (dua kumpulan kunci query), delegasi (empat kumpulan); catatan `jalur/m13-e-catatan.md` |
| T13.6 | `admin/audit-log` ke Data Table; bentuk data menjadi `Paginated<T>` [D-265, D-267] | Selesai (jalur F, staging `21b5966`): audit log `Paginated<T>` + Data Table (urut `time`/`causer`), filter mempertahankan urutan; catatan `jalur/m13-f-catatan.md` |
| T13.7 | Integrasi: test bersama, hapus kode tabel lama yang tak terpakai, selaraskan seluruh `project_doc/` [D-265..D-267] | Selesai (jalur G, staging `9c79a6d`): penjaga `data-table-adoption.test.tsx`, test ukuran walk-in memakai asisten, tidak ada kode lama yang terbukti tak terpakai, dokumen diselaraskan; catatan `jalur/m13-g-catatan.md` |
| T13.8 | Aksi massal kotak centang: "Setujui yang dipilih" (Persetujuan) dan "Tandai tidak hadir" (Antrean) dengan konfirmasi dan ringkasan hasil; kotak centang disembunyikan di halaman tanpa aksi [D-271] | Selesai (jalur H, staging `0d554d4`): endpoint `approve-selected`/`no-show-selected` memakai Action satu-satu, bilah aksi + dialog konfirmasi, hasil lewat toast, `select.ids`/`clear` pada `useDataTable`; urutan proses `created_at` lalu `id` [D-272]; catatan `jalur/m13-h-catatan.md` |
| T13.9 | Target sentuh: area klik tautan nama baris ≥44px di ponsel; test ukuran dikecualikan ≥768px dan kasus diberi data baris [D-271 (5)] | Selesai (jalur I, staging `e51807f`; `fa86ae4` = catatan F2 jalur I di dalamnya): kotak pilih disembunyikan di tujuh halaman, tautan nama pasien 44px ponsel / 24px mulai md, `ControlSizeCleanupTest` diberi data baris; catatan `jalur/m13-i-catatan.md` |
| T13.10 | Tabel bergaris dan keadaan kosong tetap berbentuk tabel untuk semua tabel: gaya di `ui/table` (bingkai, judul berlatar halus, garis antar baris), `DataTable` menampilkan judul + baris pesan saat kosong + paginasi tetap, halaman `ui/table` lain disesuaikan [D-273] | Selesai: tahap 1 (jalur K1, staging `6d7bce7`) `ui/table` berbingkai + `--table-border` [D-275], `TableEmpty`, delapan Data Table dengan keadaan kosong tetap berbentuk tabel, paginasi di luar batas; tahap 2 (jalur K2, staging `b5af2cd`) delapan tabel `ui/table` lain; catatan `jalur/m13-k-catatan.md`, `jalur/m13-l-catatan.md` |
| T13.11 | `NearNowScheduleSeeder` juga membuat pendaftaran dan kunjungan uji untuk setiap dokter aktif [D-274] | Selesai (jalur J, staging `22f1784`): `NearNowScheduleSeeder` membuat 16 pasien uji, 12 pendaftaran hari ini (7 status), 4 kunjungan riwayat per dokter lewat Action asli, aman dijalankan ulang; catatan `jalur/m13-j-catatan.md` |

---

## Lampiran — Cakupan requirement PRD §6

Semua ID berikut harus muncul di salah satu milestone di atas. Bila menambah requirement baru di PRD, tambahkan juga di sini.

| Kelompok | ID | Milestone |
|---|---|---|
| AUTH | AUTH-01..AUTH-07, AUTH-13, AUTH-15..AUTH-18 | M1 (AUTH-18 oleh petugas di M4 T4.10) |
| AUTH | AUTH-08, AUTH-09, AUTH-12, AUTH-19 | M4 |
| AUTH | AUTH-10, AUTH-11 | M7 |
| AUTH | AUTH-14 | M1 (ubah HP, T1.8), M7 (reset, T7.3/T7.5) |
| ACCESS | ACCESS-01, ACCESS-02 | M1 |
| ACCESS | ACCESS-03..ACCESS-09, ACCESS-11 | M2 (ACCESS-08 sebagian di M8) |
| ACCESS | ACCESS-10, ACCESS-12 | M2 (model), M6 |
| SCHED | SCHED-01, SCHED-02, SCHED-14 | M2 |
| SCHED | SCHED-03..SCHED-13 | M3 |
| BOOK | BOOK-01..BOOK-19 | M4 (BOOK-01 juga M3) |
| QUEUE | QUEUE-01..QUEUE-12 | M5 |
| MED | MED-01..MED-12 | M6 |
| ODONTO | ODONTO-01..ODONTO-09 | M6 (ODONTO-02 pengaturan di M8) |
| FILE | FILE-01..FILE-08 | M6 |
| REPORT | REPORT-01..REPORT-10 | M8 |
| LIVE | LIVE-01..LIVE-07 | M4–M5 |
| OPS | OPS-01..OPS-04, OPS-08 | M7 |
| OPS | OPS-05, OPS-09 | M8 (OPS-09 model di M1); OPS-06 dihapus (D-26) |
| OPS | OPS-07 | M3 |

## Lampiran — Cakupan kebutuhan nonfungsional PRD §13

| NFR | Ditutup oleh |
|---|---|
| NFR-01 Responsif | T0.9 + `ResponsiveLayoutTest` diperluas di tiap halaman utama [D-36]; T9.3a |
| NFR-02 Registrasi/login ≤ 4 menit | UAT T9.4 (task-based) |
| NFR-03 Booking ≤ 4 menit | TC-01 alur di T4.2; durasi di UAT T9.4 |
| NFR-04 Halaman jadwal ≤ 3 detik | T3.5 (query), T9.2 (k6, TC-38) |
| NFR-05 Konsistensi kuota | TC-17, TC-18 (T4.2, Concurrency) |
| NFR-06 Freshness sisa kuota | T5.5, T9.2 |
| NFR-07 Refresh parsial | T5.4, T5.5 (TC-31) |
| NFR-08 Dashboard ≤ 5 detik | T9.2 |
| NFR-09 Efisiensi rekap | Pengamatan saat pilot/UAT T9.4 |
| NFR-10 Keamanan transport | TC-05 bagian TLS, dicek manual di T9.3/deployment |
| NFR-11 Password | TC-05 (T1.5), TC-08/TC-09 (T1.7, T4.5), T1.6 rate limit |
| NFR-12 Otorisasi | TC-11, TC-36 (T2.3 → T9.3), TC-30 (T6.6/T6.7) |
| NFR-13 Lampiran medis | TC-29, TC-30 (T6.7) |
| NFR-14 Keandalan | T5.5 (polling galat), T7.3 (retry/klasifikasi), TC-32 |
| NFR-15 Keutuhan audit | Audit per tiket (T1.6, T2.6, T4.x, T5.3, T6.x, T7.5, T8.2), dicek di T8.4 |
| NFR-16 | Dihapus (D-26) |
| NFR-17 Privasi | TC-30 (T6.6), `VisitHistoryPrivacyTest` (T6.11) |
| NFR-18 Penggunaan data | T2.8 (`DemoDataSeeder` hanya local/testing **[diperluas D-394: local/testing/staging; production tidak]**) |
