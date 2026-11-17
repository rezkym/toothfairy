# M11 — Fase 2: perbaikan lanjutan (microtask)

Sumber: keputusan user D-241 (17 Nov 2026), yang **menggantikan** susunan M11 di D-239 butir 3; D-238; D-239 (OQ-35, OQ-36). Aturan umum dan format: [`README.md`](README.md). M11 dikerjakan **paralel** dengan M10 ([`m10-fase-2.md`](m10-fase-2.md)) oleh worker terpisah [D-243]; tidak ada microtask M11 yang menunggu hasil M10.

Catatan milestone:

- M11 hanya berisi pekerjaan yang sudah disetujui user (D-241 butir 2, 3, 6). Tidak ada fitur di luar keputusan tercatat.
- **T11.8 — audit log untuk dokter dan asisten** (D-238 butir 2):
  - tetap bernomor T11.8, tetapi **dikerjakan di jalur M10 setelah MT-T10.4-04** karena memakai file audit log milik jalur M10 [D-243]; microtask-nya belum ditulis;
  - izin, cakupan data, dan tampilannya diputuskan bersama user lebih dulu;
  - aturan isi klinis D-218 tetap berlaku.
- Status sekarang tiap butir:
  - **OQ-29:** pasien tidak diberi tahu bila OTP gagal terkirim (D-241 butir 3). Yang dikerjakan adalah kejelasan status di halaman WhatsApp (T11.2).
  - **Pemeriksaan tampilan & aksesibilitas (T9.3a):** diuji langsung oleh user, tidak dibuat microtask.

## Eksekusi paralel — jalur M11 [D-243]

- **Tempat kerja:** worktree Orca `feature#m11` (`/Users/rezky/orca/workspaces/toothfairy/feature-m11`), branch jalur `feature-m11`. Jalur M10 dikerjakan bersamaan oleh worker lain.
- **Branch microtask:** dibuat dari `feature-m11` (bukan dari `staging`), nama format `06-code-style.md` §F5, lalu merge `--no-ff` ke `feature-m11`. Di awal microtask, bila `staging` punya commit baru: `git merge --no-ff staging` ke branch jalur (tanpa rebase); konflik dilaporkan ke orchestrator. **Hanya orchestrator** yang menggabungkan ke `staging`. Push dan merge ke `main` dilarang.
- **File milik jalur ini:** `QueueAppointmentResource`, `StaffAppointmentDetailResource`, `PatientAppointmentDetailResource`, `StaffQueueData`; `queue-table.tsx`, `components/appointments/staff-appointment-*`; `whatsapp-service/**`, `WhatsappServiceClient`, `WhatsappConnectionController`, `whatsapp-status-card.tsx`, `pages/admin/whatsapp.tsx`; `MedicalFilePolicy`; `bootstrap/app.php` dan halaman galat; `ui/button.tsx`, `ui/input.tsx`; 8 file sisa template (MT-T11.7-01).
- **File milik jalur M10 (dilarang diubah tanpa izin orchestrator):** model `User`/`Branch`/`DoctorBranch`, migration, seeder, factory; semua Policy kecuali `MedicalFilePolicy`; `routes/*.php`; `app/Providers/*`; `HandleInertiaRequests.php`; `app-sidebar.tsx`; `lang/id/audit-log.php`, `AuditLogResource`; area `admin/users`, `admin/branches`, `admin/doctors`, `admin/audit-log`, `staff/assistants`; `Staff/DashboardController`, `pages/dashboard.tsx`; `tests/Feature/Access/IdorTest.php`.
- **Tambahan milik jalur M10 [D-244 butir 7]:** `UserResource`, `DoctorResource`, `BranchResource`, `Staff/PatientController`, `pages/staff/patients/show.tsx`, `types/auth.ts`, `StaffDashboardData`, `config/activitylog.php`, `lang/id/{users,branches,doctors,assistants}.php`, `app/Http/Requests/Admin/*`, `app/Actions/Admin/*`, `app/Http/Controllers/Admin/*`, `tests/Feature/Admin/*` (kecuali file WhatsApp milik jalur ini). T11.3 hanya mengubah `MedicalFilePolicy`; `VisitPolicy` milik M10 → tanya dulu.
- **Dokumen:** `10-decision-log.md`, `09-implementation-plan.md`, `microtask/README.md` hanya diubah orchestrator (usulan lewat `ask`). Dokumen bersama (`03`, `05`, `07`, `08`, `11`, `design/*`, `DESIGN.md`) tidak diubah selama microtask; bukti F2, test lama yang harapannya berubah ("lama → baru" + dasar D-xx), dan kebutuhan perubahan dokumen dicatat di [`jalur/m11-catatan.md`](jalur/m11-catatan.md).
- **File di luar kedua daftar:** tanya orchestrator dulu. Test baru sebaiknya file baru.
- **Database jalur:** development `toothfairy_poli_gigi_wt_m11`, test `toothfairy_poli_gigi_wt_m11_testing`.
- **Perintah test jalur** (ganti perintah Pest §F2):
  ```bash
  sed 's/toothfairy_poli_gigi_testing"/toothfairy_poli_gigi_wt_m11_testing"/g' phpunit.xml > phpunit.lane.xml   # selalu buat ulang dulu
  php artisan test -c phpunit.lane.xml tests/Feature/...                  # test kecil TDD, kapan saja
  # F2 Pest penuh: bergiliran dengan jalur lain
  until mkdir /tmp/toothfairy-f2.lock 2>/dev/null; do sleep 20; done; echo "m11 $(date)" > /tmp/toothfairy-f2.lock/owner
  php artisan test -c phpunit.lane.xml --parallel --testsuite=Unit,Feature,Browser
  php artisan test --testsuite=Concurrency      # phpunit.xml asli, DB bersama (D-110)
  rm -f /tmp/toothfairy-f2.lock/owner && rmdir /tmp/toothfairy-f2.lock   # lepas kunci, juga bila test gagal
  ```
  Pemeriksaan F2 lain (`pint`, `phpstan`, `npm run check`, `types:check`, `npm run test`, service WhatsApp) tidak perlu kunci.
