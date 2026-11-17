# Catatan jalur M11 [D-243]

Diisi **hanya** oleh worker jalur M11, satu bagian per microtask, segera setelah microtask itu di-merge ke branch jalur `feature-m11`. Isinya dituangkan ke dokumen bersama saat microtask penyelarasan dokumen (lihat [`../README.md`](../README.md) §5A).

Format satu bagian:

```markdown
## MT-Txx.x-xx — <judul>

- **Branch / commit:** <branch microtask>, <hash merge ke feature-m11>
- **Test merah lebih dulu:** <file test + ringkasan gagal awal>
- **F2:** <perintah dan hasil, jumlah test sebelum → sesudah, lokasi log>
- **Test lama yang harapannya berubah:** <file:baris, "lama → baru", dasar D-xx> (atau "tidak ada")
- **Kebutuhan perubahan dokumen bersama:** <dokumen §bagian: isi singkat> (atau "tidak ada")
- **Catatan lain untuk orchestrator:** <...>
```

---

## MT-T11.1-01 — Backend: data pintasan ke halaman kunjungan dan halaman pasien

- **Branch / commit:** `feat/t11-1-01-data-pintasan-kunjungan`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** `tests/Feature/Appointments/StaffShortcutLinksTest.php` (9 test awal; 6 gagal, mis. "Property [appointments.0.visit_url] does not exist", "Property [appointment.visit_url] does not exist", "array has the key [visit_url]"; 1 lulus = penjaga jumlah query; log `storage/logs/orca/mt-t11-1-01-merah.log`). Ditambah 1 test (semua baris berkunjungan mendapat `visit_url`) = 10 test.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-1-01-*.log`.
- **Test lama yang harapannya berubah (aditif saja, dasar D-241 butir 2 + pola D-153):**
  - `tests/Feature/Appointments/StaffAppointmentShowTest.php` (props lengkap, ~baris 65): menambah `'visit_url' => null, 'patient_url' => route('staff.patients.show', $patient, absolute: false)`.
  - `StaffAppointmentShowTest.php` (whitelist `hasAll`, ~baris 79): menambah key `visit_url`, `patient_url`.
  - `tests/Feature/Queue/QueuePageTest.php` (closure `$row`, ~baris 72): menambah `'visit_url' => null` sebelum `actions`.
  - `tests/Feature/Polling/StaffQueuePollingTest.php` (JSON baris antrean persis, ~baris 54): menambah `'visit_url' => null` sebelum `actions` (ditemukan saat F2 penuh).
- **Kebutuhan perubahan dokumen bersama:** `03-system-design.md` §2.2: baris antrean `staff/queue/show` mendapat `visit_url: string|null` (relatif; hanya bila kunjungan ada dan `VisitPolicy::view` mengizinkan; diperiksa sekali per halaman karena satu sesi = satu dokter × cabang, D-147); `staff/appointments/show` mendapat `visit_url: string|null` dan `patient_url: string|null` (`PatientPolicy::viewForStaff`); antrean tetap tanpa ID/URL pasien. Daftar key `staff/appointments/show` di D-141 bertambah dua (dicatat orchestrator).
- **Catatan lain untuk orchestrator:** uji HTTP Admin cabang untuk `visit_url`/`patient_url` menyusul di uji gabungan setelah M10 masuk staging (Admin kini diuji lewat Resource langsung). `QueueAppointmentResource` mendapat argumen konstruktor ketiga `bool $canOpenVisits` (default `false`). Pemeriksaan policy antrean dilakukan sekali per halaman di `StaffQueueData::canOpenVisits`.

## MT-T11.1-02 — Tampilan: "Buka pemeriksaan" dan tautan pasien

- **Branch / commit:** `feat/t11-1-02-tautan-pemeriksaan`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** Vitest 4 gagal (`queue-table`: item "Buka pemeriksaan" tak ada; `staff-appointment-info-cards`: tautan "Buka halaman pasien Dodi Pemilik" tak ada; `staff-appointment-actions`: tautan "Buka pemeriksaan" tak ada, blok aksi tak tampil bila hanya ada `visit_url`); Browser `tests/Browser/StaffShortcutLinksFlowTest.php` 3 dari 4 gagal awal (menu antrean tanpa "Buka pemeriksaan", klik tautan nama pasien timeout, tombol detail tak ada). Log: `storage/logs/orca/mt-t11-1-02-merah-*.log`. Setelah itu ditambah 1 test Vitest satu-tombol-utama dan 1 test Browser fokus/kontras/tanpa scroll horizontal.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-1-02-*.log`. Tangkapan layar 390/768/1440 (detail pendaftaran dan antrean dengan menu terbuka): `storage/logs/orca/mt-t11-1-02/`.
- **Test lama yang harapannya berubah:** tidak ada. Fixture tipe ditambah `visit_url: null` (aditif, agar `types:check` hijau) di `queue-table.test.tsx`, `queue-reorder-panel.test.tsx`, `restore-to-queue-dialog.test.tsx`, dan `staff-appointment-fixture.ts` (`visit_url`, `patient_url`).
- **Kebutuhan perubahan dokumen bersama:**
  - `design/06-screens.md` baris `staff/queue/show`: ganti "Menu baris memuat "Lihat detail" → `staff/appointments/show` [D-28]" menjadi memuat "Lihat detail" → `staff/appointments/show` [D-28] dan "Buka pemeriksaan" → `staff/visits/show` (hanya bila `visit_url` ada, yaitu kunjungan sudah ada dan pengguna boleh membuka; Admin/Superadmin tidak melihatnya) [OQ-25, D-241 butir 2]; urutan menu: Lihat detail, Buka pemeriksaan, aksi status.
  - `design/06-screens.md` baris `staff/appointments/show`: tambah aksi "Buka pemeriksaan" = **tombol utama** (satu-satunya; paling depan di blok aksi; tampil bila `visit_url` ada, yaitu status Sedang Diperiksa/Selesai dan pengguna berhak) dan "nama pasien di kartu Pasien menjadi tautan ke halaman pasien bila `patient_url` ada (gaya `link` design/04, nama aksesibel "Buka halaman pasien {nama}"), selain itu teks biasa" [OQ-25]. Blok aksi tampil bila `can_cancel`, "Ubah jadwal", atau `visit_url`.
  - `design/04-components.md` §7.3: menu baris antrean dapat memuat "Buka pemeriksaan".
