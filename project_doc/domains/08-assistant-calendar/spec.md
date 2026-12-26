# Kalender asisten — spesifikasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa yang dilakukan dashboard kalender asisten, siapa yang memakainya, aturan apa yang berlaku, dan istilah apa yang dimaksud. |
| Sumber kebenaran | `app/Models/User.php` (`usesAssistantCalendar`), `app/Support/AssistantCalendarData.php`, `app/Http/Resources/AssistantCalendarResource.php`, `resources/js/pages/staff/assistant-dashboard.tsx`, `resources/js/components/assistant-calendar/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [ui-calendar-grid.md](ui-calendar-grid.md), [ui-panels.md](ui-panels.md), [tests.md](tests.md), [../04-booking/spec.md](../04-booking/spec.md), [../05-queue/spec.md](../05-queue/spec.md), [../06-clinical-records/spec.md](../06-clinical-records/spec.md), [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md), [../02-access-organization/spec.md](../02-access-organization/spec.md) |

## 1. Batas domain

**Termasuk**

- Halaman `staff/assistant-dashboard`: kalender per jam untuk asisten, berisi kolom (per dokter atau per hari), sumbu jam, pita sesi, kotak janji temu, kotak menunggu, dan blok Tidak tersedia/Cuti.
- Panel bertumpuk di atas kalender: daftar pasien sesi, detail pendaftaran, wizard catatan pemeriksaan, riwayat kunjungan, walk-in.
- Dialog "Pindahkan" dan drag kotak janji temu.
- Dua route JSON panel (`staff.calendar.appointments.show`, `staff.calendar.appointments.visit-history`) dan props kalender.
- Penyegaran data berkala halaman kalender dan jam lokal kalender.

**Tidak termasuk (milik domain lain; kalender hanya memanggil atau menautkan)**

| Hal | Pemilik |
|---|---|
| Persetujuan dan penolakan, pembatalan petugas, ubah jadwal, walk-in (form, validasi, nomor referensi, pencarian pasien dan akun keluarga) | [../04-booking/spec.md](../04-booking/spec.md); pencarian pasien lintas klinik: [../01-auth-account/spec.md](../01-auth-account/spec.md) |
| Check-in, panggil, selesai, tidak hadir, pulihkan, urut ulang antrean, aturan status antrean | [../05-queue/spec.md](../05-queue/spec.md) |
| Catatan medis, visibilitas bagian catatan, permintaan perubahan, delegasi edit, lampiran, riwayat kunjungan kanonik | [../06-clinical-records/spec.md](../06-clinical-records/spec.md) |
| Sesi, jadwal praktik, cuti (`schedule_exceptions`), kuota, toleransi terlambat | [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) |
| Peran, izin, penugasan asisten, cakupan dokter dan cabang | [../02-access-organization/spec.md](../02-access-organization/spec.md) |
| Dashboard dokter dan admin (`staff/dashboard`: kartu angka dan daftar sesi), halaman Persetujuan | [../04-booking/spec.md](../04-booking/spec.md) |
| Pemberitahuan ke pasien saat jadwal dipindah atau dibatalkan petugas | [../09-notifications/spec.md](../09-notifications/spec.md), [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) |
| Aturan polling umum, aturan `usePolling` | [../../02-architecture.md](../../02-architecture.md) §Polling, [../../05-code-style.md](../../05-code-style.md) |

## 2. Peran yang terlibat

| Peran | Hubungan dengan kalender |
|---|---|
| Asisten (`assistant`) yang bukan `doctor`, `admin`, atau `superadmin` | Satu-satunya pemakai halaman kalender. Hanya pasangan dokter dan cabang dari undangan yang penugasannya aktif. |
| Dokter, Admin cabang, Superadmin | Memakai `staff/dashboard` (bukan kalender). |
| Akun ganda (asisten sekaligus dokter atau admin) | Memakai `staff/dashboard`. Pilihan halaman untuk akun ganda: lihat §8 ([OQ-68](../../09-open-items.md#oq-68)). |
| Pasien | Tidak punya akses. |

Sumber pemilihan varian: `app/Models/User.php:149–152`; rincian izin dan cakupan: [backend.md](backend.md) §1 dan §4.

## 3. Kebutuhan

Kalender tidak punya ID kebutuhan sendiri di PRD. Kebutuhan PRD yang dipenuhi lewat kalender (ID lama dipertahankan):

| ID PRD | Isi singkat | Cara kalender memenuhinya |
|---|---|---|
| PRD §11.2 Dashboard asisten | Komponen dashboard asisten: persetujuan, walk-in, dashboard antrean, catatan dan lampiran, permintaan perubahan | Kalender menjadi halaman pertama asisten; tiap aksi memanggil aturan domain pemilik (§4.7) |
| BOOK-17 | Dashboard petugas menampilkan pengingat pendaftaran yang belum diputuskan, terutama sesi hari ini atau yang berjalan | Tombol "N menunggu" dan kotak menunggu di pita sesi (§4.6) |
| QUEUE-02 | Asisten dapat mengubah urutan antrean dan mencatat alasan | Drag dalam sesi, dan mode "Atur urutan" di panel daftar sesi; alasan wajib (§4.8) |
| MED-04, MED-06, MED-08 | Asisten tanpa delegasi mengajukan perubahan; dengan delegasi hanya mengubah bidang yang didelegasikan; visibilitas bagian catatan | Wizard catatan pemeriksaan (§4.10) |
| MED-11 | Riwayat kunjungan tersusun per pasien, dokter, dan tanggal | Panel riwayat kunjungan (§4.11) |
| REPORT-01 | Dashboard operasional menampilkan daftar sesi, antrean, dan rekap harian | Untuk asisten: kalender dan rekap "N janji temu" (§4.1). Pemetaan per peran lengkap: [../10-reports-audit/spec.md](../10-reports-audit/spec.md) |
| NFR-01 | Berfungsi di ponsel dan desktop | Tanpa gulir mendatar pada halaman di 390, 768, 1440 px ([ui.md](ui.md) §6) |
| LIVE-06 | Indikator jujur saat data tidak segar | Baris kesegaran sebaris di bawah toolbar (§4.12) |
| TC-36 | Akses lewat ID URL di luar cakupan dokter dan cabang tidak membocorkan data | JSON panel mengikuti izin dan cakupan ([backend.md](backend.md) §4) |

## 4. Aturan bisnis

### 4.1 Pemilihan halaman dan rekap

1. `GET staff/dashboard` menampilkan `staff/assistant-dashboard` bila `User::usesAssistantCalendar()` benar; selain itu `staff/dashboard`.
2. Halaman pertama berbeda per peran: dokter dan admin melihat kartu angka dan daftar sesi; asisten melihat kalender dengan rekap "N janji temu" (jumlah pendaftaran pada tampilan yang terbuka, `calendar.appointment_count`).

### 4.2 Parameter tampilan

| Parameter | Nilai | Bawaan |
|---|---|---|
| `date` | tanggal `Y-m-d` di zona sumbu; lampau dan mendatang diterima | hari ini |
| `view` | `day` (Hari) atau `week` (Minggu) | `day` |
| `doctor_id` | dokter dalam cakupan | Hari: semua dokter; Minggu: dokter pertama dalam cakupan |

- Hari: satu kolom per dokter dalam cakupan. Minggu: tujuh kolom (Senin sampai Minggu) untuk satu dokter.
- Ubah tanggal, tampilan, atau dokter = kunjungan Inertia ke `staff.dashboard`; nilai bawaan tidak ditulis ke URL ([ui.md](ui.md) §2.2 Toolbar).
- Ponsel (< 768 px) pada tampilan Hari menampilkan satu dokter per layar: tanpa dokter terpilih, kolom disaring di klien ke dokter pertama (`assistant-dashboard.tsx` `visibleCalendar`).
- Validasi: [backend.md](backend.md) §2.

### 4.3 Sumbu dan zona

1. Zona sumbu = zona cabang pertama (urut `branch_id`) dalam cakupan; tanpa praktik memakai `config('clinic.timezone')`.
2. Jam pada pita dan kotak ditulis di zona cabangnya sendiri; singkatan zona ditambahkan bila berbeda dari zona sumbu.
3. Sumbu dari server: awal = jam mulai sesi paling awal dibulatkan ke bawah, akhir = jam selesai sesi paling akhir dibulatkan ke atas; tanpa sesi `8–17`.
4. Tampilan Hari menghitung ulang sumbu di klien dari kolom yang tampil saja (awal dan akhir dibulatkan ke jam sesi pertama dan terakhir kolom tampil), tanpa menambah jam; tampilan Minggu memakai sumbu server.
5. Skala tetap 80 px per jam (`CALENDAR_HOUR_PX = 80`, token `--calendar-hour-height`, `resources/css/app.css:250`). Isi yang tidak muat tidak menaikkan skala; ditangani aturan muat ([ui-calendar-grid.md](ui-calendar-grid.md) §3.1 Aturan muat).
6. Sesi non-batal yang beririsan dengan hari kolom ikut tampil; sesi lintas tengah malam tampil di kedua hari dengan penanda berlanjut.

### 4.4 Isi pita sesi

1. Kotak berantrean = pendaftaran berstatus Terdaftar, Menunggu, Sedang Diperiksa, Terlambat, Selesai, atau Tidak Hadir; diurut `sort_order` lalu `id` (sama dengan layar Antrean, [../05-queue/spec.md](../05-queue/spec.md) §4). Nomor yang tampil tetap `queue_number`.
2. Kotak menunggu = pendaftaran Menunggu Persetujuan; diurutkan menurut waktu daftar (`created_at` lalu `id`) dan ditampilkan sesudah kotak berantrean.
3. Ditolak dan Dibatalkan tidak tampil.
4. Kotak tampil tanpa gulir di dalam pita. Kotak yang tidak muat dilipat menjadi tombol teks "+N lainnya" yang membuka panel daftar sesi.
5. Sesi tanpa satu kotak pun (kosong; kotak menunggu dihitung sebagai kotak) tidak tampil saat diam. Saat drag, sesi kosong yang menjadi tujuan sah muncul samar sebagai sasaran lepas dan hilang lagi bila drag dibatalkan. Sesi yang hanya berisi kotak menunggu atau pasien berstatus akhir tetap tampil.
6. Di luar sesi: blok "Tidak tersedia"; hari dengan pengecualian jadwal: blok "Cuti · {cabang}" beserta alasan. Teks "istirahat" tidak ada ([OQ-66](../../09-open-items.md#oq-66), [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md)).
7. Jumlah kuota pada label pita menyebut jam sesi dan `filled/capacity`; label "N pasien" selalu menyebut jumlah.

### 4.5 Tampilan status

Warna, ikon, dan label status pada kotak: §5. Teks status pada satu pita seragam: bila teks status tidak muat pada salah satu kotak sesi itu, semua kotak sesi itu menyembunyikan teks status pada pita. Ikon status dan penanda di kanan mengikuti [aturan kotak janji temu](ui-calendar-grid.md#34-kotak-janji-temu). Teks status tetap ada di `title`, `aria-label`, serta panel.

### 4.6 Kotak menunggu persetujuan

1. Kotak menunggu bergaris putus-putus, tanpa nomor antrean, dengan badge "Belum disetujui". Tidak dapat diseret.
2. Kotak dari permintaan pindah jadwal pasien (`is_reschedule_request`) bertanda "Pindah jadwal"; panel detailnya menampilkan jadwal lama ([ui-panels.md](ui-panels.md) §3.10).
3. Di desktop, saat hover atau fokus, badge berganti tombol ikon Setujui dan Tolak bila diizinkan; di ponsel aksi ada di kaki panel detail.
4. Setujui dan Tolak memanggil route domain 04 ([backend.md](backend.md) §1); Tolak membuka dialog alasan (komponen `RejectDialog`).
5. Pengingat BOOK-17: tombol "N menunggu" di toolbar tampil bila N > 0 dan menuju halaman Persetujuan; tidak ada banner di atas kalender. Aturan hitung N milik [../04-booking/spec.md](../04-booking/spec.md).
6. Persetujuan hanya bila sesi terbuka dan belum selesai (`AppointmentSession::isOpenForApproval()`).

### 4.7 Aksi dari kalender

Kalender tidak memiliki aksi sendiri; setiap aksi memanggil route domain pemilik ([backend.md](backend.md) §1). Aksi yang tersedia ditentukan server per pendaftaran (`actions`, [backend.md](backend.md) §5).

| Aksi | Tempat di kalender |
|---|---|
| Setujui, Tolak | kotak menunggu, panel daftar sesi, panel detail |
| Check-in, Panggil, Tandai Tidak Hadir, Pulihkan ke antrean, Batalkan pendaftaran | dropdown Status di panel detail |
| Selesai | tombol besar di kaki panel detail, aktif hanya bila `actions.complete`; bila nonaktif, keterangan dari server (`actions.complete_reason`) |
| Pindahkan… (urut ulang atau pindah sesi) | kaki panel detail dan baris panel daftar sesi |
| Daftarkan walk-in | §4.9 |
| Isi atau edit catatan pemeriksaan | kaki panel detail; rel ikon "Lampiran" membuka langkah 3 |
| Buka halaman kunjungan, Profil pasien | tautan hanya bila Policy mengizinkan (`visit_url`, `patient_url`) |

Alasan tombol Selesai nonaktif ditentukan server dari status atau Policy; kelengkapan catatan medis tidak diuji.

Aturan antrean (pemilik aturan: [../05-queue/spec.md](../05-queue/spec.md); kalender hanya menampilkan tombol dan pesan server). Butir 1 sudah diterapkan (hari sesi: D-635, D-636; pindah jadwal dan Batalkan pasien tersisa: PK-38, D-696, D-697); butir 2 sudah diterapkan di server (D-638):

1. **Hari sesi dan sesi lewat.** Detail kalender mengikuti [hari sesi menurut Antrean](../05-queue/spec.md#hari-sesi-dan-sesi-dibatalkan), termasuk perpanjangan sampai `ends_at` pada sesi yang melintasi tengah malam. Check-in, Panggil, Pulihkan dan Tandai Tidak Hadir mengikuti batas hari sesi. Semua aksi antrean ditolak untuk sesi Dibatalkan.
   - Pada sesi lewat, status pasien tersisa Terdaftar, Terlambat, atau Menunggu tidak diubah otomatis. Kartu "perlu ditangani", detail kalender, dan halaman detail pendaftaran hanya menawarkan **Tandai Tidak Hadir** dan **Pindah jadwal** untuk pasien tersebut, sesuai izin. Tandai Tidak Hadir adalah pengecualian dari batas hari sesi. Pindah jadwal mengikuti [aturan Pendaftaran, termasuk alasan wajib](../04-booking/spec.md#47-ubah-jadwal) dan [pemberitahuan ke pasien](../04-booking/spec.md#410-pemberitahuan-ke-pasien-aksi-mana-yang-memicu). Check-in, Panggil, Selesai, Pulihkan, Batalkan dan urut ulang tidak ditawarkan untuk kelompok ini.
   - Pasien Sedang Diperiksa tetap dapat ditandai Selesai dari detail sesuai [aturan sesi lewat](../05-queue/spec.md#sisa-pasien-setelah-sesi-lewat) dan [aturan pemeriksaan aktif](../05-queue/spec.md#satu-pemeriksaan-aktif-per-dokter-dan-per-pasien).
   - Keadaan kode sekarang: `CalendarAppointmentDetailResource` memakai `EnsureSessionAllowsQueueAction` (predikat yang sama dengan penjaga di Action antrean) untuk flag `check_in`, `call`, `restore` (hanya pada hari sesi), `mark_no_show` (hari sesi, atau pasien Terdaftar, Terlambat, Menunggu setelah sesi lewat), serta mematikan semua flag antrean (`check_in`, `call`, `complete`, `mark_no_show`, `restore`, `reorder`) pada sesi Dibatalkan, dengan alasan Selesai nonaktif "Sesi ini sudah dibatalkan." bagi pasien yang belum selesai (D-636). PK-38 (D-696, D-697): flag `cancel` bernilai false bagi pasien tersisa setelah sesi lewat (predikat `EnsureSessionAllowsQueueAction::isRemainingAfterPassed`), flag `reschedule` mengikuti `RescheduleAppointment::staffMayMove` sehingga pasien Menunggu pada sesi lewat boleh dipindah, dan flag `reorder` bernilai false pada sesi yang sudah lewat. Flag kotak di `AssistantCalendarResource` ikut aturan yang sama: `can_reorder` sesi dan kotak mati setelah sesi lewat, `can_reschedule` kotak memakai `staffMayMove`. JSON detail membawa kunci kondisional `no_show_notice` (kalimat server bagi pasien tersisa, D-699) yang dipakai dialog Tandai Tidak Hadir. Batas yang tersisa: `ReorderQueue` di server belum menolak urut ulang pada sesi lewat; tombol sudah tidak ditawarkan, dan penolakan server dicatat di [09-open-items.md](../../09-open-items.md#pekerjaan-kode-terpisah).
2. **Panggil.** Panggil ditolak selama dokter itu masih punya pasien Sedang Diperiksa di sesi mana pun, dan ditolak bila pasien itu sedang diperiksa di sesi lain (cabang mana pun); pesan penolakan menyebut pasien yang tertinggal beserta sesinya, atau cabang tempat pasien sedang diperiksa (teks persis: [Antrean backend §7](../05-queue/backend.md#7-kode-galat--pesan)), dan tampil di kalender apa adanya dari server, tanpa ditulis ulang di klien. Keadaan sekarang: sudah diterapkan di server (D-638). `actions.call` tetap hanya memeriksa pasien Sedang Diperiksa di sesi yang sama (`CalendarAppointmentDetailResource.php:94,99`), jadi penolakan lintas sesi muncul saat Panggil ditekan sebagai galat 422 kunci `status`. Galat respons aksi status disimpan di `errors` hook `resources/js/components/assistant-calendar/panels/use-status-actions.ts:51,78` dan tampil sebagai `Alert` `danger` di panel detail: `panelError` mengambil galat pertama dari `errors` (`resources/js/components/assistant-calendar/panels/appointment-detail-panel.tsx:180–181`) dan dirender di `:207–211`; test `appointment-detail-panel.test.tsx` ('galat 422 aksi tampil sebagai alert danger di panel'). Halaman antrean menampilkan `errors.status` pada alert di atas tabel (`resources/js/pages/staff/queue/show.tsx:361–363`, `:581–586`).

### 4.8 Drag dan Pindahkan

1. Arti memindahkan kotak: dalam sesi yang sama = urut ulang antrean (`queue.reorder`); ke sesi lain = pindah jadwal (`appointments.reschedule`, membuat pendaftaran pengganti di akhir antrean sesi tujuan dan membatalkan pendaftaran asal).
2. Yang boleh diurut ulang: Terdaftar, Menunggu, Terlambat (`ReorderQueue::REORDERABLE_STATUSES`) dengan izin `queue.manage`, hanya pada sesi yang belum lewat (D-696). Yang boleh dipindah petugas: Terdaftar, Terlambat (`RescheduleAppointment::STAFF_MOVABLE_STATUSES`), dan pasien tersisa setelah sesi lewat termasuk Menunggu (`staffMayMove`, D-697), bukan dokter murni, dan tanpa pengganti `pending_approval`. Kotak dapat diseret (`can_drag`) bila salah satunya benar.
3. Tujuan sah: sesi yang sama bila kotak dan sesi boleh diurutkan; sesi lain bila kotak boleh dipindah dan sesi tujuan `move_target.available` (terbuka, belum selesai, ada sisa kuota, izin ada). Tujuan penuh, ditutup, lampau, atau di luar cakupan ditandai terlarang dan tidak menyala saat drag.
4. Lepas di tujuan sah membuka dialog Pindahkan. Di dialog kalender alasan wajib diisi (kolom wajib, maksimal 255 huruf) untuk urut ulang dan untuk pindah jadwal; urut ulang juga mewajibkan `reason` di server (`app/Http/Requests/Staff/ReorderQueueRequest.php:22`).
   - Alasan pindah jadwal wajib untuk petugas di semua jalur, termasuk halaman ubah jadwal (pemilik aturan: [../04-booking/spec.md](../04-booking/spec.md#47-ubah-jadwal)). Server menolaknya tanpa alasan (`app/Http/Requests/Staff/RescheduleAppointmentRequest.php:23`, 422 kunci `reason`), dan dialog di halaman ubah jadwal memakai kolom yang sama dengan dialog ini.
5. Tanpa drag: tombol "Pindahkan…" (panel detail, baris panel daftar sesi) menawarkan tujuan yang sama beserta tautan "Pilih tanggal lain" ke route `staff.walk-in.create` dengan `reschedule_appointment_id` (`resources/js/components/assistant-calendar/use-move-dialog.ts:128–130`). Pindah sesi memfokuskan dan menyorot kotak pengganti "Baru" selama 30 detik.
6. Mode "Atur urutan" di panel daftar sesi: drag atau tombol naik/turun, alasan wajib, mengirim seluruh id yang `can_reorder` ke `staff.queue.reorder`.
7. Server menolak pindah ke sesi yang tidak sah (422); panel menampilkan masalah dan sesi alternatif (maksimal 5).

**Pasien tersisa setelah sesi lewat (PK-38, D-696, D-697).** Pada pasien tersisa setelah sesi lewat, aturan §4.7 butir 1 juga berlaku untuk drag, dialog Pindahkan, dan Atur urutan: sesi yang sudah lewat tidak punya urut ulang (tombol "Atur urutan" tidak tampil, `can_reorder` false) dan pasien Menunggu boleh diseret atau dipindah ke sesi lain lewat dialog Pindahkan. Pindah jadwal mengikuti hak di [Pendaftaran](../04-booking/spec.md#47-ubah-jadwal). Server `ReorderQueue` belum menolak urut ulang pada sesi lewat; dicatat di [09-open-items.md](../../09-open-items.md#pekerjaan-kode-terpisah).

### 4.9 Keyboard pada kotak janji temu

1. Tab menuju satu kotak aktif di seluruh kalender (roving tabindex); panah atas/bawah dalam kolom, kiri/kanan ke kolom tetangga, Home/End ke ujung kolom.
2. Enter membuka panel detail pada semua kotak di luar drag.
3. Spasi pada kotak dengan `can_drag` mengambil kotak (mulai drag keyboard). Spasi pada kotak tanpa `can_drag` membuka panel detail (klik bawaan tombol): kotak Sedang Diperiksa, Selesai, Tidak Hadir, dan kotak menunggu persetujuan.
4. Saat drag keyboard: panah atas/bawah mengubah urutan dalam sesi asal, panah kiri/kanan memilih sesi tujuan sah lain; Spasi atau Enter melepas dan membuka dialog; Esc atau Tab membatalkan. Perubahan diumumkan lewat `aria-live`.
5. Cakupan test Browser untuk Spasi pada kotak tanpa `can_drag`: [tests.md](tests.md) §2.

### 4.10 Walk-in dari kalender

Panel walk-in memakai form dan route walk-in domain 04; panel hanya mengisi sesi, dokter, cabang, dan tanggal dari kalender ([../04-booking/spec.md](../04-booking/spec.md) untuk aturan walk-in).

Empat jalan menuju walk-in:

| Jalan | Letak | Hasil |
|---|---|---|
| Slot "Daftarkan" | di pita sesi yang memuat minimal satu kotak, di sisa ruang di bawah kotak bila sisa ruang muat; di desktop tampak saat hover atau fokus, di ponsel selalu tampak | membuka panel walk-in |
| Tombol teks "Daftarkan" | hanya desktop, di kepala pita atau sebaris bila sisa ruang tidak muat slot; tampak saat hover atau fokus | membuka panel walk-in |
| "Daftarkan pasien" | di panel daftar sesi (dibuka dari "+N lainnya" atau "N pasien") | membuka panel walk-in di atas daftar sesi |
| Menu samping "Daftar walk-in" | `nav-groups.ts` (`walkInNavItem`), muncul bagi peran harian dengan `can_walk_in` | membuka halaman terpisah `staff/walk-in/create`, bukan panel |

- Walk-in hanya tersedia bila sesi terbuka, belum selesai, ada sisa kuota, dan izin ada; alasan tidak tersedia dari server tampil saat hover atau fokus dan di `title`/`aria-label`.
- Di ponsel, pita yang berisi pasien tidak mendapat tombol teks "Daftarkan"; walk-in lewat slot bila muat, "+N" atau "N pasien" ke panel daftar sesi, atau menu samping.
- Sesi tanpa satu kotak pun tidak tampil saat diam (§4.4), sehingga walk-in ke sesi kosong hanya lewat menu samping "Daftar walk-in".
- Hasil sukses menampilkan nomor antrean di panel yang sama; kotak baru disorot "Baru".

### 4.11 Wizard catatan pemeriksaan

1. Empat langkah memakai isian rekam medis yang ada, tanpa odontogram dan tanpa tabel baru: (1) Keluhan & Pemeriksaan (`complaint`, `findings`); (2) Diagnosis & Tindakan (`diagnosis`, `treatment`); (3) Obat & Lampiran (`medication`, lampiran); (4) Ringkasan, Rekomendasi & Visibilitas (`summary`, `recommendation`). Bagian `treatment` juga memuat pilihan tindakan dari bank: server mengirim pilihan yang berlaku dan, bila bagian itu boleh diisi atau diajukan, daftar pilihannya ([backend.md](backend.md) §5; aturan pilihan milik [../06-clinical-records/spec.md](../06-clinical-records/spec.md) §4.3).
2. Mode (dari server, [backend.md](backend.md) §4): `direct` (perubahan pada bagian yang boleh langsung disimpan dikirim lewat PATCH), `request_change` (semua perubahan dikirim ke dokter sebagai permintaan), `unavailable` (catatan belum ada dan tanpa delegasi).
3. Simpan berjalan berantai: PATCH catatan, lalu POST permintaan perubahan, lalu PUT visibilitas per bagian. Bila satu langkah gagal, rantai berhenti; yang sudah tersimpan tetap tersimpan dan galat tampil di tempat.
4. Alasan perubahan wajib bila ada perubahan yang dikirim sebagai permintaan.
5. Asisten tanpa delegasi tidak dapat membuat catatan pertama (wizard `unavailable`). Pembuatan catatan pertama oleh asisten: [OQ-67](../../09-open-items.md#oq-67), lihat §8.
6. Hak sunting klinis akun dokter sekaligus asisten melalui izin dokter pemberi (jalur asisten) disetujui dan diterapkan pada halaman kunjungan serta aksi simpan per kunjungan ([../06-clinical-records/spec.md](../06-clinical-records/spec.md) §4.4). Wizard kalender belum: `CalendarWizardResource` masih mendahulukan peran dokter (flag `direct_fields` berisi semua field), sedangkan simpanannya tetap ditolak di luar izin edit; bagian dari [OQ-68](../../09-open-items.md#oq-68), lihat §8.
7. Aturan delegasi, permintaan perubahan, visibilitas, dan lampiran milik [../06-clinical-records/spec.md](../06-clinical-records/spec.md).
8. **Cek versi simpanan.** Simpanan wizard ikut cek versi: klien mengirim versi yang dibuka (`record_version` pada JSON wizard, 0 bila catatan belum ada) sebagai `base_version`, dan server menolak bila versi berbeda. Aturan, kunci galat, dan teksnya milik [../06-clinical-records/spec.md](../06-clinical-records/spec.md) §4.18. Wizard memegang versi saat dibuka; memuat ulang detail karena unggah lampiran tidak menggantinya. Hanya langkah PATCH yang mengirimnya, dan jawaban PATCH tanpa `saved_version` yang cocok menghentikan rantai sebagai "belum pasti". Perilaku layar: [ui-panels.md](ui-panels.md) §3.11.

### 4.12 Riwayat kunjungan

Panel riwayat memuat hingga 10 kunjungan terbaru pasien (selain kunjungan pendaftaran yang dibuka) yang boleh dibaca petugas menurut lingkup klinis, tanpa catatan internal dan tanpa kontak. Data tiap kunjungan juga membawa nama pilihan tindakan yang berlaku. Setiap kunjungan tampil sebagai kartu. Aturan riwayat kanonik: [../06-clinical-records/spec.md](../06-clinical-records/spec.md).

### 4.13 Penyegaran data dan jam lokal

1. Halaman kalender memuat ulang props `calendar` dan `pendingApprovalsReminderCount` tiap 10 detik (`POLLING_INTERVAL_SLOW_MS`) lewat `router.reload` Inertia. Ini pengecualian dari `usePolling` karena reload Inertia tidak dapat dijeda oleh hook itu. Aturan umum polling: [../../02-architecture.md](../../02-architecture.md) §Polling dan [../../05-code-style.md](../../05-code-style.md).
2. Reload dijeda selama drag, dialog Pindahkan, dialog Tolak, dan penyimpanan panel; reload yang sedang berjalan dibiarkan selesai; tidak memuat saat tab tersembunyi; setelah aksi berhasil kalender dimuat ulang segera.
3. Data dinyatakan basi bila dua reload berturut-turut gagal atau data lebih tua dari tiga kali interval; baris kesegaran menampilkan keadaannya ([ui.md](ui.md) §5).
4. Jam lokal kalender (garis waktu sekarang dan gelembung jam) dihitung dari jam peramban dan diperbarui per menit di klien (`use-now-time.ts`); ini bukan data server dan tidak memakai `usePolling`. `usePolling` hanya untuk data dari server.
5. Panel detail dan riwayat dimuat saat dibuka lewat JSON; panel daftar sesi dan walk-in membaca sesi dari props terbaru dan menutup diri bila sesi hilang.

### 4.14 Keterlambatan, jadwal mundur, dan jam praktik terlewati

Aturan [jadwal mundur dan toleransi](../03-schedule-sessions/spec.md#jadwal-mundur) dimiliki Jadwal dan sesi. [Perilaku antrean](../05-queue/spec.md) dan [kartu pengingat](../04-booking/spec.md#413-dashboard-petugas) masing-masing dimiliki Antrean dan Pendaftaran. **Keadaan sekarang menurut kode:**

- Kalender tidak menghitung terlambat; status `late` datang dari domain antrean ([../05-queue/spec.md](../05-queue/spec.md)), yang memiliki rumus batasnya.
- Kotak Terlambat tampil sebagai kotak berantrean dengan label "Terlambat", ikon alarm, dan warna bahaya (`calendar-status.ts:68,78`).
- Kotak Terlambat boleh diurut ulang dan dipindah petugas (§4.8).
- Penanda Terlambat otomatis tidak berlaku untuk sesi Dibatalkan atau Ditutup (pemilik: [../05-queue/spec.md](../05-queue/spec.md); sudah diterapkan, D-637). Aksi bagi pasien Terlambat selama hari sesi dan setelah sesi lewat mengikuti §4.7.
- Panel detail Terlambat menyediakan Check-in, Tandai Tidak Hadir, Pulihkan ke antrean, dan Batalkan; keterangan "Selesai" nonaktif: "Pasien belum check-in." ([backend.md](backend.md) §5).
- Pengaturan toleransi pasien terlambat (pengaturan dokter) bukan bagian kalender ([../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md)).
- Dari dua pemeriksaan waktu di `AssistantCalendarResource.php:102–103`, props sesi membawa `is_running` (`:113`) dan `finished` dipakai untuk alasan `availability` (`:178`). Props sesi membawa `delay_minutes` dan detail pendaftaran membawa `session_delay_minutes`, sehingga pita sesi dan panel detail menampilkan penanda jadwal mundur (PK-30, D-717). Props sesi membawa `past_hours_unserved_count` dan detail membawa `session_past_hours_unserved_count`, sehingga pita sesi dan panel detail menampilkan penanda "Melewati jam praktik" (PK-37); kartu "perlu ditangani" sudah ada.

**Aturan yang disetujui** (semua sudah diterapkan di kode: butir 1 dan 2 PK-37 dan PK-30; butir 3 PK-37 dan kalimat terakhirnya PK-38; butir 4 PK-26 dan PK-38):

1. **Status Terlambat** tetap tampil seperti keadaan sekarang di atas; rumus batas Terlambat (ikut jadwal mundur dan toleransi) milik [../05-queue/spec.md](../05-queue/spec.md).
2. **Penanda jadwal mundur** tampil pada pita sesi dan panel detail selama tandanya aktif menurut [Jadwal dan sesi](../03-schedule-sessions/spec.md#jadwal-mundur). Kalender menyembunyikan penanda saat semua pasien selesai dilayani atau hari sesi berakhir. Pada sesi lintas tengah malam, kalender mengikuti [hari sesi yang diperpanjang](../05-queue/spec.md#hari-sesi-dan-sesi-dibatalkan) sampai `ends_at`. Asisten yang berhak dapat menghapus tanda kapan saja melalui [halaman antrean](../05-queue/spec.md#jadwal-mundur-di-antrean). Jadwal mundur tidak dapat dipasang pada sesi tanpa pasien ([aturan](../03-schedule-sessions/spec.md#jadwal-mundur)), sehingga sesi itu tidak punya penanda.
3. **Penanda "Melewati jam praktik, N pasien belum dilayani"** tampil pada pita dan panel detail selama sesi memenuhi [aturan penanda milik Antrean](../05-queue/spec.md#lewat-jam-praktik). Setelah hari sesi berakhir, pasien tersisa ditampilkan melalui kartu "perlu ditangani" menurut [aturan Antrean](../05-queue/spec.md#sisa-pasien-setelah-sesi-lewat).
4. **Kartu "perlu ditangani"** tampil di kalender asisten bagi pemegang `schedules.manage` dalam lingkup praktiknya. Kartu yang sama memuat sesi berpasien yang terdampak perubahan jadwal dan pasien yang tersisa setelah sesi lewat; jenis pasien tersisa di dalam kartu ini tetap dibatasi hak antrean (`queue.manage`) dan tidak membuka kartu bagi pengguna tanpa `schedules.manage` (D-529). Isi kartu, hak aksi dan kapan baris keluar mengikuti [Pendaftaran](../04-booking/spec.md#413-dashboard-petugas).
5. Tempat penanda dan kartu: pita sesi di [ui-calendar-grid.md](ui-calendar-grid.md) §3.1, panel detail di [ui-panels.md](ui-panels.md) §3.10, kartu di [ui.md](ui.md) §2.11. Rincian tampilan penanda jadwal mundur: D-717; rincian penanda lewat jam praktik di pita dan di panel detail: keputusan di §7.

## 5. Status & transisi

Kalender tidak mengubah status; transisi milik [../05-queue/spec.md](../05-queue/spec.md) dan [../04-booking/spec.md](../04-booking/spec.md). Tampilan status di kalender (`calendar-status.ts`, label dari `AppointmentStatus::label()` di server):

| Status (`value`) | Label | Warna kotak (token) | Ikon | `can_reorder` | `can_reschedule` | `can_drag` |
|---|---|---|---|---|---|---|
| Menunggu Persetujuan (`pending_approval`) | Belum disetujui (badge) | kotak menunggu: latar kartu, garis putus-putus | jam pasir | tidak | tidak | tidak |
| Terdaftar (`registered`) | Terdaftar | `info-soft` | jam | ya | ya | ya |
| Menunggu (`waiting`) | Menunggu | `warning-soft` | jam pasir | ya | tidak | ya |
| Sedang Diperiksa (`in_service`) | Sedang Diperiksa | `primary-soft` (nama tebal, ikon `primary-active`) | stetoskop | tidak | tidak | tidak |
| Terlambat (`late`) | Terlambat | `danger-soft` | alarm | ya | ya | ya |
| Selesai (`completed`) | Selesai | `success-soft` | centang | tidak | tidak | tidak |
| Tidak Hadir (`no_show`) | Tidak Hadir | netral (`muted`) | orang dicoret | tidak | tidak | tidak |
| Ditolak, Dibatalkan | tidak tampil | - | - | - | - | - |

Nilai kolom `can_*` berlaku bila izin ada (§4.8); sumber: `tests/Feature/Calendar/AssistantCalendarV2Test.php:72–79`. Warna Terlambat dan Tidak Hadir di kalender khusus kalender; badge status di halaman lain memakai peta bersama ([../../design/04-components/](../../design/04-components/README.md)).

## 6. Istilah & enum

Indeks istilah di README menautkan ke bagian ini.

| Istilah | Definisi |
|---|---|
| Kalender sesi (asisten) | Dashboard khusus asisten murni: kolom per dokter (Hari) atau per hari (Minggu), sumbu jam, dan sesi di atas grid. Halaman `staff/assistant-dashboard`. |
| Pita sesi | Rentang jam satu sesi di kolom, tanpa permukaan (tanpa latar, garis, radius, atau bayangan). Memuat satu label kecil "09.30–10.00 · 5/5" di atas kotak pertama, kotak janji temu, dan tombol teks. |
| Kotak janji temu | Satu pendaftaran berantrean sebagai kotak satu baris di pita sesi: ikon status, nomor antrean, nama, penanda dan teks status; diurut `sort_order`. |
| Kotak menunggu | Pendaftaran `pending_approval` di pita sesi: kotak berlatar kartu dengan garis putus-putus, badge "Belum disetujui", tanpa nomor antrean, dengan aksi Setujui dan Tolak; tidak dapat diseret. |
| Tombol teks "+N lainnya" | Ringkasan kotak yang tidak muat: "+3 lainnya"; kolom sempit atau ponsel "+3"; sesi terlalu pendek "5 pasien". Membuka panel daftar pasien sesi. |
| Label kiri sesi | Label "16.00 · 5/5" (jam mulai dan kuota) di kiri kotak pertama bila kepala di atas kotak tidak muat, mis. sesi 30 menit. |
| Panel daftar pasien sesi | Panel bertumpuk berisi semua kotak satu sesi, "Daftarkan pasien", dan mode "Atur urutan". |
| Pindahkan (kalender) | Memindah kotak: dalam sesi = urut ulang antrean; ke sesi lain = pindah jadwal dengan pendaftaran pengganti; lewat drag atau tombol "Pindahkan…", selalu dengan dialog konfirmasi dan alasan. |
| Penanda pengganti menunggu | Boolean `has_pending_replacement` dari query pendaftaran kalender (`withExists('pendingReplacement')`), dibaca `AssistantCalendarResource` untuk `can_reschedule`. Relasi pengganti: [../04-booking/data.md](../04-booking/data.md). |
| Sumbu jam / zona sumbu | Garis waktu vertikal kalender dalam satu zona (zona cabang pertama dalam cakupan); jam pada kotak tetap zona cabangnya. |
| Tidak tersedia / Cuti | Ruang di luar sesi (bergaris) dan hari dengan `schedule_exceptions` beserta alasan. |
| Garis waktu sekarang | Garis 1 px dan gelembung jam di kalender untuk hari ini, digambar di belakang kotak. |
| Panel bertumpuk | Panel melayang dari kanan yang dapat bertumpuk: detail, lalu wizard, lalu riwayat; atau daftar sesi lalu detail atau walk-in; hanya tepi panel lama terlihat sebagai "intip". |
| Panel detail | Ringkasan pendaftaran, dropdown status, tombol catatan pemeriksaan, tombol "Selesai", dan pintu ke kunjungan. |
| Wizard pemeriksaan | Pengisian catatan pemeriksaan empat langkah di panel. |
| Panel riwayat kunjungan | Hingga 10 kunjungan sebelumnya pasien (tanpa catatan internal), tiap kunjungan sebagai kartu. |
| Panel walk-in | Pendaftaran walk-in dari pita sesi atau panel daftar sesi, memakai form walk-in domain 04. |

Enum milik domain ini:

| Enum | Nilai | Catatan |
|---|---|---|
| Tampilan kalender (`view`) | `day` ("Hari"), `week` ("Minggu") | `app/Http/Requests/Staff/AssistantCalendarRequest.php` |
| Mode wizard (`wizard.mode`) | `direct`, `request_change`, `unavailable` | `CalendarWizardResource` |
| Langkah wizard | 1 Keluhan & Pemeriksaan; 2 Diagnosis & Tindakan; 3 Obat & Lampiran; 4 Ringkasan & Visibilitas (judul penuh langkah 4: "Ringkasan, Rekomendasi & Visibilitas") | `panels/exam-stepper.tsx` |
| Jenis panel | `detail`, `wizard`, `history`, `walk-in`, `session-list` | `panels/panel-layer.tsx` |

Enum status pendaftaran (`AppointmentStatus`) dan sumber pendaftaran (`AppointmentSource`: "Online", "Langsung (petugas)", singkat "Online" dan "Langsung") dimiliki [../04-booking/spec.md](../04-booking/spec.md) §6; label sesi (`state_label`): [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md).

## 7. Keputusan & alasan

Format: `D-xx — alasan`.

- D-306 — Dashboard asisten berupa kalender per jam supaya posisi dan lama sesi terlihat tanpa menambah kolom jam pada janji temu.
- D-307 — Kalender khusus asisten murni; dokter, admin, Superadmin, dan akun ganda tetap memakai dashboard lama karena peran itu sudah memiliki tampilan sendiri.
- D-308 — Wizard memakai isian rekam medis yang ada tanpa odontogram dan tabel baru, supaya kalender tidak menduplikasi data klinis.
- D-309 — Klik ruang sesi yang masih punya kuota membuka walk-in dengan sesi dan dokter terisi, supaya petugas tidak mencari ulang sesi.
- D-310 — Panel melayang bertumpuk dengan rel ikon kiri, JSON dimuat saat dibuka, dan di luar sesi ditandai "Tidak tersedia" atau "Cuti", karena data istirahat tidak ada.
- D-311 — Zona sumbu, cakupan praktik, riwayat maksimal 10 kunjungan tanpa catatan internal, dan tidak ada route aksi baru, supaya kontrak data satu dan privasi terjaga.
- D-312 — Teks stepper dan keputusan interaksi serta aksesibilitas hasil tinjauan kalender dipakai apa adanya.
- D-313 — Satu pasien satu kotak satu baris tanpa gulir dalam sesi, dengan kelebihan dilipat ke tombol jumlah, supaya kalender tetap padat dan terbaca.
- D-314 — Skala jam tetap 80 px per jam dari satu token, supaya sekitar delapan jam terlihat di 1440×900 dan isi tidak menaikkan skala.
- D-315 — Pendaftaran menunggu tampil sebagai kotak dengan Setujui/Tolak dan banner BOOK-17 dihapus, karena pending sudah terlihat di grid.
- D-316 — Drag dengan `@dnd-kit`; dalam sesi = urut ulang, ke sesi lain = pindah jadwal, selalu dengan dialog alasan, "Pindahkan…" sebagai alternatif tanpa drag, dan reload dijeda selama drag.
- D-317 — Kotak berantrean diurut `sort_order` lalu `id` seperti layar Antrean, dan panel daftar sesi menyediakan urut ulang, supaya hasil drag dan "Atur urutan" sama di kedua layar.
- D-318 — Kotak ringkas tanpa hiasan dan tanpa chip sumber, supaya baris tidak penuh; sumber hanya di `aria-label` dan panel.
- D-319 — Toolbar satu baris mulai 1280 px, judul `h1` hanya untuk pembaca layar, dan ponsel satu dokter per layar, supaya muat di 390 px.
- D-320 — Stepper membedakan langkah selesai dan aktif dengan token warna dan gerak, supaya kemajuan terlihat.
- D-321 — Riwayat berupa kartu dengan tanggal di kiri dan celah 12 px antar-panel bertumpuk, supaya panel di bawah tetap terbaca.
- D-323 — Kotak menunggu dari permintaan pindah jadwal bertanda "Pindah jadwal" dan panelnya menampilkan jadwal asal, supaya petugas tahu konteks persetujuan.
- D-324 — Rincian pelaksanaan kalender (kontrak dan token) melengkapi drag, kotak menunggu, dan stepper.
- D-325 — Aturan muat pita, panel detail yang ikut berpindah ke pendaftaran pengganti sesudah Pindahkan, kolom Minggu `min-w-36` (144 px), dan penyangga tombol keyboard `bufferEarlyKeys` ditetapkan supaya isi pita deterministik dan tujuh kolom Minggu muat di 1440 px.
- D-326 — Hasil interaksi yang terlipat di "+N" disorot dan difokuskan, tombol keyboard drag disaring, dan toolbar Minggu menampilkan judul rentang utuh.
- D-327 — Tombol tanggal ponsel memiliki nama aksesibel lengkap agar teks tampak termasuk dalam namanya.
- D-328 — Sesi kosong tidak ditampilkan dan muncul samar hanya saat menyeret, supaya kalender lega.
- D-329 — Sesi samar berbaris putus-putus dan judul ponsel mengikuti ruang yang tersedia.
- D-360 — Kotak janji temu langsung di grid tanpa wadah pita, supaya paling mirip referensi pilihan user.
- D-361 — Garis jam dan pembatas kolom 1 px dengan jarak kotak 4 px, supaya grid bersih.
- D-362 — Label jam dan kuota kecil di atas kotak pertama, supaya sesi tanpa permukaan tetap terbaca.
- D-363 — Peta warna status khusus kalender (biru Terdaftar, kuning Menunggu, hijau Selesai) supaya oranye `--primary` hanya menandai satu status.
- D-364 — Sedang Diperiksa memakai tint `primary-soft`, nama tebal, dan tanpa garis kiri, supaya menonjol tanpa hiasan.
- D-365 — Kotak menunggu berlatar kartu dan garis putus-putus tanpa nomor, satu-satunya kotak bergaris.
- D-366 — Kelebihan pasien memakai tombol teks ghost, supaya ruang nama pasien terjaga di kolom sempit.
- D-367 — Slot "Daftarkan" tampak saat hover atau fokus di desktop, supaya grid tidak penuh tombol.
- D-368 — Tujuan drag sah diberi tint dan cincin, tujuan terlarang tidak menyala, supaya petugas melihat tujuan sah.
- D-369 — Garis waktu sekarang 1 px di belakang kotak, supaya teks kotak tidak tercoret.
- D-370 — Blok Tidak tersedia dan Cuti selebar kolom dengan label kecil, tanpa chip berlatar.
- D-371 — Aturan muat deterministik `fitSessionBoxes` menghitung ruang dari kepala, padding, sela, kotak, dan kontrol, supaya isi tidak melebihi sesi.
- D-372 — Setiap sesi yang tampak menyebut jam dan kuota (label kiri bila kepala tidak muat), karena sesi 30 menit hanya setinggi 40 px.
- D-373 — Ponsel memakai "+N" ringkas dengan nama aksesibel lengkap, supaya nama pasien mendapat ruang.
- D-374 — Kotak sempit memakai `title` nama dan status, tombol "+N" rata kiri, dan sesi tanpa `overflow-hidden`, supaya cincin fokus tidak terpotong.
- D-376 — "Daftarkan" yang bertumpuk pada label rata kiri dengan label yang ditutupnya.
- D-377 — Urutan lipat lebar memakai perkiraan terukur, supaya sesi pendek tidak terlipat berlebihan.
- D-378 — Ponsel mendahulukan kotak nama dan tanpa "Daftarkan" di atas grid untuk sesi berpasien; teks status seragam per sesi; sumbu Hari dari kolom tampil, supaya sela panjang antarsesi berkurang.
- D-379 — Aturan muat `fitByHeight` dan `singleControlFit` menerapkan prioritas kotak dan tombol di layar sempit.
- D-381 — `@dnd-kit/sortable` dan `@dnd-kit/utilities` disahkan untuk mode "Atur urutan".
- D-382 — Props kalender hanya memuat field yang dipakai, mengikuti larangan data tanpa pemakai.
- D-383 — Enam komponen kalender memisahkan JSX dan logika mandiri ke komponen atau hook, menjalankan aturan ukuran dan tanggung jawab tunggal.
- D-386 — JSON detail dan riwayat mengikuti izin dan cakupan (bukan peran) dan masuk uji IDOR, supaya tidak ada data bocor.
- D-389 — Aturan pindah, pengganti menunggu, dan syarat persetujuan dipusatkan dalam konstanta bersama tanpa mengubah perilaku.
- D-390 — Tombol "+N" ponsel minimal 44 px dan aturan muat menghitungnya, karena lebarnya kecil dan targetnya di bawah ukuran sentuh minimal.
- D-392 — Padding segmen Hari/Minggu di ponsel disamakan dengan layar besar dan baris kecil toolbar boleh melipat.
- D-399 — Saat tumpukan panel kosong, fokus hanya dipulihkan ke pemicu bila fokus hilang, supaya callback yang tertunda tidak menimpa fokus kotak hasil.
- D-434 — Alasan pindah jadwal wajib untuk semua jalur petugas, sama seperti kalender; server menolak tanpa alasan (§4.8 butir 4, §8).
- D-437 — Kedua tombol "Cari" di form walk-in (pasien dan akun keluarga) dicatat sesuai kode; cari otomatis di tabel dan cari manual walk-in berlaku di tempatnya masing-masing.
- D-438 — Larangan frasa "Pilih tanggal" hanya untuk tombol filter tanggal di halaman daftar; tautan "Pilih tanggal lain" di dialog Pindahkan bukan filter daftar.
- D-454 — Kedua tahap perapian konstanta piksel kalender selesai lewat D-1092 (ukuran dari skala spasi) dan D-1160 (perkiraan lebar teks dari tabel huruf).
- D-455 — Spasi membuka panel pada kotak tanpa `can_drag`, sesuai perilaku tombol bawaan.
- D-456 — Dokumen menulis empat jalan walk-in dan memakai istilah "pita sesi", sesuai kode.
- D-457 — Penjaga token mencakup `panels/` dan ringkasan sesi panel walk-in tidak memakai kelas grid arbitrer; tidak ada kelas skala Tailwind yang setara persis dengan `auto minmax(0,1fr)`, jadi kolomnya memakai token bernama.
- D-458 — Galat sebaris kalender menulis teks yang tampil sekarang ("Data belum dapat dimuat" / "Belum diperbarui sejak …").
- D-459 — Susunan dashboard asisten sesuai tampilan: tombol "N menunggu" bila N > 0, judul tanggal membuka kalender kecil, tanpa banner.
- D-464 — Halaman pertama berbeda per peran: dokter dan admin kartu angka dan daftar sesi, asisten kalender dan rekap N janji temu.
- D-467 — Standar aksesibilitas tetap WCAG 2.1 AA; kriteria 2.2 menjadi usulan.
- D-470 — Jam lokal kalender dicatat di dokumen kalender; `usePolling` hanya untuk data server.
- D-471 — Cakupan dan lokasi test kalender ditulis tanpa jumlah tetap, karena jumlah cepat usang.
- D-473 (12.17) — Kalender mengikuti aplikasi: kotak menunggu diurut menurut waktu daftar, skala 80 px, riwayat berupa kartu, dan aturan Enter/Spasi sesuai aplikasi.
- D-475 — Tempat pasien Tidak Hadir dikembalikan ke kuota sesi (pemilik aturan: domain 04 dan 05); kalender membaca kuota terisi apa adanya dari server.
- D-485 — Akun dokter sekaligus asisten boleh menyunting rekam medis pasien dokter lain lewat izin edit dokter itu kepada asistennya (diterapkan per kunjungan lewat D-599 milik 06; wizard, kalender, dan dashboard: OQ-68).
- D-494 — Pembatasan hari sesi dan penolakan aksi antrean pada sesi Dibatalkan menjaga agar aksi sesuai hari praktik; detail kalender mengikuti §4.7.
- D-636 — Flag aksi di detail kalender memakai predikat penjaga Antrean yang sama (alasan di [../05-queue/spec.md](../05-queue/spec.md#7-keputusan--alasan)).
- D-495 — Simpanan wizard ikut cek versi supaya catatan yang diubah orang lain tidak tertimpa.
- D-496 — Panggil ditolak selama dokter masih punya pasien Sedang Diperiksa di sesi mana pun; pesan menyebut pasien yang tertinggal dan status tidak pernah diubah otomatis.
- D-509 — Panggil ditolak bila pasien itu sedang diperiksa di sesi lain (cabang mana pun) dan pesan menyebut cabangnya.
- D-487 — Satu test Browser membuktikan Spasi membuka panel pada kotak tanpa `can_drag`.
- D-488 — Toleransi pasien terlambat tidak diberi angka bawaan. User menolak angka tetap karena kondisi lapangan bervariasi ("bisa jadi pasien yang masih di tangani lebih lama sehingga pasien selanjutnya akan tertunda"); jawabannya adalah jadwal mundur yang dipasang manusia dan batas toleransi sepanjang jam praktik (aturan di [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md)). Kalender hanya menampilkan (§4.14).
- D-514 — Kartu pengingat memberi petugas tempat untuk menangani sesi berpasien yang terdampak perubahan jadwal.
- D-520 — Kalender menampilkan penanda jadwal mundur yang dipasang petugas karena petugas mengetahui keadaan pelayanan di lapangan.
- D-523 — Lewat jam praktik: antrean tetap bisa dijalankan di hari sesi dan petugas melihat tanda "Melewati jam praktik, N pasien belum dilayani" (halaman antrean dan penanda di kalender); tanpa pemindahan atau pembatalan otomatis, keputusan per pasien oleh petugas; alasan tidak tertulis di sumber.
- D-524 — Tampilan jadwal mundur per peran: kalender asisten memuat penanda pada pita sesi dan panel detail, teks UI tenang dan tanpa menyalahkan.
- D-529 (butir 4) — Kartu "perlu ditangani" tampil bagi pemegang `schedules.manage` dalam lingkup praktiknya, supaya petugas yang bekerja di kalender juga melihatnya.
- D-694 — Kartu "perlu ditangani" di kalender dibuka dari tombol "{N} perlu ditangani" (N = jumlah dua jenis: `needsAttention.sessions.total` ditambah `needsAttention.appointments.total`) ke panel bertumpuk, bukan banner di atas grid, dengan baris yang sama dengan dashboard dan tombol baris "Buka tanggal" (pindah ke tanggal dan dokter sesi lalu tutup panel). Letak tombol menurut lebar: 768–1279 px di kontrol kanan toolbar di sebelah "N menunggu"; ≥1280 px di baris kecil di bawah toolbar sebaris dengan "Diperbarui …" tanpa menambah tinggi baris itu; ponsel di baris kecil, kedua tombol sebaris dan "N janji temu" pindah ke baris kesegaran bila keduanya tampil. Alasan: toolbar satu baris dan grid tidak bergeser ([ui.md §2.11](ui.md#211-kartu-perlu-ditangani)) tidak dapat dipenuhi dengan dua tombol di toolbar pada 1440 px dengan bilah samping terbuka; keputusan orchestrator 16 Des 2026.
- D-698 — "Pindah jadwal" pada baris kartu pasien tersisa di panel kalender berupa tautan ke halaman ubah jadwal petugas (bukan dialog Pindahkan), karena panel hanya membaca props kartu; subjudul jenis ini ada di bagian masing-masing (header panel tanpa subjudul); keputusan lengkap di [../04-booking/spec.md](../04-booking/spec.md#7-keputusan--alasan) (D-696..D-699); alasan: pola sama dengan dashboard dan tanpa endpoint baru; keputusan mandor atas spec PK-38, 16 Des 2026; tautan di panel kalender disetujui orchestrator utama, 16 Des 2026.
- D-533 — Tanda jadwal mundur mengikuti pasien yang masih perlu dilayani dan hari sesi, sehingga lewatnya jam selesai praktik saja tidak menghilangkan tanda.
- D-536 — Hari sesi lintas tengah malam mencakup waktu pelayanan sampai `ends_at`, dan pasien yang belum dilayani setelah sesi lewat tetap ditangani per pasien oleh petugas melalui dua aksi.
- D-453 — Pindah jadwal memicu pemberitahuan perubahan pendaftaran kepada pasien.
- D-717 — Penanda jadwal mundur di kalender asisten: di pita sesi berupa ikon `ClockAlert` dan teks 12 px/500 `--warning-foreground` tanpa latar, garis, atau pil (pita tidak punya permukaan), tepat sesudah label jam, dengan urutan lipat "Mundur 40 menit", lalu "40 menit", lalu label jam mulai dengan "40 menit", dan ikon saja hanya bila ketiganya tidak muat (bentuk tidak pernah dipilih dengan cara menghapus kuota dari label; di lajur beririsan Minggu sekitar 70 px label jam + kuota terpotong elipsis dengan atau tanpa penanda, dan teks lengkapnya tetap di `aria-label` dan `title` pita serta di panel daftar pasien sesi; panel detail pendaftaran tidak memuat kuota); pada label kiri menjadi baris kedua "ikon + 40 menit" atau ikon saja; `aria-label` dan `title` pita selalu memuat ", jadwal mundur sekitar 40 menit" sesudah ", sedang berjalan" pada semua bentuk; di panel detail, di kotak "Sesi" di bawah tanggal, ikon `ClockAlert` dan "Jadwal mundur sekitar {N} menit" 14 px/500 `--warning-foreground` yang boleh membungkus, tanpa tombol (memasang dan menghapus hanya di halaman antrean); ikon `ClockAlert` dipilih supaya tidak serupa `AlarmClock` milik status Terlambat; alasan, catatan, dan pelaku tidak dikirim ke kalender (sejalan D-524); tanpa polling baru karena data ikut reload periodik; disetujui orchestrator 17 Des 2026 (ikon saja sebagai bentuk terakhir, dasar D-378). Keputusan user 17 Des 2026: kuota yang terpotong elipsis di kalender Minggu pada dua sesi bertumpuk (lajur sekitar 70 px, dengan atau tanpa penanda) dibiarkan seperti keadaan jujur di [ui-calendar-grid.md §3.1](ui-calendar-grid.md); kode tidak berubah. Dipersempit D-783 untuk sesi yang juga melewati jam praktik.
- D-541 — Penanda jadwal mundur di kalender hilang saat semua pasien selesai dilayani atau hari sesi berakhir, supaya pita sesi mengikuti antrean yang sama.
- D-542 — Sesi tanpa pasien tidak punya penanda jadwal mundur karena tandanya tidak dapat dipasang pada sesi itu.
- D-783 — Penanda "Melewati jam praktik" di pita sesi: ikon `TimerOff` dan teks dengan kelas yang sama persis dengan penanda jadwal mundur (12 px/500 `--warning-foreground`, tanpa latar, garis, atau pil), urutan label → jadwal mundur → lewat jam; lipat kepala hanya lewat jam: kalimat penuh, "N belum dilayani", jam mulai + "N belum dilayani", jam mulai + "N", ikon saja; lipat kepala keduanya: "40 menit" + "N belum dilayani", jam mulai + "40 menit" + "N", dua ikon, lalu ikon lewat jam saja bila dua ikon tidak muat; label kiri berkotak memakai baris kedua dengan bentuk dari yang terlebar sebelum kotak dilipat, pita tanpa kotak memakai ikon saja; nama aksesibel memuat ", melewati jam praktik, N pasien belum dilayani" sebelum ", penuh"; tanpa polling baru dan tanpa live region. Alasan: pasien yang menunggu setelah jam praktik lebih mendesak daripada catatan jadwal mundur, jadi ikonnya yang bertahan di lajur sempit, dan bentuk serta warna yang sama dengan penanda jadwal mundur menjaga pita tetap tenang. Disetujui orchestrator 17 Des 2026.
- D-784 — Penanda "Melewati jam praktik" di panel detail: baris di kotak "Sesi" tepat di bawah baris jadwal mundur (atau di bawah tanggal), kelas sama dengan baris jadwal mundur, ikon `TimerOff` 16 px, kalimat penuh `pastPracticeHoursText`, tanpa tombol dan bukan `Badge`; tampil juga pada pendaftaran Menunggu Persetujuan karena tanda mengikuti sesi. Alasan: panel punya ruang sehingga kalimat penuh muat, dan bentuknya konsisten dengan baris jadwal mundur.
- D-539 — Detail kalender tidak menawarkan Batalkan untuk pasien tersisa setelah sesi lewat, karena satu aturan dua aksi berlaku di semua layar.
- D-1033 — Panel kalender kedua ke atas memasang overlay bening sehingga punya kunci gulir sendiri; alasan: kunci gulir Radix menempel pada overlay dan hanya mengecualikan panel pemiliknya, sehingga badan panel di atasnya dan daftar pilihan yang dibukanya tidak bisa digulir dengan roda maupun sentuhan.
- D-1091 — Penjaga token kalender membaca `panels/` secara rekursif dengan satu pengecualian `style`: `transform` dan `transition` dari `@dnd-kit` di `panels/session-reorder-list.tsx`, dicocokkan persis; alasan: supaya pengecualian tidak melebar ke berkas lain.
- D-1160 — Lebar teks kalender ditaksir dari tabel huruf sesuai [aturan muat](ui-calendar-grid.md#31-pita-sesi-rentang-waktu-sesi-di-kolom), menyelesaikan tahap 2 D-454, karena teks yang ditaksir hanya sekumpulan kecil kalimat tetap dan angka, pengukuran saat halaman berjalan perlu diulang sesudah font termuat, dan taksiran sebelumnya diukur dengan font yang sudah tidak dipakai.
- D-1161 — Lebar kolom untuk aturan muat disesuaikan dengan ukuran huruf dasar halaman sesuai [§3.1 Pita sesi](ui-calendar-grid.md#31-pita-sesi-rentang-waktu-sesi-di-kolom), karena kotak ikut membesar bersama huruf dasar sedangkan hitungan memakai px.
- D-1162 — Bentuk sorot "Baru" dipilih per kotak setelah aturan muat sesuai [§3.4 Kotak janji temu](ui-calendar-grid.md#34-kotak-janji-temu), karena tulisannya mendesak nama sampai satu huruf di kotak sempit dan memasukkan sorot ke aturan muat dapat menyembunyikan pasien baru di "+1" (keputusan user 26 Des 2026).
- D-1163 — `aria-label` dan `title` kotak berakhiran ", Baru" selama sorot sesuai [§3.4 Kotak janji temu](ui-calendar-grid.md#34-kotak-janji-temu), karena `aria-label` menggantikan isi tombol sehingga pembaca layar tidak membaca tulisan "Baru" di dalamnya.
- D-1164 — Bingkai kalender dan salinan kotak yang diseret memakai lebar huruf pecahan sesuai [§3.1 Pita sesi](ui-calendar-grid.md#31-pita-sesi-rentang-waktu-sesi-di-kolom), karena Chromium di Linux membulatkan lebar tiap huruf (termasuk di dalam tombol, yang tidak mewarisi aturan ini sehingga diminta mewarisi), dan memperbaiki sumbernya lebih sederhana daripada menaksir dua cara menggambar pada setiap ukuran huruf.

## 8. Hal terbuka

Tautan: [../../09-open-items.md](../../09-open-items.md).

| Hal | Keadaan sekarang | Tempat |
|---|---|---|
| [OQ-68](../../09-open-items.md#oq-68) (pilihan halaman untuk akun ganda) | Akun ganda tetap memakai `staff/dashboard`; belum diputuskan | `09-open-items.md` §OQ |
| [OQ-67](../../09-open-items.md#oq-67) (catatan pertama oleh asisten tanpa delegasi) | Wizard `unavailable` bila catatan belum ada | `09-open-items.md` §OQ |
| [OQ-69](../../09-open-items.md#oq-69) (pembentuk payload walk-in dari panel) | Panel memakai pembentuk payload sendiri; belum diputuskan | `09-open-items.md` §OQ |
| [OQ-70](../../09-open-items.md#oq-70) (nama pasien hilang saat dua lajur berbagi kolom Minggu) | Terbuka; tampilan di [ui-calendar-grid.md](ui-calendar-grid.md) | `09-open-items.md` §OQ |
| [OQ-91](../../09-open-items.md#oq-91) (flag `can_view`) | Dipertahankan walau hampir selalu `true`; props di [backend.md](backend.md) §5 | `09-open-items.md` §OQ |
| Hak sunting klinis akun dokter+asisten lewat jalur asisten | Diterapkan per kunjungan (`VisitPolicy::actsAsAssistant`, [../06-clinical-records/spec.md](../06-clinical-records/spec.md) §4.4); wizard kalender, kalender, dan dashboard akun ganda belum ([OQ-68](../../09-open-items.md#oq-68)) | `09-open-items.md` |
| Alasan pindah jadwal wajib di semua jalur petugas | Diterapkan; server `required` (`RescheduleAppointmentRequest.php:23`) dan kedua dialog mewajibkan di klien (§4.8 butir 4); pemilik [../04-booking/spec.md](../04-booking/spec.md) | `09-open-items.md` |
| Aksi antrean sesuai hari sesi dan penanganan pasien tersisa setelah sesi lewat | Tombol detail sudah mengikuti hari sesi dan sesi Dibatalkan (§4.7 butir 1); Pindah jadwal bagi pasien Menunggu pada sesi lewat dan penghapusan Batalkan bagi pasien tersisa juga sudah (PK-38, D-696, D-697); pemilik [Antrean](../05-queue/spec.md#sisa-pasien-setelah-sesi-lewat) | — |
| Panggil ditolak bila dokter masih punya pasien Sedang Diperiksa di sesi mana pun, atau pasien sedang diperiksa di sesi lain | Disetujui; kode memeriksa sesi yang sama saja (§4.7 butir 2); pekerjaan terpisah, pemilik [../05-queue/spec.md](../05-queue/spec.md) | `09-open-items.md` |
| Tempat pasien Tidak Hadir kembali ke kuota | Diterapkan (PK-35, D-639): `AppointmentStatus::consumesCapacity` tidak menghitung Tidak Hadir, jadi `filled_capacity` kalender tidak memuatnya dan sisa kuota naik saat itu juga; kartu pasien Tidak Hadir tetap tampil. Memulihkan pasien Tidak Hadir saat sesi penuh membuka dialog konfirmasi (D-640); pemilik [../05-queue/spec.md](../05-queue/spec.md) | — |
| [OQ-66](../../09-open-items.md#oq-66) (istirahat sebagai data baru) | Terbuka; kalender tidak menampilkan teks "istirahat" (§4.4 butir 6) | `09-open-items.md` §OQ |
| Penanda jadwal mundur di kalender | Diterapkan (PK-30, D-717): pita sesi dan panel detail, tanpa polling baru | — |
| Penanda "Melewati jam praktik" di kalender | Diterapkan (PK-37): pita sesi dan panel detail, tanpa polling baru | — |
| Kartu "perlu ditangani" di kalender | Diterapkan: jenis sesi berpasien (PK-26, D-694) dan jenis pasien tersisa (PK-38, D-698); rancangan di [ui.md §2.11](ui.md#211-kartu-perlu-ditangani) | — |
| [OQ-125](../../09-open-items.md#oq-125): menahan urut ulang ke posisi yang sama dan kemungkinan dua toast sukses pada dialog Pindahkan | Terbuka; keadaan sekarang di [ui-calendar-grid.md](ui-calendar-grid.md) §3.7 | `09-open-items.md` §OQ |
| [OQ-126](../../09-open-items.md#oq-126): evaluasi kontras teks pada titik gradien tombol, dan gaya angka KPI | Milik desain; tautan dari kalender bila menyentuh | `09-open-items.md` §OQ |
| [OQ-127](../../09-open-items.md#oq-127): arti "Pasien hari ini: N" pada header kolom Hari bila tanggal yang dibuka bukan hari ini | Terbuka; teks tidak mengikuti tanggal (`calendar-text.ts:70`); [ui.md](ui.md) §2.4 | `09-open-items.md` §OQ |