- **Port lokal:** aplikasi 8011, Vite 5184. Sesi WhatsApp klinik (`whatsapp-service/storage/`) tidak boleh disalin ke worktree.

**Status pelaksanaan:** **MT-T11.1-01 s.d. MT-T11.7-01 (T11.1–T11.7) selesai** dan digabung ke `feature-m11` (ditinjau dan digabung ke `staging` per tiket oleh orchestrator); **MT-T10.6-01 (halaman pertama setelah login) selesai di jalur ini atas D-247** (bagian khusus di `jalur/m11-catatan.md`; baris tiketnya tetap di [`m10-fase-2.md`](m10-fase-2.md)); **MT-T11.4-02** (catatan persetujuan, D-246) ditambahkan setelah penyusunan awal. **MT-T11.9-01 (penyelarasan dokumen) selesai** oleh worker jalur M11 (commit `docs(...)` pada branch `docs/t11-9-01-selaraskan-dokumen-m11`), menunggu tinjau. T11.8 (audit log dokter/asisten) tetap dikerjakan di jalur M10 setelah MT-T10.4-04. Catatan bukti per microtask: [`jalur/m11-catatan.md`](jalur/m11-catatan.md); entri bukti merah→hijau: [`../08-testing.md`](../08-testing.md) §4 "Jalur M11".

## Menunggu pembahasan dengan user

Butir berikut belum menjadi tiket. Isinya baru ditulis menjadi microtask setelah diputuskan user (D-241 butir 7).