- **Catatan lain untuk orchestrator:** kontras `--primary` #007599 pada kartu putih = 5,24:1 (dihitung; test Browser menghitung ulang dari gaya terhitung, harus >= 4,5); fokus tautan dan tombol memakai ring token (`DESIGN_FOCUS_RING`). Tanpa scroll horizontal di 390/768/1440 (diuji). Uji HTTP Admin cabang menyusul setelah M10 (catatan MT-T11.1-01).

## MT-T11.2-01 — whatsapp-service: identitas akun pengirim di health

- **Branch / commit:** `feat/t11-2-01-akun-pengirim-health`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** `whatsapp-service/test/whatsapp-connection.test.ts` (describe "identitas akun pengirim di koneksi", 9 test) dan `whatsapp-service/test/server.test.ts` (describe "health memuat identitas akun pengirim", 4 test): 86 test, 10 gagal (mis. `h.connection.getAccount is not a function`, health tanpa `account`); 2 test (HMAC tanpa bocor, log tanpa nomor) lulus sebagai penjaga. Log `storage/logs/orca/mt-t11-2-01-merah.log`.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-2-01-*.log`.
- **Test lama yang harapannya berubah (aditif):** `whatsapp-service/test/server.test.ts` ("GET /internal/health mengembalikan status koneksi tiap state"): `{ connection: state }` → `{ connection: state, account: null }` (dasar D-241 butir 2; pola D-153). Fixture `FakeSocket` (`getUser`/`user`) dan `FakeConnection` (`getAccount`/`account`) ditambah.
- **Kebutuhan perubahan dokumen bersama:** `03-system-design.md` §8: kontrak `GET /internal/health` menjadi `{"connection": "connected"|"disconnected"|"needs_pairing", "account": {"phone": string|null, "name": string|null} | null}`.
  - `account` non-null hanya saat `connection = connected` dan WhatsApp memberi data akun; selain itu `null` (terputus, perlu pairing, reset pairing).
  - `phone` = `62…` tanpa `+`, sufiks perangkat, atau domain (pola `^62\d{8,13}$`, sama D-196); `null` bila nomor tidak diketahui (akun hanya punya LID; nomor tidak pernah ditebak dari LID).
  - `name` = nama tampilan akun (urutan `notify` → `verifiedName` → `name`, di-trim; kosong → `null`).
  - Sumber Baileys: `socket.user` = `authState.creds.me` (`Contact`).
  - Nomor/JID/nama tidak pernah ditulis ke log service.
  - D-202 butir (b) "nomor pengirim TIDAK ditampilkan" dibalik oleh D-241 butir 2 (sudah tercatat di D-241).
- **Catatan lain untuk orchestrator / MT-T11.2-02:** `account.phone` bisa `null` walau `connection = connected` (akun LID); Laravel/tampilan harus menampilkan "tidak diketahui" dan TIDAK menganggap layanan bermasalah. `account.name` juga bisa `null`. Bentuk jawaban lama tanpa `account` tetap harus diterima klien Laravel.

## MT-T11.2-02 — Laravel: ringkasan Sehat/Bermasalah dan akun pengirim

- **Branch / commit:** `feat/t11-2-02-ringkasan-whatsapp`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** `tests/Feature/Integrations/WhatsappServiceClientAccountTest.php` (baru) dan `tests/Feature/Admin/WhatsappHealthSummaryTest.php` (baru): 28 test, 25 merah ("Call to undefined method WhatsappServiceClient::status()", "Property [account|summary|deliveryFailures] does not exist"), 3 lulus sebagai penjaga (`health()` tak berubah). Log `storage/logs/orca/mt-t11-2-02-merah.log`.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-2-02-*.log`.
- **Test lama yang harapannya berubah (aditif):** `tests/Feature/Admin/WhatsappConnectionTest.php` baris 56: `hasAll(['connection','qr','serviceError','checkedAt','deliveries'])` → ditambah `'account','summary','deliveryFailures'` (Inertia menolak props tak terduga; dasar D-241 butir 2–3, pola D-153). Baris ~210–230 (milik perubahan M10) tidak disentuh.
- **Kebutuhan perubahan dokumen bersama:**
  - `03-system-design.md` §2.2 (props `admin/whatsapp`): kontrak D-202 butir (d) "tepat lima key" diganti **delapan key**: lima lama (`connection`, `qr`, `serviceError`, `checkedAt`, `deliveries`) tidak berubah, ditambah
    - `account: {phone: string|null, name: string|null} | null`: `phone` format glossary §8 (`6281234567890`, tanpa spasi/plus), `null` bila tidak diketahui (akun LID); `account` null bila status bukan Terhubung, layanan tak terjangkau, atau jawaban service tanpa/dengan `account` tak valid.
    - `summary: {status: 'healthy'|'problem', label: 'Sehat'|'Bermasalah', reason: null|'disconnected'|'needs_pairing'|'unreachable', reason_label: null|'Terputus'|'Perlu pairing'|'Layanan tidak dapat dihubungi'}`: Sehat = layanan terjangkau DAN Terhubung; selain itu Bermasalah. `phone` null dan kegagalan OTP tidak mengubah status.
    - `deliveryFailures: {count: int, last_failed_at: string|null}`: `delivery_state` ∈ {`failed`, `connection_disconnected`} dengan `created_at >= now() - 24 jam` (batas tepat 24 jam ikut), satu agregasi SQL; `last_failed_at` ISO UTC; tanpa data pasien.
  - `03-system-design.md` §8 dan "Integrations": `WhatsappServiceClient::status(): WhatsappServiceStatus {state, ?account: WhatsappAccount{?phone, ?name}}` baru; `health()` = `status()->state` (perilaku OTP/OPS-08 tidak berubah). `account` tak valid dibaca sebagai tanpa akun.
  - D-202 butir (b) "nomor pengirim tidak ditampilkan" dibalik D-241 butir 2 (sudah tercatat). `07-security.md`: tidak ada aturan yang melarang menampilkan nomor pengirim (nomor tujuan OTP di tabel pengiriman tetap tersamar); halaman hanya `whatsapp.manage` dan `Cache-Control: no-store`.
  - Teks `lang/id/whatsapp.php` baru: `summary_healthy_label` "Sehat", `summary_problem_label` "Bermasalah", `summary_reason_disconnected` "Terputus", `summary_reason_needs_pairing` "Perlu pairing", `summary_reason_unreachable` "Layanan tidak dapat dihubungi".