| Topik | Keterangan |
|---|---|
| Audit log untuk dokter dan asisten (T11.8) | Rincian izin, cakupan data, tampilan |
| Perbaikan tampilan/UX lanjutan | Akan dibahas user |
| Rancangan ulang odontogram | OQ-26, ditunda D-241 butir 4; termasuk tindakan per gigi (ODONTO-05) |

---

### MT-T11.1-01 — Backend: data pintasan ke halaman kunjungan dan halaman pasien

- **Tiket induk:** T11.1
- **Requirement / TC:** OQ-25, D-241 butir 2; D-147, D-191
- **Baca dulu:** D-241; `app/Policies/VisitPolicy.php` (`view`); `app/Actions/Queue/StartAppointmentService.php` (kunjungan dibuat saat pasien dipanggil); [`03-system-design.md`](../03-system-design.md) §2.2 kontrak antrean dan `staff/appointments/show`
- **Pekerjaan:**
  1. Test lebih dulu:
     - `QueueAppointmentResource` dan `StaffAppointmentDetailResource` mengirim data tautan kunjungan **hanya bila** kunjungan sudah ada dan `VisitPolicy::view` mengizinkan pengguna itu.
     - Untuk Admin dan Superadmin, data tautan itu tidak ada karena tidak punya akses klinis.
     - `StaffAppointmentDetailResource` mengirim data tautan ke halaman pasien hanya bila `PatientPolicy::viewForStaff` mengizinkan.
     - Tidak ada data pasien tambahan di luar yang sudah dikirim.
     - Tanpa query berulang per baris (eager load).
  2. Implementasi di kedua Resource dan pemuatan data di controller/support terkait.