- **Catatan lain untuk orchestrator (untuk dilaporkan ke user):** kegagalan OTP 24 jam hanya keterangan dan TIDAK membuat status Bermasalah (definisi Sehat D-241 = layanan terjangkau + Terhubung). Bila user ingin "banyak kegagalan" ikut menjadikan Bermasalah, itu keputusan baru. Nomor pengirim ditampilkan apa adanya (`6281234567890`), tanpa format baru (MT-T11.2-03 menampilkan apa adanya; `null` → "tidak diketahui" dan tidak dianggap bermasalah).

## MT-T11.2-03 — Tampilan: kartu status WhatsApp Sehat/Bermasalah dan akun pengirim

- **Branch / commit:** `feat/t11-2-03-kartu-status-whatsapp`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** Vitest `whatsapp-status-card.test.tsx` (16 test; 8 baru gagal: elemen `whatsapp-summary`/`-reason`/`-account`/`-delivery-failures` belum ada) dan Browser `tests/Browser/WhatsappHealthSummaryFlowTest.php` (baru, 4 test, semua gagal "Expected to see text [Sehat] within [data-test=whatsapp-summary]"). Log `storage/logs/orca/mt-t11-2-03-merah-*.log`. Sesudahnya ditambah 1 test Browser kontras/tanpa live region (5 test).
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-2-03-*.log`. Tangkapan layar 390/768/1440 untuk empat keadaan (Sehat nomor ada, Sehat nomor tidak diketahui, Bermasalah perlu pairing, Bermasalah layanan mati): `storage/logs/orca/mt-t11-2-03/m11w-*.png`.
- **Test lama yang harapannya berubah:** tidak ada. Aditif fixture: `whatsapp-status-card.test.tsx` (`renderCard` + default `account`, `summary`, `deliveryFailures`) dan `components/ui/card.test.tsx` (tiga props wajib baru pada `WhatsappStatusCard`). `WhatsappConnectionFlowTest` tidak disentuh dan tetap hijau.
- **Kebutuhan perubahan dokumen bersama:**
  - `design/06-screens.md` baris `admin/whatsapp`: ganti "~~nomor pengirim, terakhir aktif~~ [D-202: belum disediakan service; ditunda]" dengan: "ringkasan status besar 'Sehat'/'Bermasalah' (teks 24px/700 + ikon pendukung `aria-hidden`; warna token success/danger) dan, bila Bermasalah, baris 'Alasan: {Terputus | Perlu pairing | Layanan tidak dapat dihubungi}'; badge koneksi dan 'Diperiksa pada' tetap; bila Terhubung: baris 'Nomor pengirim' (apa adanya, format glossary §8, mis. `6281234567890`; 'tidak diketahui' bila null) dan 'Nama akun' ('tidak diketahui' bila null) — blok ini disembunyikan bila tidak terhubung; keterangan 'Tidak ada pengiriman OTP gagal dalam 24 jam terakhir.' atau '{n} pengiriman OTP gagal dalam 24 jam terakhir · terakhir {d MMM yyyy, HH.mm}' (zona klinik; tanpa pluralisasi; hanya keterangan, tidak mengubah status) [D-241 butir 2–3, OQ-29]; 'terakhir aktif' tidak ada". Urutan di kartu: judul + tombol, status besar, alasan, badge + diperiksa, blok akun (garis pemisah), keterangan gagal, lalu alert/QR lama. Tanpa live region/`role=alert` baru (halaman tidak polling).
  - `design/04-components.md`: tidak ada perubahan.
- **Catatan lain untuk orchestrator:** kontras `text-success-foreground` dan `text-danger-foreground` pada kartu putih diuji >= 4,5:1 di Browser (dihitung dari gaya terhitung). Tidak ada tombol utama filled baru.

## MT-T11.3-01 — Lampiran untuk akun pasien sekaligus staf

- **Branch / commit:** `fix/t11-3-01-lampiran-akun-ganda`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** `tests/Feature/MedicalFiles/DownloadMedicalFileDualRoleTest.php` (baru, 6 test / 18 kasus dataset): 2 gagal ("Expected 200 but received 404": dokter dan asisten yang juga pasien mengunduh lampiran pasien lain dalam lingkup kerja), sisanya lulus sebagai penjaga (admin+pasien, superadmin+pasien, milik sendiri terlihat/tidak terlihat, di luar lingkup). Matriks lama `DownloadMedicalFileTest` tidak diubah dan tetap hijau. Log `storage/logs/orca/mt-t11-3-01-merah.log`.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-3-01-*.log`.
- **Test lama yang harapannya berubah:** tidak ada.
- **Kebutuhan perubahan dokumen bersama:**
  - `07-security.md` §6 dan D-185: "Akun ber-role pasien yang juga dokter/asisten dan lolos `manageMedicalFiles` (izin + lingkup) mengunduh seperti staf (OQ-30, D-241 butir 2); selain itu aturan pasien berlaku dan penolakan 404. Akun non-pasien tidak berubah."
  - `08-testing.md` TC-30: tambah kasus akun ganda (pasien + dokter/asisten) dengan file dalam lingkup kerja (200, tersembunyi pun), milik sendiri terlihat (200), milik sendiri tidak terlihat atau pasien lain di luar lingkup (404); Admin cabang + pasien dan Superadmin + pasien hanya aturan pasien (tanpa akses klinis, D-242/D-244 butir 4).
- **Catatan lain untuk orchestrator:** hanya `MedicalFilePolicy::download` yang berubah (staf dicek lebih dulu lewat `Gate::inspect('manageMedicalFiles')`, tanpa menyalin aturan `VisitPolicy`); `updateVisibility`, `VisitPolicy`, dan Action audit tidak berubah. Akun ber-role pasien kini memicu satu pemeriksaan Gate staf tambahan per unduhan (satu-dua query kecil).

## MT-T11.4-01 — Alert ubah jadwal pada pendaftaran asal yang sudah selesai statusnya

- **Branch / commit:** `fix/t11-4-01-alert-ubah-jadwal`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** `tests/Feature/Appointments/PendingRescheduleAlertFlagTest.php` (baru, 21 test): 6 gagal (asal `no_show`/`cancelled` dengan permintaan menunggu: `has_pending_reschedule` masih true di Resource pasien, Resource petugas, dan kedua halaman HTTP), 15 lulus sebagai penjaga (7 status lain tetap true; `can_reschedule` tetap false di semua status saat ada permintaan; tanpa permintaan tidak berubah). Log `storage/logs/orca/mt-t11-4-01-merah.log`.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-4-01-*.log`.
- **Test lama yang harapannya berubah:** tidak ada.
- **Kebutuhan perubahan dokumen bersama:** `03-system-design.md` §2.2 (kontrak detail pendaftaran pasien dan petugas) dan D-138/D-141: `has_pending_reschedule` = ada pendaftaran pengganti berstatus Menunggu Persetujuan DAN status asal bukan Dibatalkan/Tidak Hadir (`AppointmentStatus::suppressesPendingRescheduleNotice()`); `can_reschedule` tetap memakai "ada permintaan menunggu" mentah (tidak berubah). `design/06-screens.md`: alert "Ada permintaan ubah jadwal yang menunggu persetujuan" tidak tampil bila asal Dibatalkan/Tidak Hadir. `11-glossary.md`: tidak ada perubahan.
- **Catatan lain untuk orchestrator:** permintaan pengganti tetap berstatus Menunggu Persetujuan dan memakai kuota walau asal sudah Dibatalkan/Tidak Hadir (OQ-38, belum diputuskan). Hanya flag alert di server yang berubah; frontend tidak disentuh (komponen alert memakai `has_pending_reschedule` apa adanya).

## MT-T11.5-01 — Halaman galat 403/404/500/503 berbahasa Indonesia

- **Branch / commit:** `feat/t11-5-01-halaman-galat`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** Feature `tests/Feature/Errors/ErrorPagesTest.php` (14 test; 10 gagal: "Not a valid Inertia response" untuk 403/404/500/503, izin, maintenance, auth shared; pesan abort khusus bocor ke halaman), Vitest `resources/js/pages/errors/show.test.tsx` (6 test; modul belum ada), Browser `tests/Browser/ErrorPagesFlowTest.php` (3 test; gagal). Log `storage/logs/orca/mt-t11-5-01-merah-*.log`.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-5-01-*.log`. Tangkapan layar (tamu 390/768/1440 dan pengguna login 390/1440; status 403/404/500/503): `storage/logs/orca/mt-t11-5-01/m11e-*.png`.
- **Test lama yang harapannya berubah:** tidak ada.
- **Cara kerja (terbukti dari vendor):** `Inertia::handleExceptionsUsing` (Inertia v3.1.2, `ResponseFactory.php:456`, `ExceptionResponse.php`) dipanggil di `bootstrap/app.php` bagian `withExceptions`. Hanya status 403/404/500/503 pada permintaan halaman; respons JSON, status lain (419, 405, 429, 401, dst.), dan exception tak tertangani saat `APP_DEBUG=true` (bukan `HttpExceptionInterface`) memakai penanganan lama. Props hanya `{status, title, message}` (+ shared data middleware); tanpa pesan exception/abort, model, atau id. Kerangka dipilih halaman lewat `ErrorPage.layout` (`components/error-frame.tsx`): pengguna login → `AppLayout`, selain itu `PublicLayout`; `resources/js/app.tsx` TIDAK diubah (properti `layout` halaman sudah cukup).
- **Kebutuhan perubahan dokumen bersama (teks 404/500/503 = usulan, disetujui orchestrator, dilaporkan ke user):**
  - `design/07-ux-writing-accessibility.md` §4 baris "Tidak berizin (403)": hapus "(belum diterapkan …; tercatat OQ-35)" dan tambahkan tabel teks halaman galat: 403 "Akses ditolak" / "Anda tidak memiliki akses ke halaman ini."; 404 "Halaman tidak ditemukan" / "Halaman yang Anda cari tidak ada atau sudah dipindahkan."; 500 "Terjadi kesalahan" / "Terjadi kesalahan pada server kami. Coba lagi beberapa saat lagi."; 503 "Layanan sedang tidak tersedia" / "Layanan sedang dalam pemeliharaan. Coba lagi beberapa saat lagi." Tombol: "Kembali ke Beranda". Kalimat 404 sama untuk rute tak ada dan lingkup (IDOR).
  - `design/03-layout-navigation.md` §8 baris "Halaman 403/404/500/503": ganti catatan "belum dibuat/OQ-35" dengan: kode status kecil + h1 + satu kalimat + satu tombol utama "Kembali ke Beranda" (ke `/`: tamu → login, pengguna login → beranda sesuai peran lewat rute masuk yang ada); kerangka aplikasi bila login, kerangka publik bila tamu. Keterbatasan: alamat yang tidak punya rute tidak melewati middleware `web`, sehingga pengguna login tetap melihat kerangka publik (`Route::fallback` ada di `routes/web.php` milik M10, tidak dikerjakan di sini); tombol tetap membawa ke beranda perannya.
  - `design/06-screens.md`: tambah baris `errors/show` (OQ-35, D-239): Halaman galat 403/404/500/503; lembar rata tengah berisi kode status kecil, h1 judul, satu kalimat, tombol utama "Kembali ke Beranda" (satu-satunya, `h-11`, penuh lebar di ponsel); `<title>` = judul galat; tanpa data atau pesan teknis; teks: `lang/id/errors.php`.
  - `03-system-design.md` §3 (penanganan galat): `Inertia::handleExceptionsUsing` di `withExceptions` — status {403, 404, 500, 503} pada permintaan halaman → halaman `errors/show`; JSON dan status lain tidak berubah; `APP_DEBUG=true` mempertahankan halaman debug untuk exception tak tertangani.