- **File boleh diubah/dibuat:** `app/Http/Resources/QueueAppointmentResource.php`, `app/Http/Resources/StaffAppointmentDetailResource.php`, `app/Support/StaffQueueData.php` dan controller terkait, test Feature antrean/detail pendaftaran, `03-system-design.md` §2.2 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m11-catatan.md`](jalur/m11-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** — (jalur M11 mulai paralel dengan M10, D-243)
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau.**
- **Blokir:** Selesai (merge `9139a91` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.1-02 — Tampilan: "Buka pemeriksaan" dan tautan pasien

- **Tiket induk:** T11.1
- **Requirement / TC:** OQ-25
- **Baca dulu:** [`design/06-screens.md`](../design/06-screens.md) baris `staff/queue/show` dan `staff/appointments/show`; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md)
- **Pekerjaan:**
  1. Test lebih dulu: Vitest `queue-table` dan komponen detail pendaftaran; Browser alur dokter dari antrean ke halaman kunjungan.
  2. Menu baris `queue-table.tsx`: item "Buka pemeriksaan" ke `staff.visits.show` bila datanya ada.
  3. Halaman `staff/appointments/show`:
     - tombol/tautan "Buka pemeriksaan" bila ada;
     - nama pasien menjadi tautan ke halaman pasien bila diizinkan.
  4. Perbarui `design/06-screens.md` (teks persis).
- **File boleh diubah/dibuat:** `resources/js/components/queue/queue-table.tsx`, komponen `resources/js/components/appointments/staff-appointment-*`, test Vitest/Browser terkait, `design/06-screens.md` — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m11-catatan.md`](jalur/m11-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T11.1-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Selesai (merge `1d36573` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.2-01 — whatsapp-service: identitas akun pengirim di health

- **Tiket induk:** T11.2
- **Requirement / TC:** OPS-02, OPS-04; D-202, D-241 butir 2
- **Baca dulu:** D-196, D-202, D-241; [`03-system-design.md`](../03-system-design.md) §8; `whatsapp-service/src/whatsapp-connection.ts`, `server.ts`
- **Pekerjaan:**
  1. Test lebih dulu (`node:test`, socket palsu):
     - saat tersambung, koneksi menyimpan identitas akun dari Baileys (nomor dari JID tanpa sufiks perangkat/domain, dan nama bila ada);
     - identitas dikosongkan saat terputus, perlu pairing, atau reset pairing;
     - `GET /internal/health` mengembalikan `{connection, account}`, dengan `account` = `{phone, name}` atau `null` bila tidak tersambung;
     - HMAC tetap wajib;
     - JID dan nomor tidak pernah ditulis ke log.
  2. Implementasi di wrapper socket dan koneksi. Perbarui kontrak `03-system-design.md` §8.
- **File boleh diubah/dibuat:** `whatsapp-service/src/*.ts` terkait, `whatsapp-service/test/*.test.ts` terkait, `03-system-design.md` §8 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m11-catatan.md`](jalur/m11-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T11.1-02
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau, termasuk `npm --prefix whatsapp-service run typecheck` dan `npm --prefix whatsapp-service test`.**
- **Blokir:** Selesai (merge `006345f` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.2-02 — Laravel: ringkasan sehat/bermasalah dan akun pengirim

- **Tiket induk:** T11.2
- **Requirement / TC:** OPS-02, OPS-04; OQ-29; D-202 butir d, D-241 butir 2–3
- **Baca dulu:** D-198, D-202, D-203, D-241; `app/Integrations/WhatsappServiceClient.php`; `app/Http/Controllers/Admin/WhatsappConnectionController.php`; `app/Actions/Otp/RequestPasswordResetOtp.php` (pemakai `health()`)
- **Pekerjaan:**
  1. Test lebih dulu:
     - Klien membaca `account` dari health. Bentuk jawaban lama tanpa `account` tetap diterima sebagai tanpa akun.
     - Pemakai lama `health()` tidak berubah perilakunya.
     - Props `admin/whatsapp` bertambah. Daftar baru dicatat di `03-system-design.md` §2.2, karena kontrak lima props D-202 butir d diganti D-241:
       - akun pengirim: nomor ditampilkan lengkap sesuai format glossary §8, karena ini nomor klinik sendiri, bukan data pasien;
       - ringkasan `Sehat`/`Bermasalah` beserta alasannya: Sehat = layanan terjangkau dan status Terhubung; selain itu Bermasalah dengan alasan Terputus/Perlu pairing/layanan tidak dapat dihubungi;
       - jumlah pengiriman OTP gagal 24 jam terakhir dan waktu gagal terakhir, dari `whatsapp_delivery_attempts` dengan `delivery_state` `failed` atau `connection_disconnected`.
     - Bila worker menemukan aturan `07-security.md` yang melarang nomor lengkap, berhenti dan tanya orchestrator.
  2. Implementasi di klien, controller, dan Resource terkait.
- **File boleh diubah/dibuat:** `app/Integrations/WhatsappServiceClient.php` (+ objek nilai baru bila perlu), `app/Http/Controllers/Admin/WhatsappConnectionController.php`, Resource terkait, `tests/Feature/Admin/WhatsappConnectionTest.php`, `tests/Feature/Integrations/WhatsappServiceClientTest.php`, test OTP terkait, `03-system-design.md` §2.2/§8 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m11-catatan.md`](jalur/m11-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T11.2-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau.**
- **Blokir:** Selesai (merge `df58c11` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.2-03 — Tampilan: kartu status WhatsApp

- **Tiket induk:** T11.2
- **Requirement / TC:** OPS-02, OPS-04; D-203, D-241 butir 2
- **Baca dulu:** D-203, D-241; [`design/06-screens.md`](../design/06-screens.md) baris `admin/whatsapp`; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md)
- **Pekerjaan:**
  1. Test lebih dulu: Vitest `whatsapp-status-card.test.tsx`; Browser `WhatsappConnectionFlowTest`.
  2. `whatsapp-status-card.tsx`:
     - status besar "Sehat"/"Bermasalah" beserta alasannya;
     - baris "Nomor pengirim" dan "Nama akun";
     - keterangan jumlah pengiriman gagal 24 jam terakhir dan waktu gagal terakhir;
     - perilaku tombol yang ada tidak berubah.
  3. Perbarui baris `admin/whatsapp` di `design/06-screens.md`: catatan "[D-202: ditunda]" diganti D-241, teks persis.
- **File boleh diubah/dibuat:** `resources/js/components/admin/whatsapp-status-card.tsx`, `resources/js/pages/admin/whatsapp.tsx`, test Vitest/Browser terkait, `design/06-screens.md` — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m11-catatan.md`](jalur/m11-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T11.2-02
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Selesai (merge `9a0e2c9` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.3-01 — Lampiran untuk akun pasien sekaligus staf

- **Tiket induk:** T11.3
- **Requirement / TC:** OQ-30, D-241 butir 2; FILE-03..05
- **Baca dulu:** D-241; `app/Policies/MedicalFilePolicy.php:21-34`; [`07-security.md`](../07-security.md) §6
- **Pekerjaan:**
  1. Test lebih dulu di `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php`:
     - Akun asisten/dokter yang juga berperan pasien dapat mengunduh file dalam lingkup kerjanya.
     - Akun itu tetap dapat mengunduh file miliknya sebagai pasien bila file ditandai terlihat.
     - Di luar keduanya: 404.
     - Akun tanpa peran staf klinis (pasien biasa, Admin + pasien) tetap memakai aturan pasien.
     - Matriks lama tidak berubah.
  2. `MedicalFilePolicy::download`: aturan staf dicek lebih dulu, lalu aturan pasien.
- **File boleh diubah/dibuat:** `app/Policies/MedicalFilePolicy.php`, `tests/Feature/MedicalFiles/DownloadMedicalFileTest.php`, `07-security.md` §6 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m11-catatan.md`](jalur/m11-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T11.2-03
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau.**
- **Blokir:** Selesai (merge `d6779eb` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.4-01 — Alert ubah jadwal pada pendaftaran asal yang sudah selesai statusnya

- **Tiket induk:** T11.4
- **Requirement / TC:** OQ-36, D-239, D-241 butir 6
- **Baca dulu:** OQ-36; `app/Http/Resources/PatientAppointmentDetailResource.php:19-39`; `app/Http/Resources/StaffAppointmentDetailResource.php:17-33`; [`11-glossary.md`](../11-glossary.md) §5.1
- **Pekerjaan:**
  1. Test lebih dulu: alert "permintaan ubah jadwal menunggu persetujuan" tidak dikirim bila pendaftaran asal berstatus Dibatalkan atau Tidak Hadir. Ini berlaku di Resource pasien dan Resource petugas. Status lain tidak berubah.
  2. Implementasi di kedua Resource.
- **File boleh diubah/dibuat:** kedua Resource di atas, test Feature detail pendaftaran pasien/petugas
- **Bergantung pada:** MT-T11.3-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau.**
- **Blokir:** Selesai (merge `12604f6` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.4-02 — Catatan di daftar persetujuan untuk ubah jadwal dari pendaftaran asal yang sudah selesai

- **Tiket induk:** T11.4
- **Requirement / TC:** OQ-38, D-246 butir 1; BOOK-14..17; D-131, D-138
- **Baca dulu:** D-246; OQ-38; `app/Http/Controllers/Staff/AppointmentApprovalController.php`; `app/Http/Resources/AppointmentApprovalResource.php`; komponen `resources/js/components/appointments/approval-*`; [`design/06-screens.md`](../design/06-screens.md) baris `staff/approvals/index`; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md)
- **Pekerjaan:**
  1. Test lebih dulu:
     - Resource persetujuan mengirim penanda (mis. `original_ended_status`) **hanya** untuk permintaan ubah jadwal yang pendaftaran asalnya Dibatalkan/Tidak Hadir, beserta label statusnya; selain itu null;
     - tanpa query berulang per baris;
     - status permintaan dan kuota **tidak berubah** (tidak ada penolakan otomatis, D-246);
     - Vitest/Browser: baris dan sheet detail menampilkan catatan teks (bukan warna saja), mis. "Pendaftaran asal sudah Dibatalkan." / "Pasien tidak hadir di pendaftaran asal.".
  2. Implementasi di Resource/controller persetujuan dan komponen daftar persetujuan. Pakai aturan enum yang ada (`AppointmentStatus::suppressesPendingRescheduleNotice`) bila cocok; jangan menyalin daftar status.
- **File boleh diubah/dibuat:** `AppointmentApprovalResource.php` (+ Resource persetujuan terkait), `Staff/AppointmentApprovalController.php` (hanya pemuatan relasi), komponen `resources/js/components/appointments/approval-*` + test, test Feature/Browser baru, `project_doc/microtask/jalur/m11-catatan.md` — **[D-243]** dokumen bersama tidak diubah langsung
- **Bergantung pada:** MT-T11.7-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Selesai (merge `7227ea2` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.5-01 — Halaman galat 403/404/500/503 berbahasa Indonesia

- **Tiket induk:** T11.5
- **Requirement / TC:** OQ-35, D-239
- **Baca dulu:** [`design/03-layout-navigation.md`](../design/03-layout-navigation.md) §8; [`design/07-ux-writing-accessibility.md`](../design/07-ux-writing-accessibility.md) §4; `bootstrap/app.php` (`withExceptions`)
- **Pekerjaan:**
  1. Test lebih dulu, Feature + Vitest + Browser:
     - Respons 403/404/500/503 pada permintaan halaman merender halaman galat Inertia dengan teks dari design dan tombol "Kembali ke Beranda".
     - Saat `APP_DEBUG=true`, 500 tetap memakai halaman debug Laravel.
     - Permintaan JSON (`shouldRenderJsonWhen`) tidak berubah.
     - Respons 404 karena lingkup (IDOR) tetap 404, tanpa membocorkan data.
  2. Penanganan galat di `bootstrap/app.php` dan halaman galat baru di `resources/js/pages/`. Halaman sudah disetujui D-239.
  3. Tambahkan baris halaman ke `design/06-screens.md`.
- **File boleh diubah/dibuat:** `bootstrap/app.php`, halaman galat baru di `resources/js/pages/`, test Feature/Vitest/Browser terkait, `design/06-screens.md`, `03-system-design.md` §3 — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m11-catatan.md`](jalur/m11-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T11.4-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Selesai (merge `ed991bf` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.6-01 — Tinggi bawaan tombol dan kolom isian 44px di ponsel

- **Tiket induk:** T11.6
- **Requirement / TC:** D-238 butir 3; DL-52
- **Baca dulu:** D-238; [`design/04-components.md`](../design/04-components.md) §1; `resources/js/components/form-sheet.tsx` (`CONTROL_SIZE`)
- **Pekerjaan:**
  1. Test lebih dulu: Vitest kelas ukuran bawaan, dan Browser target sentuh di halaman Masuk/Daftar pada 390px.
  2. `ui/button.tsx` ukuran `default` dan `ui/input.tsx`: `h-11 md:h-10`. Ukuran lain tidak diubah tanpa dasar dokumen.
  3. Laporkan pemakaian `CONTROL_SIZE` yang kini berulang. Jangan dihapus diam-diam.
  4. Periksa tampilan 390/768/1440 di halaman utama tiap peran.
- **File boleh diubah/dibuat:** `resources/js/components/ui/button.tsx`, `resources/js/components/ui/input.tsx`, test Vitest/Browser terkait, `design/04-components.md` — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m11-catatan.md`](jalur/m11-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T11.5-01
- **Bukti selesai: test sempat merah lalu hijau; F2 hijau; Cek UI standar.**
- **Blokir:** Selesai (merge `62e8c95` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.7-01 — Hapus file sisa starter kit yang tidak dipakai

- **Tiket induk:** T11.7
- **Requirement / TC:** OQ-33 b, D-241 butir 2
- **Baca dulu:** D-241; OQ-33
- **Pekerjaan:**
  1. Untuk tiap file, buktikan dengan grep (termasuk test) bahwa tidak ada pemakai. Daftar yang diperiksa 17 Nov 2026:
     - `resources/js/layouts/app/app-header-layout.tsx`
     - `resources/js/layouts/auth/auth-split-layout.tsx`
     - `resources/js/layouts/auth/auth-simple-layout.tsx`
     - `resources/js/components/heading.tsx`
     - `resources/js/components/ui/icon.tsx`
     - `resources/js/components/ui/collapsible.tsx`
     - `resources/js/components/app-header.tsx` (hanya dipakai `app-header-layout.tsx`)
     - `resources/js/components/ui/navigation-menu.tsx` (hanya dipakai `app-header.tsx`)
  2. Hapus file yang terbukti tidak dipakai. File yang ternyata dipakai **tidak** dihapus dan dilaporkan.
  3. Folder `reference/` tidak disentuh.
  4. Laporkan paket npm yang mungkin jadi tak terpakai, tanpa menghapusnya.
- **File boleh diubah/dibuat:** hanya penghapusan file di butir 1; dokumen yang menyebut file itu (`06-code-style.md`, `design/*`) — **[D-243]** dokumen bersama di daftar ini **tidak diubah langsung**; kebutuhan perubahannya dicatat di [`jalur/m11-catatan.md`](jalur/m11-catatan.md) dan dituangkan di microtask penyelarasan dokumen
- **Bergantung pada:** MT-T11.6-01
- **Bukti selesai:** keluaran grep per file; `npm run types:check`, `npm run build`, dan F2 hijau. Tidak ada test baru, karena ini penghapusan kode mati; test lama tetap hijau.
- **Blokir:** Selesai (merge `1c68cc3` ke `feature-m11`; bukti F2, test lama, dan kebutuhan dokumen: [`jalur/m11-catatan.md`](jalur/m11-catatan.md), [`../08-testing.md`](../08-testing.md) §4)

### MT-T11.9-01 — Periksa ulang dan selaraskan project_doc setelah M11

- **Tiket induk:** T11.9
- **Requirement / TC:** D-241
- **Baca dulu:** laporan MT-T11.1-01..MT-T11.7-01; catatan jalur [`jalur/m11-catatan.md`](jalur/m11-catatan.md)
- **Pekerjaan:**
  0. **[D-243]** Tunggu aba-aba orchestrator: penyelarasan dokumen dikerjakan bergiliran dengan MT-T10.8-01. Tarik `staging` ke branch jalur dulu, lalu tuangkan seluruh isi catatan jalur M11 (bukti F2 ke `08-testing.md` §4, perubahan harapan test, kebutuhan perubahan `03`/`07`/`design/*`) ke dokumen bersama. Status di `09`, README, dan decision log tetap diubah orchestrator.
  1. Telusuri `project_doc/**` dan `DESIGN.md` untuk kalimat yang bertentangan dengan hasil M11, misalnya:
     - kontrak `admin/whatsapp`;
     - health service;
     - halaman galat;
     - ukuran tombol;
     - file starter kit yang sudah dihapus.
  2. Perbarui status M11 di file ini; usulkan teks status untuk `09-implementation-plan.md` dan indeks README ke orchestrator (D-243).
- **File boleh diubah/dibuat:** `project_doc/**` (kecuali isi entri D-xx lama; cukup anotasi), `DESIGN.md` bila ada butir
- **Bergantung pada:** MT-T11.4-02 (dikerjakan setelah MT-T11.7-01, D-246)
- **Bukti selesai:** tidak ada rujukan yang bertentangan; tabel markdown utuh.
- **Blokir:** Selesai (penyelarasan dokumen jalur M11; menunggu tinjau orchestrator)