- **Temuan (tidak dikerjakan):** halaman 419 "Page Expired" masih bawaan Laravel berbahasa Inggris (juga 405/429/401); di luar lingkup OQ-35. Logo di kerangka publik pada lingkungan uji menampilkan nama aplikasi dari `APP_NAME` ("Laravel" di `.env` jalur), bukan masalah halaman galat.

## MT-T11.6-01 — Tinggi bawaan tombol dan kolom isian 44px di ponsel

- **Branch / commit:** `fix/t11-6-01-ukuran-kontrol-44px`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** Vitest `ui/button.test.tsx` (+2) dan `ui/input.test.tsx` (baru): 2 gagal ("memuat h-11 md:h-10, bukan h-9"); Browser `tests/Browser/TouchTargetSizeTest.php` (baru): Masuk/Daftar 2 gagal ("lebar 390, /login Failed asserting that 36 is identical to 44"); `ui/select.test.tsx` (baru, perluasan di bawah): 1 gagal. Log `storage/logs/orca/mt-t11-6-01-merah-*.log`.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-6-01-*.log`. Tangkapan layar dan laporan tata letak: `storage/logs/orca/mt-t11-6-01/` (`m11u-*` tombol/input; `m11s-*` Select; `laporan-tata-letak.json`, `laporan-select.json`; `control-size-pemakai.txt`).
- **Test lama yang harapannya berubah:** tidak ada (Vitest penuh dan Browser penuh 683 test hijau dengan perubahan default Button/Input; perubahan `icon` D-245 diverifikasi lewat F2 penuh).
- **Perubahan kode:** `ui/button.tsx` size `default` `h-9` → `h-11 ... md:h-10`; `ui/input.tsx` `h-9` → `h-11 ... md:h-10`; **perluasan disetujui orchestrator:** `ui/select.tsx` trigger `size=default` `h-9` → `h-11` + `md:h-10` (dasar design/04 §2 kolom isian 40px, ponsel 44px; ketidaksejajaran Select 36px di samping Input 44px timbul akibat perubahan ini); `ui/button.tsx` size `icon` `size-9` → `size-11 md:size-10` (44×44 ponsel, 40×40 mulai 768px; **D-245**, keputusan orchestrator atas penyerahan user; dasar design/04 §1 dan DESIGN.md aturan 10); `sm` (Button h-8 dan Select h-8) dan `lg` tidak diubah.
- **Kebutuhan perubahan dokumen bersama:** `design/04-components.md` §1: hapus "[bawaan kit masih 36px; diperbaiki M10, D-238 butir 3]" → "[bawaan kit 36px diperbaiki di `ui/button` dan `ui/input`: `h-11 md:h-10`, MT-T11.6-01, D-238 butir 3]"; §2 (kolom isian 40px, ponsel 44px): tambahkan bahwa trigger `Select` default memakai ukuran yang sama (`h-11 md:h-10`); §1 `icon`: 44×44 di ponsel, 40×40 mulai 768px (`size-11 md:size-10`, D-245).
- **Temuan untuk user (tidak dikerjakan):**
  - `ui/toggle.tsx` default `h-9 min-w-9` masih 36px.
  - `ui/navigation-menu.tsx` dan `components/app-header.tsx` memuat `h-9` (kit lama; dibahas MT-T11.7-01 bila tidak dipakai).
  - `CONTROL_SIZE` (`form-sheet.tsx`): 207 pemakaian di 64 file (`control-size-pemakai.txt`); pada Button/Input default kini redundan (hasil `twMerge` sama). Usulan perapian (hapus yang redundan, pertahankan pada elemen non-`ui`) butuh persetujuan user; dibiarkan.
- **Catatan lain untuk orchestrator:** dampak tata letak diukur di 63 kombinasi halaman × lebar (390/768/1440): tanpa scroll horizontal; tombol terbesar di baris tabel/daftar 44px di ponsel dan 32px (`sm`) di ≥768px; trigger Select 44px di 390px dan 40px di ≥768px.

## MT-T11.7-01 — Hapus file sisa starter kit yang tidak dipakai

- **Branch / commit:** `chore/t11-7-01-hapus-sisa-kit`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** tidak berlaku (hanya penghapusan file dengan bukti grep; D-36 tidak menuntut test untuk penghapusan kode mati). Bukti: `storage/logs/orca/mt-t11-7-01/grep-*.txt` (per file: working tree `feature-m11`, `git grep staging`, `git grep feature-m10`, working tree jalur M10 hanya-baca; `impor-file-terhapus.txt`, `pemakai-sisa-impor.txt`).
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-7-01-*.log`.
- **Test lama yang harapannya berubah:** tidak ada.
- **File dihapus (8):** `resources/js/layouts/app/app-header-layout.tsx`, `resources/js/layouts/auth/auth-split-layout.tsx`, `resources/js/layouts/auth/auth-simple-layout.tsx`, `resources/js/components/heading.tsx`, `resources/js/components/ui/icon.tsx`, `resources/js/components/ui/collapsible.tsx`, `resources/js/components/app-header.tsx` (hanya dipakai `app-header-layout.tsx`), `resources/js/components/ui/navigation-menu.tsx` (hanya dipakai `app-header.tsx`). Tidak ada pemakai lain di `feature-m11`, `staging`, `feature-m10`, maupun working tree jalur M10 (pola nama file dan nama ekspor; `app.tsx` memilih layout lewat impor eksplisit, tanpa `import.meta.glob` untuk layout).
- **Kebutuhan perubahan dokumen bersama:** `design/06-screens.md` baris 36 (menyebut layout kit `auth-simple-layout` sebagai tidak dipakai): ubah menjadi "dihapus MT-T11.7-01"; `serah-terima/01-laporan-hasil-test.md` baris 284 ("Sisa kode starter kit yang tidak terpakai … masih ada"): perbarui menjadi sudah dihapus (OQ-33 b); `10-decision-log.md` D-47/D-114/D-240 menyebut file itu sebagai catatan sejarah (tidak perlu diubah); `06-code-style.md`: tidak ada rujukan.
- **Paket npm yang mungkin tak terpakai (tidak diubah; butuh keputusan/izin):** `@radix-ui/react-collapsible` (hanya diimpor `ui/collapsible.tsx` yang dihapus) dan `@radix-ui/react-navigation-menu` (hanya `ui/navigation-menu.tsx`). Paket lain yang diimpor file terhapus (`lucide-react`, `class-variance-authority`, `@inertiajs/react`, `react`) masih dipakai file lain. Komponen yang dulu diimpor `app-header.tsx` (`user-menu-content`, `app-content`, `app-shell`, `breadcrumbs`, `use-current-url`, `use-initials`, `app-logo-icon`, `ui/tooltip`, `ui/avatar`, `ui/sheet`, `ui/dropdown-menu`) masih punya pemakai lain, tidak ada yatim baru.
- **Temuan tambahan (tidak dikerjakan):** `ui/toggle.tsx` (default `h-9 min-w-9`) tampak tak terpakai/belum dibuktikan; tidak disentuh sesuai batas microtask.

## MT-T11.4-02 — Catatan di daftar persetujuan untuk ubah jadwal dari pendaftaran asal yang sudah selesai

- **Branch / commit:** `feat/t11-4-02-catatan-persetujuan-asal-selesai`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** Feature `tests/Feature/Appointments/ApprovalOriginEndedTest.php` (baru, 15 test; 11 gagal: "Property [approvals.data.0.original_ended] does not exist"), Vitest `approval-table.test.tsx` + `approval-sheet.test.tsx` (baru, 5 test; 3 gagal), Browser `tests/Browser/ApprovalOriginEndedFlowTest.php` (baru, 2 test; gagal "Expected to see text [Pendaftaran asal sudah Dibatalkan.]"); kemudian +1 test Browser kontras. Log `storage/logs/orca/mt-t11-4-02-merah-*.log`.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t11-4-02-*.log`. Tangkapan layar baris dan sheet 390/768/1440: `storage/logs/orca/mt-t11-4-02/m11a-*.png`.
- **Test lama yang harapannya berubah (aditif):** `tests/Feature/Appointments/AppointmentApprovalIndexTest.php` (~baris 69, `->where('approvals.data', [[...]])` persis): ditambah `'original_ended' => null` (dasar D-246 butir 1; pola D-153).
- **Kebutuhan perubahan dokumen bersama:**
  - `03-system-design.md` §2.2 (`staff/approvals/index`, `approvals.data[]`): tambah key `original_ended: {status: 'cancelled'|'no_show', label: 'Dibatalkan'|'Tidak Hadir', note: string} | null`. Terisi hanya bila pendaftaran adalah permintaan ubah jadwal (`rescheduled_from_appointment_id` terisi) dan asalnya Dibatalkan/Tidak Hadir (`AppointmentStatus::suppressesPendingRescheduleNotice()`); selain itu `null`. `note` dari `lang/id/appointments.php` (`approval_origin_cancelled` "Pendaftaran asal sudah Dibatalkan.", `approval_origin_no_show` "Pasien tidak hadir di pendaftaran asal."); tepat tiga key, tanpa id/referensi/data pasien asal; relasi dimuat sekali (`rescheduledFromAppointment:id,status`), tanpa query per baris. Status permintaan dan kuota tidak berubah (D-246).
  - `design/06-screens.md` baris `staff/approvals/index`: tambah "Permintaan ubah jadwal yang pendaftaran asalnya sudah Dibatalkan/Tidak Hadir tetap menunggu dan diberi catatan: di sel Pasien baris (di bawah No. RM) teks warning kecil dengan ikon `aria-hidden` ('Pendaftaran asal sudah Dibatalkan.' / 'Pasien tidak hadir di pendaftaran asal.'), dan di sheet detail alert warning (tanpa `role=alert`) berjudul catatan itu dengan keterangan 'Permintaan ubah jadwal ini tetap menunggu keputusan Anda. Kuota sesi ini masih terpakai sampai Anda menyetujui atau menolaknya.' [D-246 butir 1]. Tombol Setujui/Tolak tidak berubah."
  - `design/07-ux-writing-accessibility.md`: tidak ada perubahan (kontras warning >= 4,5:1 diuji).
- **Catatan lain untuk orchestrator:** `ApproveAppointment::originalToReplace` sudah mendukung asal Cancelled/NoShow (dibiarkan), sehingga Setujui bekerja tanpa perubahan (diuji Feature dan Browser). `AppointmentStatus.php` hanya mendapat docblock; `lang/id/appointments.php` +2 kalimat (disetujui orchestrator).

## MT-T10.6-01 (jalur M11, D-247) — Halaman pertama setelah login: Admin dan akun tanpa role

- **Branch / commit:** `feat/t10-6-01-halaman-pertama`, hash merge ke `feature-m11` dicatat di laporan `worker_done`.
- **Test merah lebih dulu:** Feature `tests/Feature/Appointments/DashboardEntryTest.php` (+5 test, 1 diperketat; 4 gagal: "Property [reason] does not exist"), Vitest `resources/js/pages/dashboard.test.tsx` (baru, 4 test; gagal), Browser `tests/Browser/FirstPageNoAccessFlowTest.php` (baru, 2 test; gagal). Log `storage/logs/orca/mt-t10-6-01-merah-*.log`.
- **F2:** lihat laporan `worker_done`; log `storage/logs/orca/mt-t10-6-01-*.log`. Tangkapan layar Admin tanpa cabang dan akun tanpa role (390/768/1440): `storage/logs/orca/mt-t10-6-01/m1006-*.png`; bukti grep `PlaceholderPattern`: `grep-placeholder-pattern.txt`.
- **Test lama yang harapannya berubah:** `DashboardEntryTest` "D-123, D-244 (3): admin tanpa cabang ... halaman kit dashboard" (baris ~28-33): `component('dashboard', false)` diperketat menjadi `component('dashboard')` + `reason`/`title`/`message` (dasar D-241 butir 1; disetujui orchestrator). Test "D-123: pengalihan mengikuti izin" tidak berubah.
- **Alur `/dashboard` (`Staff\DashboardController::entry`):** `viewAny Appointment` → redirect `staff.dashboard` (termasuk Admin dengan cabang, lingkup cabangnya, otomatis lewat paket izin D-242); `create Appointment` → beranda pasien (tidak berubah); selain itu halaman keterangan `dashboard` dengan props `{reason, title, message}`. `reason` dari method privat `noAccessReason`: `isAdminWithoutBranch()` → `no_branch`; tanpa role → `no_role`; selain itu (berperan tetapi tanpa izin halaman) → `no_access`. `Gate::before` (D-244) sudah menolak semua kemampuan Admin tanpa cabang sehingga jatuh ke halaman keterangan tanpa kode tambahan; halaman itu tidak membuka apa pun (`/staff/dashboard` tetap 403).
- **Kebutuhan perubahan dokumen bersama:**
  - `design/06-screens.md`: tambah/ubah baris `dashboard` (halaman keterangan, OQ-28, D-241 butir 1, D-244 P1): judul + satu kalimat + satu tautan "Pengaturan akun" (outline, tanpa tombol utama; `h-11 md:h-10`, penuh lebar di ponsel); h1 ≥1024px, <1024px judul di top bar (breadcrumb, D-46); tanpa data lain. Teks (dari `lang/id/dashboard.php`): `no_branch` "Belum ada cabang" — "Akun Anda belum ditetapkan ke cabang. Hubungi Superadmin."; `no_role` "Belum ada peran" — "Akun Anda belum memiliki peran. Hubungi Superadmin."; `no_access` "Belum ada akses" — "Akun Anda belum memiliki akses ke halaman ini. Hubungi Superadmin." **Teks usulan disetujui orchestrator (judul semua kasus dan kasus `no_access`), dilaporkan ke user;** kalimat `no_branch`/`no_role` dari spec MT-T10.6-01.
  - `03-system-design.md` §2.2 (pintu `/dashboard`, D-123/D-136): tambahkan cabang ketiga — props halaman `dashboard` `{reason: 'no_branch'|'no_role'|'no_access', title: string, message: string}`; Admin dengan cabang → `staff.dashboard`.
  - `app/Http/Controllers/Staff/DashboardController.php` docblock sudah diperbarui; komponen kit `PlaceholderPattern` (`resources/js/components/ui/placeholder-pattern.tsx`) dihapus (hanya dipakai halaman kit lama; grep `feature-m11`, `staging`, `feature-m10`, working tree jalur M10 = 0 pemakai lain). `app-sidebar.tsx` tidak diubah (item "Dashboard" Admin tanpa cabang menuju `/dashboard` kini halaman keterangan, D-247).
- **Catatan lain untuk orchestrator:** halaman galat `errors/show` untuk pengguna login (kerangka aplikasi) merender h1 sendiri; halaman baru ini memakai pola D-46 (h1 hanya ≥1024px, judul di top bar via `setLayoutProps`) agar tidak ada dua h1 — pola yang sama mungkin perlu ditinjau untuk `errors/show` saat MT-T11.9-01.
