# Spec — 04-booking

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa yang dilakukan domain pendaftaran (online, walk-in, persetujuan, pembatalan, ubah jadwal, dashboard petugas), aturannya, status pendaftaran, istilah, dan keputusan yang tidak boleh "diperbaiki balik". |
| Sumber kebenaran | `app/Actions/Appointments/`, `app/Enums/AppointmentStatus.php`, `app/Enums/AppointmentSource.php`, `app/Enums/AppointmentEventType.php`, `app/Enums/SelectedAppointmentOutcome.php`, `app/Policies/AppointmentPolicy.php`, `routes/web.php`, `routes/staff.php`, `config/clinic.php`, `lang/id/appointments.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [backend.md](backend.md), [data.md](data.md), [ui.md](ui.md), [tests.md](tests.md), [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md), [../05-queue/spec.md](../05-queue/spec.md), [../01-auth-account/spec.md](../01-auth-account/spec.md), [../09-notifications/spec.md](../09-notifications/spec.md), [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md), [../08-assistant-calendar/spec.md](../08-assistant-calendar/spec.md), [../../04-security-privacy.md](../../04-security-privacy.md) |

## 1. Batas domain

**Termasuk:**

- pendaftaran online oleh pemilik akun untuk dirinya atau anggota keluarga;
- persetujuan dan penolakan pendaftaran. **Syarat menyetujui sesi dimiliki domain ini** (§4.4); domain 03 menautkannya;
- pembatalan (mandiri, oleh petugas, otomatis oleh sistem) dan ubah jadwal (mandiri, oleh petugas);
- pendaftaran walk-in (pasien datang langsung), termasuk **pencarian pasien di panel walk-in** (seluruh klinik, identitas saja);
- nomor referensi pendaftaran (`BK-YYYYMMDD-NNNN`);
- beranda pasien dan halaman detail pendaftaran (sisi pasien dan sisi petugas);
- dashboard petugas (kartu angka, pengingat, daftar sesi hari ini, dan kartu pengingat sesi yang perlu ditangani);
- tabel `appointments` dan `appointment_events` ([data.md](data.md)).

**Tidak termasuk (ditautkan, tidak disalin):**

| Hal | Pemilik |
|---|---|
| Check-in, panggil, mulai, selesai, Tidak Hadir, Terlambat, urutan antrean, pulihkan antrean, ringkasan sesi publik | [../05-queue/spec.md](../05-queue/spec.md) |
| Jadwal praktik, penerbitan dan perubahan sesi, kuota bawaan dan batas kuota, jadwal publik, jadwal mundur sesi (definisi dan pemasangan) | [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) |
| Identitas pasien (tabel `patients`), akun keluarga, akun sementara, aturan penerima pemberitahuan (anggota atau akun induk) | [../01-auth-account/spec.md](../01-auth-account/spec.md) |
| Role, permission, lingkup praktik, Admin cabang | [../02-access-organization/spec.md](../02-access-organization/spec.md) |
| Kalender asisten (dashboard asisten, panel walk-in di kalender, drag) | [../08-assistant-calendar/spec.md](../08-assistant-calendar/spec.md) |
| Notifikasi website dan pemberitahuan WhatsApp (pemicu, saluran, pop-up konfirmasi, teks pesan, coba ulang, pengirim) | [../09-notifications/spec.md](../09-notifications/spec.md), [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) |
| Kunjungan dan rekam medis | [../06-clinical-records/spec.md](../06-clinical-records/spec.md) |
| Laporan operasional | [../10-reports-audit/spec.md](../10-reports-audit/spec.md) |
| Aturan 403/404 umum dan privasi di layar | [../../04-security-privacy.md](../../04-security-privacy.md#otorisasi-berlapis) |

## 2. Peran yang terlibat

Definisi role, permission, dan lingkup praktik dimiliki [../02-access-organization/spec.md](../02-access-organization/spec.md). Ringkasan yang dipakai domain ini (dicek di `app/Policies/AppointmentPolicy.php` dan `PatientPolicy.php`):

| Peran | Yang boleh di domain ini |
|---|---|
| Pasien (pemilik akun, izin `appointments.book-own`) | Mendaftar untuk dirinya dan anggota keluarga, melihat, membatalkan, dan mengubah jadwal pendaftaran miliknya. Tidak melihat identitas pasien lain. |
| Anggota keluarga | Bukan pengguna login. Adalah pasien tersendiri (profil sendiri); pendaftarannya dikelola pemilik akun. |
| Asisten | Menyetujui, menolak, membatalkan, memindahkan jadwal, walk-in, dashboard kalender; hanya untuk pasangan dokter + cabang dari penugasannya. |
| Dokter | Menyetujui, menolak, membatalkan pendaftaran praktiknya di cabang tempat praktik. **Dokter murni** (tanpa peran asisten, admin, atau Superadmin) tidak boleh walk-in dan tidak boleh memindahkan jadwal pasien. |
| Admin cabang | Semua aksi petugas untuk praktik di cabangnya. |
| Superadmin | Semua aksi petugas di semua cabang. Walk-in tetap mensyaratkan kedua izin walk-in (peran saja tidak cukup). |

Izin yang dipakai: `appointments.book-own` (pasien), `appointments.manage` (petugas), `patients.manage` (membuat pasien di walk-in), `queue.manage` (tautan antrean di dashboard).

## 3. Kebutuhan

ID kebutuhan lama dipertahankan. Kolom "Diuji di" menautkan peta test di [tests.md §1](tests.md#1-tc-prd--berkas-test) (tabel "ID kebutuhan → berkas test"). "belum ada test" berarti tidak ada test yang membuktikannya.

| ID | Kebutuhan | Diuji di |
|---|---|---|
| BOOK-01 | Pasien dan petugas dapat melihat dokter, cabang, tanggal, sesi, dan kuota tersedia. Slot penuh ditandai dan tidak dapat dipesan lewat jalur biasa. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `OnlineBookingHttpTest`, `InactivePracticeBookingTest`, Browser `PatientBookingCreateTest` |
| BOOK-02 | Pendaftaran online dan langsung memakai satu mekanisme: tabel, aturan kuota, dan dashboard yang sama. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `CreateOnlineAppointmentTest`, `AppointmentsSchemaTest` |
| BOOK-03 | Maksimal satu pendaftaran aktif per pasien per sesi (per profil pasien, bukan per akun). Menunggu Persetujuan termasuk aktif. Dua request paralel ditolak; anggota keluarga lain di akun yang sama tetap boleh. Aturan jam beririsan: §4.3. | [tests.md §1](tests.md#1-tc-prd--berkas-test): TC-03, TC-17, TC-18, TC-39 |
| BOOK-04 | Tidak boleh ada pendaftaran di atas kapasitas pada jalur mana pun. | [tests.md §1](tests.md#1-tc-prd--berkas-test): TC-02, TC-17 |
| BOOK-05 | Nomor antrean awal diberikan otomatis; dua pendaftaran tidak mendapat nomor antrean sama pada satu sesi. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `CreateStaffAppointmentTest`, `AppointmentsSchemaTest` |
| BOOK-06 | Konfirmasi menyimpan nomor referensi, dokter, lokasi, sesi, dan antrean; pasien dan petugas dapat menemukan kembali bukti pendaftaran. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `GenerateAppointmentReferenceTest`, `PatientAppointmentShowTest` |
| BOOK-07 | Pasien membatalkan sendiri paling lambat 60 menit sebelum sesi mulai (tepat di batas boleh; sesudahnya ditolak). | [tests.md §1](tests.md#1-tc-prd--berkas-test): TC-03, TC-19 |
| BOOK-08 | Pembatalan mengembalikan kapasitas; pembatalan berulang tidak mengembalikan kuota dua kali. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `CancelAppointmentTest` |
| BOOK-09 | Pasien dapat menjadwal ulang bila sesi tujuan tersedia; tidak ada duplikasi aktif atau overbooking saat pindah sesi. | [tests.md §1](tests.md#1-tc-prd--berkas-test): TC-20 |
| BOOK-10 | Petugas berizin boleh membatalkan atau memindahkan jadwal pada kasus khusus, wajib dengan alasan; perubahan dan pengambil keputusan terekam. Alasan wajib di semua jalur pindah jadwal: §4.7. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `CancelAppointmentTest`, `RescheduleAppointmentTest`, `StaffRescheduleReasonTest` |
| BOOK-11 | Bila pendaftaran gagal karena kompetisi kuota, pasien mendapat alasan jelas dan tidak melihat status berhasil. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `OnlineBookingHttpTest`, Browser `PatientBookingCreateTest` |
| BOOK-12 | Pendaftaran online tetap dibuka selama kuota ada, termasuk saat sesi berjalan; setelah sesi selesai atau ditutup tidak menerima pendaftaran baru. Validasi di backend. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `CreateOnlineAppointmentTest`, `CreateStaffAppointmentTest` |
| BOOK-13 | Pasien boleh mendaftar di banyak sesi sekaligus; tidak ada batas jumlah lintas sesi (tetap berlaku BOOK-03 dan §4.3). | [tests.md §1](tests.md#1-tc-prd--berkas-test): TC-40 |
| BOOK-14 | Setiap pendaftaran oleh pasien berstatus Menunggu Persetujuan dan wajib disetujui atau ditolak petugas. Nomor antrean diberikan setelah disetujui; penolakan memuat alasan. | [tests.md §1](tests.md#1-tc-prd--berkas-test): TC-41 |
| BOOK-15 | Menunggu Persetujuan sudah memakai kuota; kuota kembali tepat satu kali bila ditolak atau dibatalkan. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `RejectAppointmentTest`, `CancelAppointmentTest` |
| BOOK-16 | Pendaftaran yang belum diputuskan saat sesi mulai masih dapat disetujui selama sesi berjalan; bila sampai sesi selesai belum diputuskan, dibatalkan otomatis dan pasien diberi tahu. | [tests.md §1](tests.md#1-tc-prd--berkas-test): TC-42 |
| BOOK-17 | Dashboard petugas menampilkan pengingat pendaftaran yang belum diputuskan, terutama untuk sesi hari ini atau yang berjalan. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `DashboardPendingApprovalsTest`, `StaffDashboardTest`, Browser `StaffDashboardTest` |
| BOOK-18 | Pasien walk-in saat kuota penuh tidak dimasukkan melebihi kuota; petugas ditunjukkan sesi lain yang masih tersedia. Daftar alternatif hanya di jalur petugas (§4.8). | [tests.md §1](tests.md#1-tc-prd--berkas-test): TC-45 |
| BOOK-19 | Pemilik akun memilih untuk pasien mana pendaftaran dibuat (diri sendiri atau anggota keluarga). | [tests.md §1](tests.md#1-tc-prd--berkas-test): TC-39 |
| REPORT-01 (bagian dashboard petugas) | Dashboard operasional menampilkan daftar sesi dan rekap harian per peran. Dokter dan admin: kartu angka + daftar sesi; asisten: kalender (milik [08](../08-assistant-calendar/spec.md)). Rekap sesuai transaksi aktual. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `StaffDashboardTest`, `DashboardEntryTest` |
| AUTH-08, AUTH-09 (dipakai walk-in; ID dimiliki 01) | Petugas boleh memilih buat akun dan pendaftaran, atau pendaftaran tanpa akun; pendaftaran baru tidak mengubah kredensial akun yang ada. | [tests.md §1](tests.md#1-tc-prd--berkas-test): TC-10 |
| SCHED-12 dan QUEUE-11 (bagian pendaftaran) | Perubahan atau pembatalan sesi yang punya pendaftar ditangani eksplisit; pendaftaran yang dibatalkan tidak dipanggil dan tidak dihitung antrean aktif. Aturan sesi dibatalkan: §4.9. | [tests.md §1](tests.md#1-tc-prd--berkas-test): `Feature/Schedules/CancelSessionTest.php`, `Concurrency/ParallelSessionCancellationTest.php` |

## 4. Aturan bisnis

### 4.1 Pendaftaran online

1. Pemilik akun memilih pasien (dirinya atau anggota keluarga), lalu cabang, dokter, tanggal, dan sesi. Server memeriksa kepemilikan pasien terhadap akun.
2. Semua jalur daftar baru (online, walk-in, petugas, sesi tujuan ubah jadwal) memakai satu pemeriksaan `EnsureAppointmentSessionAvailable`, dijalankan paling awal, untuk semua pelaku termasuk Superadmin. Urutan pemeriksaan:
   1. praktik dokter + cabang aktif;
   2. sesi berstatus `open` dan belum selesai;
   3. sesi mulai sebelum batas horizon 12 bulan (`config('clinic.booking_horizon_months')`);
   4. pasien belum punya pendaftaran aktif di sesi yang sama;
   5. jumlah pendaftaran aktif di sesi kurang dari kuota (`capacity`).
3. Pendaftaran online dibuat dengan sumber `online`, status `pending_approval`, tanpa nomor antrean, dan sudah memakai kuota (BOOK-15).
4. Validasi kuota dan duplikat dilakukan di database dalam satu transaksi dengan sesi terkunci ([data.md §3](data.md#3-transaksi--locking)); menonaktifkan tombol di UI bukan pengaman.
5. Praktik dokter + cabang yang dinonaktifkan atau dilepas menolak pendaftaran baru dan ubah jadwal; pendaftaran lama tidak disentuh dan tetap dapat dikelola.
6. Konfirmasi tidak menjanjikan jam periksa pasti, melainkan sesi, status persetujuan, nomor referensi, dan status terkini.
7. Bila sesi penuh pada jalur online, pasien diminta memilih sesi lain sendiri; server tidak mengirim daftar alternatif ke pasien daring.

### 4.2 Kuota

1. Pemakaian kuota = jumlah pendaftaran dengan `AppointmentStatus::consumesCapacity()` benar: semua status selain `rejected`, `cancelled`, dan `no_show` (`AppointmentStatus.php`, D-639). Sisa kuota = `capacity` dikurangi pendaftaran yang memakai kuota. Definisi ini **berbeda** dari "pendaftaran aktif" BOOK-03 (§4.3 butir 5).
2. Kuota dikembalikan tepat satu kali saat pendaftaran menjadi `rejected`, `cancelled`, atau `no_show`.
3. Menurunkan `capacity` sesi tidak menghapus atau membatalkan pendaftaran yang ada.
4. Batas kuota yang boleh diisi pada sesi divalidasi di domain 03 (bukan di sini); tautan: [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md).
5. **Tidak Hadir mengembalikan kuota.** Begitu petugas menandai pasien Tidak Hadir, tempatnya langsung kembali ke kuota dalam transaksi yang sama dengan perubahan status, sehingga pasien lain dapat memakainya (`consumesCapacity()` tidak lagi menghitung `no_show`; kuota dihitung dari status, tanpa langkah terpisah; D-475, D-556, D-639). Pasien yang sudah Tidak Hadir tetap tidak dapat didaftarkan lagi di sesi yang sama (BOOK-03, §4.3 butir 5), dan angka "Terdaftar hari ini" serta "terdaftar" laporan tidak berubah (§4.13, D-641). Pemulihan pasien Tidak Hadir ke antrean saat sesi sudah penuh lagi: petugas melihat peringatan "Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan {nama} ke antrean." dan harus mengonfirmasi; kuota boleh terlewati (D-640). Aturan pemulihan milik [../05-queue/spec.md §4](../05-queue/spec.md#tidak-hadir-dan-pemulihan).

### 4.3 Satu pasien, satu sesi, dan jam yang tidak beririsan

1. **Penerapan:** BOOK-03 melarang pasien yang sama punya dua pendaftaran aktif di sesi yang sama; aturan jam beririsan di bawah melarangnya di sesi lain, termasuk di cabang lain. Pemeriksanya satu kelas, `EnsureNoOverlappingAppointment` (`app/Actions/Appointments/`), dipakai semua jalur di butir 3. Pemeriksaan sesi yang sama memakai definisi pendaftaran aktif BOOK-03 (`AppointmentStatus::occupiesSameSession()`, D-639; `EnsureAppointmentSessionAvailable.php`) dan dijalankan lebih dulu; hitungan kuotanya memakai pemakai kuota.
2. **Aturan yang diputuskan:** satu pasien hanya boleh punya pendaftaran aktif di satu waktu dan satu cabang. Pendaftaran yang jamnya beririsan dengan pendaftaran aktif pasien yang **sama** ditolak dengan pesan. Dua sesi dinilai beririsan dengan aturan interval yang sama dengan bentrok sesi dokter; rumus dan batasnya (termasuk sesi yang tepat bersambung) dimiliki [../03-schedule-sessions/data.md §2](../03-schedule-sessions/data.md#2-invarian).
3. Berlaku di semua jalur: pendaftaran daring, walk-in (halaman walk-in dan panel walk-in di kalender), pindah jadwal mandiri dan oleh petugas termasuk drag di kalender, persetujuan tunggal dan massal (termasuk persetujuan pengganti), pulihkan antrean (jalur antrean milik [../05-queue/spec.md](../05-queue/spec.md)), dan geser sesi oleh petugas. Geser sesi (mengubah jam atau tanggal sesi) ditolak bila membuat pasien yang terdaftar di dalamnya beririsan dengan pendaftaran aktif lain miliknya; pesan menyebut nama pasien dan janji yang bentrok. Aturan geser sesi dan pesannya dimiliki [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#perubahan-sesi-dan-pasien-terdampak).
4. Berlaku per **pasien**, bukan per akun: anggota keluarga adalah pasien lain, sehingga pemilik akun boleh mendaftarkan dirinya dan anggota keluarga di jam yang sama.
5. **Pendaftaran yang dihitung.** Aturan jam beririsan hanya menghitung pendaftaran yang masih berjalan. Definisi ini **berbeda** dari pemakaian kuota (`AppointmentStatus::consumesCapacity()`) dan dari pendaftaran aktif BOOK-03 (`AppointmentStatus::occupiesSameSession()`); ketiganya tidak boleh disamakan:

   | Status (nilai enum, label) | Dihitung untuk jam beririsan | Memakai kuota | Aktif satu sesi (BOOK-03) |
   |---|---|---|---|
   | `pending_approval` (Menunggu Persetujuan) | ya | ya | ya |
   | `registered` (Terdaftar) | ya | ya | ya |
   | `late` (Terlambat) | ya | ya | ya |
   | `waiting` (Menunggu; sudah check-in) | ya | ya | ya |
   | `in_service` (Sedang Diperiksa) | ya | ya | ya |
   | `completed` (Selesai) | tidak | ya | ya |
   | `no_show` (Tidak Hadir) | tidak | tidak | ya |
   | `cancelled` (Dibatalkan) | tidak | tidak | tidak |
   | `rejected` (Ditolak) | tidak | tidak | tidak |

   Contoh: pasien yang sudah Selesai di sesi 09.00–10.00 boleh mendaftar di sesi 09.30–10.30 cabang lain.

   Kolom "Dihitung untuk jam beririsan" hanya untuk jam beririsan **antar** sesi. Cek sesi yang **sama** (BOOK-03) memakai kolom "Aktif satu sesi": pasien yang sudah Selesai atau Tidak Hadir di sesi itu tetap ditolak mendaftar lagi di sesi yang sama, apa pun hasil pendaftarannya, walau Tidak Hadir sudah melepas kuota (D-639; `EnsureAppointmentSessionAvailable.php`, `CreateStaffAppointment::alternativeSessions`, penanda duplikat di halaman pendaftaran daring dan walk-in).
6. **Pindah jadwal (mandiri dan petugas).** Pendaftaran asal yang sedang dipindah tidak dihitung saat memeriksa pengganti, sehingga pasien dapat pindah ke sesi yang jamnya beririsan dengan asalnya. Pendaftaran aktif lain milik pasien tetap dihitung.
7. **Teks pesan penolakan** (disetujui user 14 Des 2026; kunci galat `patient_id`, pada pulihkan antrean `status`). Nama hari, tanggal, jam, dan zona memakai zona cabang sesi yang bentrok dan format [../../design/05-ux-writing.md](../../design/05-ux-writing.md#151-tanggal-dan-waktu); nama cabang ditulis apa adanya.
   - Jalur pasien (daftar daring, pindah jadwal mandiri), `appointments.overlapping_booking`: "{nama} sudah punya pendaftaran lain di jam yang sama: {hari, tanggal} {jam mulai}–{jam selesai} {zona} di {nama cabang}. Pilih sesi lain." Contoh: "Budi sudah punya pendaftaran lain di jam yang sama: Senin, 21 Desember 2026 09.00–10.00 WIB di Padang. Pilih sesi lain."
   - Jalur petugas (walk-in halaman dan panel kalender, pindah jadwal petugas termasuk drag, persetujuan tunggal dan massal termasuk pengganti, pulihkan antrean), `appointments.overlapping_booking_staff`: sama, dengan nomor referensi pendaftaran yang bentrok setelah titik dua: "{nama} sudah punya pendaftaran lain di jam yang sama: {nomor referensi}, {hari, tanggal} {jam mulai}–{jam selesai} {zona} di {nama cabang}. Pilih sesi lain."
   - Pemilihan teks menurut jalur, bukan menurut peran pengguna. Pada persetujuan massal, baris yang bentrok dilewati dan alasannya adalah pesan ini. Teks geser sesi: [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#perubahan-sesi-dan-pasien-terdampak).

### 4.4 Persetujuan dan penolakan

1. Yang boleh memutuskan: petugas dengan izin `appointments.manage` pada praktik dokter + cabang sesi pendaftaran (Policy `approve` dan `reject`).
2. **Syarat menyetujui sesi (dimiliki domain ini):** `AppointmentSession::isOpenForApproval()` = status sesi `open` **dan** `ends_at` belum lewat (`ClinicClock::isSessionFinished`). Domain 03 menautkan aturan ini. Pendaftaran yang belum diputuskan saat sesi mulai masih dapat disetujui selama sesi berjalan.
3. Setujui: `pending_approval` → `registered`; mengisi penyetuju, waktu persetujuan, nomor antrean (`max + 1` per sesi, saat disetujui), dan urutan; mencatat event; mengirim notifikasi pasien.
4. Tolak: `pending_approval` → `rejected`; alasan wajib (maks 255); kuota kembali; event dengan alasan; notifikasi pasien.
5. Menyetujui pendaftaran pengganti (hasil ubah jadwal pasien) sekaligus membatalkan pendaftaran asal (§4.7). Pendaftaran asal berstatus `registered` atau `late` ikut dibatalkan; yang sudah `cancelled`, `rejected`, atau `no_show` dibiarkan; selain itu (`pending_approval`, `waiting`, `in_service`, `completed`: sesi lama sudah berjalan) persetujuan ditolak dengan pesan khusus.
6. Persetujuan massal ("Setujui yang dipilih") memproses id terpilih satu per satu lewat Action tunggal dengan urutan `created_at` lalu `id` naik, sehingga pendaftar lebih awal mendapat nomor antrean lebih kecil. Baris yang gagal dilewati dengan alasan; baris di luar lingkup dan id yang tidak ada mendapat alasan netral yang sama agar keberadaannya tidak bocor. Jumlah id per permintaan 1 sampai `ListPagination::MAX_PER_PAGE` (50). Hasil per baris memakai `SelectedAppointmentOutcome`. "Tandai tidak hadir" milik [05](../05-queue/spec.md).
7. Daftar persetujuan hanya memuat `pending_approval` dalam lingkup praktik pengguna, tanpa batas tanggal. Baris untuk sesi yang berjalan atau mulai hari ini diurut lebih dulu (prioritas). Bila pendaftaran adalah pengganti dan pendaftaran asal sudah Dibatalkan atau Tidak Hadir, permintaan tetap menunggu dan petugas mendapat catatan "pendaftaran asal sudah berakhir"; petugas memutuskan menyetujui atau menolak.

### 4.5 Pembatalan otomatis pendaftaran yang belum diputuskan

Command `app:cancel-undecided-appointments` (tiap menit) membatalkan semua pendaftaran `pending_approval` pada sesi yang `ends_at`-nya sudah lewat: status `cancelled`, alasan otomatis "Sesi telah selesai sebelum pendaftaran diputuskan.", `cancelled_by_user_id` null, event tanpa pelaku, kuota kembali, notifikasi `AppointmentCancelledBySystem` ke pemilik akun. Tiap sesi diproses dalam transaksinya sendiri dengan sesi terkunci dan kondisi "selesai" dicek ulang setelah kunci.

### 4.6 Pembatalan

| Pelaku | Status asal yang boleh | Syarat | Alasan |
|---|---|---|---|
| Pasien (menarik) | `pending_approval` | Sesi belum selesai | Tidak ada |
| Pasien (batal) | `registered` | Paling lambat 60 menit sebelum sesi mulai (`self_cancellation_cutoff_minutes`); tepat di batas boleh | Tidak ada |
| Petugas | `pending_approval`, `registered`, `waiting`, `late` | Tanpa batas waktu, kecuali pengecualian pada butir 4 | Wajib, maks 255 |
| Petugas, dengan membatalkan sesinya | `pending_approval`, `registered`, `waiting`, `late` | §4.9 | Teks otomatis |
| Sistem | `pending_approval` | §4.5 | Teks otomatis |

1. Pembatalan mengembalikan kuota, mencatat event, menaikkan `queue_version`, dan menulis audit `cancel_appointment` dengan `method` `self_withdrawal`, `self_cancellation`, `staff_override`, atau `session_cancelled` (§4.9). Pembatalan oleh sistem (§4.5) tidak menulis audit. Beberapa pendaftaran yang batal bersama sesinya menaikkan `queue_version` sekali.
2. Pembatalan oleh petugas mengirim notifikasi ke pemilik akun pasien; pembatalan oleh pasien sendiri tidak.
3. Dokter murni tetap boleh membatalkan pendaftaran praktiknya.
4. **Pengecualian pasien tersisa setelah sesi lewat.** Pasien Terdaftar, Terlambat, atau Menunggu yang tersisa setelah [sesi lewat](../05-queue/spec.md#sisa-pasien-setelah-sesi-lewat) tidak dapat dibatalkan petugas. Di semua layar (kartu “perlu ditangani”, kalender asisten, dan halaman detail pendaftaran) aksinya hanya Tandai Tidak Hadir dan Pindah jadwal ([§4.13](#413-dashboard-petugas) butir 6); Batalkan tidak ditawarkan. Server menolaknya dengan 422 pada kunci `status` (`cancel_remaining_after_passed`, D-696); pembatalan lewat penutupan sesi ([§4.9](#49-sesi-dibatalkan)) dan penolakan atau penarikan tidak terkena butir ini.

### 4.7 Ubah jadwal

1. **Pasien (mandiri):** hanya untuk pendaftaran `registered`, paling lambat 60 menit sebelum sesi mulai (aturan sementara: batas sama dengan pembatalan mandiri; keputusan akhir masih terbuka di [OQ-05](../../09-open-items.md#oq-05)). Pendaftaran `pending_approval` tidak diubah jadwalnya; pasien menariknya lalu mendaftar ulang.
2. Hasilnya pendaftaran pengganti berstatus `pending_approval` (sumber `online`) yang menunjuk pendaftaran asal lewat `rescheduled_from_appointment_id`. **Pendaftaran asal tetap berlaku sampai pengganti disetujui**; bila pengganti ditolak, asal tidak hilang. Satu asal hanya boleh punya satu pengganti `pending_approval`.
3. **Petugas:** hanya untuk `registered` atau `late`, oleh petugas yang bukan dokter murni, dan hanya bila pasien belum check-in. Satu pengecualian sempit (D-697): pada sesi yang sudah lewat, petugas boleh memindah jadwal pasien `waiting` yang tersisa dari kartu “perlu ditangani” ([§4.13](#413-dashboard-petugas) butir 6), dari panel detail kalender asisten, atau dari halaman detail pendaftaran, sama dengan [§4.6](#46-pembatalan) butir 4; syarat lain butir ini tetap, dan di luar sesi lewat `waiting` tetap ditolak. Karena sesi asal sudah lewat, halaman ubah jadwal petugas terbuka pada tanggal hari ini menurut zona cabang sesi asal (bukan tanggal sesi asal) bila pengguna tidak memilih tanggal sendiri; jalur pasien tidak berubah. Pengganti langsung `registered` (sumber `offline`) dan pendaftaran asal langsung dibatalkan dengan alasan otomatis "Dipindahkan ke {nomor pengganti}". Pengganti ditempatkan di akhir antrean sesi tujuan. Dua sesi (asal dan tujuan) dikunci dalam satu pernyataan berurut id.
4. **Alasan wajib saat petugas memindahkan jadwal di semua jalur** (dialog konfirmasi "Ubah jadwal" di halaman ubah jadwal petugas dan dialog Pindahkan di kalender), sama seperti pembatalan petugas. Alasan disimpan di audit dan digabung ke riwayat pembatalan pendaftaran asal ("Dipindahkan ke {nomor}: {alasan}", dipotong agar muat 255 karakter; alasan utuh ada di audit). Server menolak permintaan petugas tanpa alasan, kosong, atau hanya spasi dengan 422 pada kunci `reason`; tombol "Ubah jadwal" di dialog halaman ubah jadwal nonaktif selama alasan kosong (D-634). Pasien yang pindah jadwal sendiri tidak diminta alasan.
5. Pemindahan bersifat atomik dalam satu transaksi. Pengganti memakai pemeriksaan §4.1.2 untuk sesi tujuan (kuota, horizon, praktik aktif).
6. Alasan petugas pada pindah jadwal ikut dikirim ke WhatsApp pasien (§4.10).

### 4.8 Walk-in

1. Yang boleh: pengguna dengan izin `appointments.manage` dan `patients.manage`, bukan dokter murni, pada praktik yang boleh dikelolanya. Dokter murni tidak dapat membuka halaman walk-in.
2. Empat cara menentukan pasien (`patient_mode`): `existing` (pasien yang sudah ada), `temporary_account` (akun sementara; aturan sandi sementara milik [01](../01-auth-account/spec.md)), `offline` (pasien tanpa akun), `family_member` (tambah anggota ke akun yang sudah ada). Petugas wajib menyatakan "Identitas pasien sudah dicek". Aturan pembuatan pasien dan akun milik [../01-auth-account/spec.md](../01-auth-account/spec.md).
3. **Pencarian pasien di panel walk-in mencakup seluruh klinik, hanya identitas** (nama, No. RM, nomor HP, akun pemilik), tanpa data klinis dan tanpa batas praktik, agar pasien lama lintas praktik ditemukan dan tidak dibuat ulang. Batas hasil 20. Pengguna tanpa izin mencari menerima daftar kosong. Aturan identitas dan privasinya milik [../01-auth-account/spec.md](../01-auth-account/spec.md).
4. Pendaftaran walk-in langsung `registered` (sumber `offline`), penyetuju = pembuat, nomor antrean terbit saat dibuat, dan tidak mengirim notifikasi persetujuan. Semua pendaftaran, online dan langsung, berbagi kuota dan urutan antrean yang sama.
5. **Kuota penuh:** pasien tidak dimasukkan melebihi kuota. Server menolak dengan 422 dan menyertakan **sesi alternatif**: paling banyak 5 (`alternative_sessions_max`), dari dokter dan cabang yang sama, mulai sesudah sesi yang penuh, status `open`, belum selesai, masih ada sisa kuota, dan pasien belum aktif di sesi itu, urut waktu mulai. Daftar alternatif hanya ada di jalur petugas dan walk-in.
6. Pembuatan pasien atau akun dan pendaftaran bersifat atomik: gagal di mana pun membatalkan semuanya.
7. Menu "Daftar walk-in" dan tautan walk-in hanya tampil bila server menyatakan `can_walk_in` (dua izin walk-in dan bukan dokter murni).

### 4.9 Sesi dibatalkan

1. Saat petugas membatalkan sesi, pendaftaran yang masih berjalan (Menunggu Persetujuan, Terdaftar, Terlambat, Menunggu) ikut Dibatalkan dalam simpanan yang sama dan kuotanya kembali. Pendaftaran Selesai, Tidak Hadir, Dibatalkan, dan Ditolak tidak disentuh. Pasien Sedang Diperiksa menahan pembatalan sesi ([aturan 03](../03-schedule-sessions/spec.md#perubahan-sesi-dan-pasien-terdampak)).
   - Pembatalnya adalah petugas yang membatalkan sesi, dengan alasan tetap "Sesi dibatalkan oleh klinik." yang terlihat pasien di detail pendaftaran. Tiap pendaftaran mendapat satu event dan satu audit.
   - Pendaftaran asal yang batal tidak mengubah pengganti yang menunggu di sesi lain. Pengganti yang menunggu di sesi yang dibatalkan ikut batal, dan pendaftaran asalnya tetap sah.
   - Membuka kembali sesi tidak menghidupkan pendaftaran yang sudah batal. Sesi Dibatalkan tidak menerima pendaftaran, persetujuan, atau pindah jadwal baru.
   - Pasien yang punya akun mendapat satu notifikasi website per pendaftaran. Daftar pasien terdampak di halaman sesi tetap memuat pendaftaran itu beserta nomor HP dan penanda akun.
2. **Keadaan sekarang:** butir 1 sudah diikuti aplikasi. Pemberitahuan WhatsApp sudah ada di server untuk aksi petugas yang disebut di [../09-notifications/spec.md](../09-notifications/spec.md) §4.4, sehingga pasien tanpa akun dapat diberi tahu bila petugas memilih Kirim; untuk perubahan dan pembatalan sesi pesan WhatsApp belum ada (pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md)), sehingga petugas menghubungi pasien tanpa akun dari daftar terdampak.
3. Pemicu, saluran, pop-up konfirmasi, teks pesan, coba ulang, dan pengirim (nomor WhatsApp cabang pendaftaran; cabang belum diatur memakai nomor utama) dimiliki [../09-notifications/spec.md](../09-notifications/spec.md) dan [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md). Aturan penerima (anggota atau akun induk) dimiliki [../01-auth-account/spec.md](../01-auth-account/spec.md). Perubahan sesi dan daftar terdampak: [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md).

### 4.10 Pemberitahuan ke pasien (aksi mana yang memicu)

Aksi di domain ini yang memicu pemberitahuan ke pasien mengikuti [daftar pemicu](../09-notifications/spec.md#44-pemberitahuan-whatsapp-perubahan-pendaftaran-pemicu-dan-pop-up-petugas), termasuk perubahan jam sesi dan Tidak Hadir (aksinya di [05](../05-queue/spec.md)); aksi yang tidak dikirim lewat WhatsApp juga tertulis di sana.

1. **Keadaan sekarang:** semua pemberitahuan di atas hanya masuk ke lonceng website (kanal `database`) untuk pasien yang punya akun. Pemberitahuan WhatsApp untuk setujui, tolak, pindah jadwal, batal oleh petugas, dan batal otomatis sudah dibuat di server; pop-up konfirmasi petugas di halaman dan pesan batal sesi belum ada, pekerjaan kode terpisah tercatat di [09-open-items](../../09-open-items.md).
2. **Alasan petugas ikut dikirim ke WhatsApp pasien** (tolak, batal, pindah jadwal). Data klinis tidak pernah dikirim. Karena itu kolom Alasan memuat petunjuk "Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis." (teks persis milik 09; letak di UI: [ui.md §4](ui.md#4-teks-ui-khusus-domain)).
3. Aturan kanal, pop-up "Kirim" atau "Jangan kirim", penerima, pengirim, teks pesan, gagal kirim, dan coba ulang tidak disalin di sini: [../09-notifications/spec.md](../09-notifications/spec.md), [../12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md), [../01-auth-account/spec.md](../01-auth-account/spec.md).

### 4.11 Nomor referensi dan nomor antrean

1. Nomor referensi `BK-YYYYMMDD-NNNN` (contoh `BK-20261120-0003`). `YYYYMMDD` = tanggal mulai sesi menurut zona waktu cabang, diambil saat pendaftaran dibuat (`GenerateAppointmentReference.php:15–22`); nomor tidak berubah bila sesi kemudian digeser ke tanggal lain, jadi tanggal di nomor bisa berbeda dari tanggal sesi sekarang; `NNNN` = urutan harian global (tidak per cabang atau dokter). Dibuat atomik dengan pembuatan pendaftaran lewat `number_sequences` ([data.md §2](data.md#2-invarian)).
2. Nomor antrean berupa angka per sesi, terbit saat disetujui (pendaftaran online) atau saat dibuat (walk-in, pengganti oleh petugas). Nomor pendaftaran yang ditolak atau dibatalkan tidak dipakai ulang. Penggunaan nomor antrean milik [05](../05-queue/spec.md).
3. Kontak darurat dan tanda "data belum lengkap" tidak ada di aplikasi dan bukan bagian pendaftaran.

### 4.12 Beranda pasien dan detail pendaftaran

1. Beranda pasien memuat seluruh pendaftaran mendatang (tanpa tautan "Lihat semua") dan kartu "Kontrol berikutnya"; tiap baris pendaftaran membuka detail.
2. Detail pendaftaran pasien menampilkan status, nomor referensi, jadwal, nomor antrean, alasan penolakan atau pembatalan, riwayat status (tanpa nama pelaku), dan aksi sesuai status: batal atau tarik, ubah jadwal. Bila batas pembatalan sudah lewat, aksi diganti keterangan batas.
3. Detail pendaftaran untuk petugas menampilkan sumber, No. RM, status, riwayat, batal beralasan, ubah jadwal, serta tautan ke kunjungan dan ke halaman pasien hanya bila Policy mengizinkan. Tidak memuat nomor HP, NIK, atau nama pelaku.
4. "Pendaftaran mendatang" = status belum final (`pending_approval`, `registered`, `waiting`, `in_service`, `late`) dengan sesi yang mulai hari ini atau sesudahnya menurut zona waktu cabang.

### 4.13 Dashboard petugas

1. **Halaman pertama per peran.** Dokter dan admin: dashboard petugas (kartu angka + daftar sesi). Asisten: kalender asisten (milik [../08-assistant-calendar/spec.md](../08-assistant-calendar/spec.md)). Pasien: beranda pasien. Pengguna tanpa akses: halaman keterangan.
2. Kartu angka (dihitung dalam lingkup praktik pengguna):

   | Kartu | Definisi |
   |---|---|
   | Menunggu persetujuan (`pending_approval`) | Semua pendaftaran `pending_approval` tanpa batas tanggal; sama dengan badge sidebar |
   | Terdaftar hari ini (`registered_today`) | Pendaftaran berstatus disetujui (`AppointmentStatus::approvedValues()`: `registered`, `waiting`, `in_service`, `completed`, `late`, `no_show`; D-641) pada sesi hari ini atau yang sedang berjalan |
   | Menunggu (`waiting`) | Status `waiting` pada sesi hari ini atau berjalan |
   | Selesai hari ini (`completed_today`) | Status `completed` pada sesi hari ini atau berjalan |

3. **Pengingat** (BOOK-17): jumlah `pending_approval` pada sesi hari ini atau berjalan; berbeda dari kartu "Menunggu persetujuan". Bila jumlahnya 0, tidak ada peringatan dan tidak ada placeholder. Satu definisi dipakai dashboard petugas dan kalender asisten.
4. Daftar "Sesi hari ini" dan tombol "Buka antrean" hanya tampil bila pengguna punya `queue.manage`. "Lihat jadwal" hanya bila punya `schedules.manage`.
5. Data dashboard dibaca-saja dan memakai agregasi SQL; tidak mengubah status pendaftaran.
6. **Kartu pengingat “perlu ditangani” (dua jenis, keduanya sudah ada di kode).** Daftar “perlu ditangani” milik [Jadwal dan sesi](../03-schedule-sessions/spec.md#perubahan-pola-jadwal-mingguan) adalah kartu pengingat di dashboard petugas. Kartu ini terpisah dari pengingat pada butir 3, yang menghitung pendaftaran menunggu persetujuan. Isinya dihitung dalam lingkup praktik pengguna dan ada dua jenis:
   - **Sesi berpasien yang tidak disentuh perubahan jadwal.** Sesi yang punya pendaftaran saat pola jadwal berubah, jadwal dinonaktifkan, pengecualian ditambah, atau jam buka cabang menyempit atau diisi pertama kali. Sesi berpasien adalah sesi yang punya sedikitnya satu pendaftaran yang memakai kuota ([§4.2](#42-kuota)). Sesi keluar dari kartu dengan sendirinya bila tidak lagi punya pendaftaran yang memakai kuota, tanggalnya sudah lewat, atau penandanya dikosongkan: petugas menggeser jam atau tanggal sesinya, atau penyebabnya dibatalkan (jam buka dibetulkan, pengecualian dokter dipindah tanggalnya, pola dikembalikan, jadwal diaktifkan kembali; aturan di [Jadwal dan sesi](../03-schedule-sessions/spec.md#perubahan-pola-jadwal-mingguan)). Kartu tidak punya tombol tandai selesai untuk jenis ini.
   - **Pasien yang tersisa setelah sesi lewat.** Pendaftaran berstatus Terdaftar, Terlambat, atau Menunggu pada sesi yang `ends_at`-nya terlewati dan hari sesinya, termasuk perpanjangannya bagi sesi lintas tengah malam, sudah berakhir. Sistem tidak mengubah mereka; aturan perilaku antrean dimiliki [Antrean](../05-queue/spec.md#sisa-pasien-setelah-sesi-lewat). Kartu menawarkan dua aksi saja: Tandai Tidak Hadir, atau Pindah jadwal; Batalkan tidak ditawarkan dan server menolaknya ([§4.6](#46-pembatalan) butir 4). Pindah jadwal memakai alasan wajib ([§4.7](#47-ubah-jadwal) butir 4) dan pemberitahuan ke pasien ([§4.10](#410-pemberitahuan-ke-pasien-aksi-mana-yang-memicu)). Kartu tidak menawarkan Panggil maupun Selesai. Pindah jadwal dari kartu berlaku juga untuk pasien Menunggu, sebagai pengecualian sempit pada [§4.7](#47-ubah-jadwal) butir 3. Pengecualian yang sama berlaku di panel detail kalender asisten. Baris jenis ini tampil bagi pengguna yang boleh menjalankan antrean praktik itu (lingkup yang sama dengan Tandai Tidak Hadir; hak dasarnya di [Antrean](../05-queue/backend.md#4-policy--otorisasi)), dan tiap aksi hanya tampil bila pengguna memegang hak aksi itu; dokter murni tidak melihat Pindah jadwal, seperti pada [§4.7](#47-ubah-jadwal). Sebuah pendaftaran keluar dari kartu setelah ditandai Tidak Hadir atau dipindah jadwalnya.

   Kartu juga tampil di kalender asisten bagi pemegang `schedules.manage` dalam lingkup praktiknya (D-529); di kalender jenis pasien tersisa di dalamnya tetap dibatasi hak antrean, dan pengguna tanpa `schedules.manage` tidak melihat kartu itu sama sekali walau memegang `queue.manage`. Di dashboard petugas jenis pasien tersisa tetap bagi pemegang `queue.manage` walau tanpa `schedules.manage`. Tata letak di kalender dimiliki [kalender asisten](../08-assistant-calendar/spec.md). Teks, letak, isi baris, dan tujuan tautannya ditetapkan saat tiket. Aturan dan isi kartu disetujui; susunan layarnya dibuat mengikuti design system saat tiket dan diperiksa user saat meninjau hasil paket. **Keadaan kode:** jenis sesi berpasien sudah ada (PK-26, D-692, D-693): `NeedsAttentionSessions` memilih sesi bertanda `attention_reason` ([Jadwal dan sesi](../03-schedule-sessions/spec.md#6-istilah--enum)) yang tidak Dibatalkan, masih punya pendaftaran pemakai kuota, dan hari sesinya belum berakhir (`AppointmentSession::scopeNotPassed`, kebalikan `hasPassed`), dalam lingkup `schedules.manage`; props `needsAttention.sessions` dibaca dashboard petugas (`StaffDashboardData`) dan kalender asisten (`AssistantCalendarData`), tampilannya di [ui.md §2.7 butir 1a](ui.md#27-dashboard-petugas-staffdashboard) dan [kalender asisten](../08-assistant-calendar/ui.md#211-kartu-perlu-ditangani). Jenis kedua (pasien yang tersisa setelah sesi lewat) sudah ada (PK-38, D-698): `RemainingPatientsAfterPassed` memilih pendaftaran Terdaftar, Terlambat, atau Menunggu pada sesi yang lewat (predikat server tunggal `EnsureSessionAllowsQueueAction::isRemainingAfterPassed`, `AppointmentSession::scopePassed`) dalam lingkup `queue.manage`; props `needsAttention.appointments` {`rows`, `total`, `no_show_notice`} dibaca dashboard petugas dan kalender asisten; tampilannya di [ui.md §2.7 butir 1a](ui.md#27-dashboard-petugas-staffdashboard) dan [kalender asisten](../08-assistant-calendar/ui.md#211-kartu-perlu-ditangani).

### 4.14 Keterlambatan

Penandaan Terlambat, rumus batasnya (memuat jadwal mundur dan toleransi pasien terlambat dokter), dan sesi yang melewati jam selesai dimiliki [../05-queue/spec.md](../05-queue/spec.md#evaluasi-terlambat-dalam-aplikasi). Definisi jadwal mundur dan toleransi dimiliki [../03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#6-istilah--enum).

1. **Aturan yang diputuskan:** pasien melihat keterangan jadwal mundur pada kartu "Antrean hari ini", detail pendaftarannya, dan kartu sesi di jadwal publik dan halaman mendaftar bila sesi punya jadwal mundur aktif, tanpa alasan. Tampilan dan teksnya dimiliki [../05-queue/ui.md](../05-queue/ui.md#3-komponen-domain); letaknya di halaman pasien ada di [ui.md §2.2](ui.md#22-beranda-pasien-patientdashboard) dan [§2.3](ui.md#23-detail-pendaftaran-pasien-patientappointmentsshow).
2. **Keadaan sekarang:** scheduler dan halaman berlogin menandai pendaftaran `registered` menjadi `late`, dan pembacaan status pasien (`polling.my-appointments.show`) dapat menandai Terlambat. Ringkasan sesi publik hanya membaca dan tidak menandai Terlambat. Keterangan jadwal mundur sudah ada di kartu pasien dan kartu sesi (PK-30, D-716).

### 4.15 Kesalahan dan akses

1. Pelanggaran aturan bisnis dilempar sebagai `ValidationException` (HTTP 422) dengan satu kunci galat dan satu pesan, tanpa menyebut pasien lain pada akun yang sama. Daftar kunci dan pesan: [backend.md §7](backend.md#7-kode-galat--pesan).
2. Tanpa izin atau peran = 403; di luar lingkup (data yang tidak berhak diketahui keberadaannya) = 404. Aturan umum: [../../04-security-privacy.md](../../04-security-privacy.md#otorisasi-berlapis).

## 5. Status & transisi

Sembilan status; check-in dicatat sebagai waktu pada status `waiting`, dan ubah jadwal dicatat sebagai peristiwa (bukan status). Transisi sah (`AppointmentStatus::allowedTransitions()`, dicek `ensureCanTransitionTo` sebelum menulis):

| Dari | Ke | Pemicu | Pemilik aksi |
|---|---|---|---|
| `pending_approval` | `registered` | Setujui | 04 |
| `pending_approval` | `rejected` | Tolak | 04 |
| `pending_approval` | `cancelled` | Tarik (pasien), batal petugas, batal otomatis (§4.5) | 04 |
| `registered` | `waiting` | Check-in | 05 |
| `registered` | `late` | Penandaan Terlambat (§4.14) | 05 |
| `registered` | `no_show` | Tandai Tidak Hadir | 05 |
| `registered` | `cancelled` | Batal pasien atau petugas; dipindahkan petugas; pengganti disetujui | 04 |
| `late` | `waiting`, `no_show` | Check-in atau Pulihkan ke antrean (`waiting`); Tidak Hadir (`no_show`) | 05 |
| `late` | `cancelled` | Batal petugas, dipindahkan petugas; pengganti disetujui | 04 |
| `waiting` | `in_service`, `no_show` | Panggil, Tidak Hadir | 05 |
| `waiting` | `cancelled` | Batal petugas; dipindahkan petugas dari kartu “perlu ditangani” pada sesi yang sudah lewat (§4.7 butir 3) | 04 |
| `in_service` | `completed` | Selesai | 05 |
| `no_show` | `waiting` | Pulihkan ke antrean (aturan kuota: §4.2.5) | 05 |
| `rejected`, `cancelled`, `completed` | (tidak ada) | Status akhir | - |

Transisi tidak sah memberi galat `status`: `Status pendaftaran tidak dapat diubah dari "<label asal>" ke "<label tujuan>".`

Aturan status khusus:

- Pasien hanya dapat membatalkan dari `pending_approval` atau `registered` (§4.6); ubah jadwal mandiri hanya dari `registered` (§4.7).
- Petugas hanya dapat memindahkan dari `registered` atau `late` (konstanta `STAFF_MOVABLE_STATUSES`); satu pengecualian sempit (D-697): `waiting` pada sesi yang sudah lewat (§4.7 butir 3, `RescheduleAppointment::staffMayMove`).
- Permintaan ubah jadwal yang pendaftaran asalnya menjadi `cancelled` atau `no_show` tetap menunggu; peringatan "permintaan ubah jadwal menunggu persetujuan" tidak ditampilkan untuk asal berstatus itu, dan petugas mendapat catatan di daftar persetujuan.
- Perubahan sesi (dibatalkan) terhadap status pendaftaran aktif: §4.9.

## 6. Istilah & enum

| Istilah | Definisi |
|---|---|
| Pendaftaran / booking | Pendaftaran satu pasien ke satu sesi (satu baris `appointments`). |
| Pendaftaran aktif (BOOK-03, satu sesi) | Pendaftaran berstatus selain `rejected` dan `cancelled` (`AppointmentStatus::occupiesSameSession()`, §4.3 butir 5). Dipakai BOOK-03; Tidak Hadir dan Selesai ikut dihitung. |
| Pendaftaran aktif untuk jam beririsan | Pendaftaran berstatus `pending_approval`, `registered`, `late`, `waiting`, atau `in_service` (§4.3.5). Tidak sama dengan pendaftaran yang memakai kuota. |
| Nomor referensi | `BK-YYYYMMDD-NNNN` (§4.11). |
| Nomor antrean | Didefinisikan di [Antrean](../05-queue/spec.md#6-istilah--enum); terbit saat disetujui atau dibuat petugas (§4.11). |
| Pengganti menunggu persetujuan | Pendaftaran `pending_approval` yang dibuat dari permintaan ubah jadwal dan menunjuk pendaftaran asal lewat `rescheduled_from_appointment_id`. |
| Status boleh dipindah petugas | `registered` dan `late` (`RescheduleAppointment::STAFF_MOVABLE_STATUSES`); `waiting` hanya pada sesi yang sudah lewat (D-697, `staffMayMove`). |
| Syarat menyetujui sesi | Sesi `open` dan belum lewat `ends_at` (§4.4). |
| Aksi massal | "Setujui yang dipilih" (Persetujuan; milik domain ini) dan "Tandai tidak hadir" (Antrean; milik 05). |
| Kemampuan walk-in (`can_walk_in`) | Boolean dari server: dua izin walk-in dan bukan dokter murni. |
| Dokter murni | Didefinisikan di [Akses dan organisasi](../02-access-organization/spec.md#61-istilah). |
| Pendaftaran mendatang | §4.12.4. |
| Sesi alternatif | Daftar sesi lain yang masih tersedia pada jalur petugas saat kuota penuh (§4.8.5). |
| Pengingat | Jumlah `pending_approval` pada sesi hari ini atau berjalan (§4.13.3). |
| Tanpa akun | Pasien yang tidak punya akun pemilik (pasien offline). |

### `AppointmentStatus` (`appointments.status`)

| Nilai | Label | Memakai kuota | Akhir |
|---|---|---|---|
| `pending_approval` | Menunggu Persetujuan | ya | tidak |
| `rejected` | Ditolak | tidak | ya |
| `registered` | Terdaftar | ya | tidak |
| `waiting` | Menunggu | ya | tidak |
| `in_service` | Sedang Diperiksa | ya | tidak |
| `completed` | Selesai | ya | ya |
| `late` | Terlambat | ya | tidak |
| `no_show` | Tidak Hadir | tidak (§4.2.5, D-639) | tidak (dapat dipulihkan) |
| `cancelled` | Dibatalkan | tidak | ya |

Enum memegang label, aturan kuota, dan transisi; predikat `consumesCapacity()` (pemakai kuota), `occupiesSameSession()` (BOOK-03), dan `approvedValues()` (status disetujui, §4.13); frontend menerima `status` dan `status_label` dari server. Himpunan lain: `upcomingValues()` (§4.12.4) dan `suppressesPendingRescheduleNotice()` (`cancelled`, `no_show`). Status internal boleh berbeda dari label UI selama perilaku dan label terpenuhi.

### `AppointmentSource` (`appointments.source`)

| Nilai | Label | Label pendek | Dibuat oleh, status awal |
|---|---|---|---|
| `online` | Online | Online | Pemilik akun lewat portal pasien; `pending_approval` |
| `offline` | Langsung (petugas) | Langsung | Petugas; langsung `registered` |

Label pendek dipakai chip kartu kalender dan panel daftar sesi (milik 08); label penuh dipakai panel detail.

### `AppointmentEventType` (`appointment_events.event_type`)

| Nilai | Label |
|---|---|
| `status_changed` | Status berubah |
| `reordered` | Urutan diubah |

### `SelectedAppointmentOutcome`

`processed` dan `skipped`: hasil per baris aksi massal. Tidak disimpan di database dan tidak punya `label()`.

## 7. Keputusan & alasan

Keputusan yang masih berlaku dan sengaja; jangan "diperbaiki balik".

**Aturan baru dari user:**

- D-693 — Kartu jenis sesi berpasien: satu prop bersarang `needsAttention` yang tiap jenis menambah satu kunci (kini `sessions` {`rows`, `total`}), paling banyak lima baris urut mulai sesi lalu id dengan total semua baris, baris tanpa nama pasien, tombol "Lihat sesi" ke halaman Sesi dengan saringan tanggal, dokter, dan cabang; teks persis di [ui.md §2.7 butir 1a](ui.md#27-dashboard-petugas-staffdashboard) dan [kalender asisten](../08-assistant-calendar/ui.md#211-kartu-perlu-ditangani); alasan: jenis kedua cukup menambah satu kunci dan satu bagian di `Alert` yang sama, dan petugas melihat sesi yang harus ditangani tanpa membuka data pasien; keputusan mandor atas spec PK-26, 16 Des 2026.
- D-696 — Batalkan oleh petugas ditolak server untuk pasien yang tersisa setelah sesi lewat (422 kunci `status`, pesan `appointments.cancel_remaining_after_passed`), dan flag `can_cancel` serta urutan ulang antrean di kalender dan halaman detail mengikuti predikat yang sama; alasan: aturan Antrean dan PK-38 menyisakan hanya Tandai Tidak Hadir atau Pindah jadwal, dan menyembunyikan tombol saja tidak menutup jalur permintaan langsung; keputusan mandor atas spec PK-38, 16 Des 2026.
- D-697 — Pindah jadwal petugas menerima pasien Menunggu hanya pada sesi yang sudah lewat (`RescheduleAppointment::staffMayMove`: Terdaftar atau Terlambat, atau pasien tersisa), dan halaman ubah jadwal petugas terbuka pada tanggal hari ini menurut zona cabang sesi asal bila sesi asal sudah lewat; alasan: tanpa itu pasien Menunggu tidak punya jalan keluar selain Tidak Hadir, dan tanggal awal sesi asal membuat halaman menolak pemilihan sesi lampau; keputusan mandor atas spec PK-38, 16 Des 2026; tanggal awal halaman ubah jadwal disetujui orchestrator utama, 16 Des 2026.
- D-698 — Kartu jenis pasien tersisa menambah kunci `needsAttention.appointments` (paling banyak lima baris urut mulai sesi, urutan antrean (`sort_order`), lalu id, `total` semua baris, `no_show_notice` dari server, `can_reschedule` per baris) pada prop tunggal yang sama, bagian kedua di `Alert` dashboard dan di panel kalender yang sama, tanpa kartu atau prop baru; "Pindah jadwal" di panel kalender berupa tautan ke halaman ubah jadwal petugas; teks persis di [ui.md §2.7 butir 1a](ui.md#27-dashboard-petugas-staffdashboard); di kalender kartu tetap hanya bagi pemegang `schedules.manage` (D-529), sedangkan di dashboard petugas jenis ini bagi pemegang `queue.manage`; alasan: pola D-693 cukup, dan petugas tidak perlu pindah halaman untuk menandai Tidak Hadir; keputusan mandor atas spec PK-38, 16 Des 2026; tautan "Pindah jadwal" di panel kalender disetujui orchestrator utama, 16 Des 2026.
- D-699 — Kalimat akibat dialog Tandai Tidak Hadir bagi pasien tersisa diambil dari server (`queue.no_show_remaining_notice`, satu sumber) di kartu, panel detail kalender, dan halaman detail pendaftaran, dan halaman detail pendaftaran petugas menampilkan tombol Tandai Tidak Hadir bagi pasien tersisa (`can_mark_no_show`); alasan: kalimat "dapat dipulihkan nanti" tidak benar setelah sesi lewat; keputusan mandor atas spec PK-38, 16 Des 2026; kalimat dialog (kalimat kedua dari server) disetujui orchestrator utama, 16 Des 2026.
- D-524 — pasien melihat keterangan jadwal mundur pada kartu antrean, detail pendaftarannya, dan kartu sesi (jadwal publik dan halaman mendaftar; D-716) tanpa alasan, supaya pasien yang menunggu tahu pelayanan mundur tanpa membuka data orang lain.
- D-536 — pasien yang tersisa setelah sesi lewat tidak diubah otomatis melainkan muncul di kartu “perlu ditangani” yang sama dengan dua aksi saja (Tandai Tidak Hadir atau Pindah jadwal), supaya petugas memutuskan nasib tiap pasien dan sistem tidak menebak, tanpa Panggil atau Selesai karena sesinya sudah lewat; Pindah jadwal dari kartu dikecualikan dari syarat belum check-in pada §4.7 agar pasien Menunggu yang tersisa tetap dapat dipindahkan.
- D-529 — sesi keluar dari kartu "perlu ditangani" dengan sendirinya bila tidak lagi punya pendaftaran pemakai kuota, tanggalnya lewat, atau penandanya dikosongkan (D-670), tanpa tombol tandai selesai, dan kartu juga tampil di kalender asisten bagi pemegang `schedules.manage`, supaya petugas yang bekerja di kalender juga melihatnya.
- D-514 — sesi berpasien yang tidak disentuh perubahan jadwal ditampilkan sebagai kartu pengingat di dashboard petugas, supaya petugas menanganinya tanpa mencari sesi satu per satu.
- D-434 — alasan petugas wajib saat memindahkan jadwal di semua jalur supaya setiap pemindahan dapat ditelusuri, sama seperti kalender.
- D-634 — kolom alasan ubah jadwal petugas ada di dialog konfirmasi (`reschedule-confirm-dialog`), bukan di panel halaman, dengan label "Alasan pindah jadwal" yang sama dengan dialog Pindahkan kalender; di kode hanya ada satu halaman ubah jadwal petugas (walk-in dengan `reschedule_appointment_id`), jadi "halaman ubah jadwal petugas" dan "halaman ubah jadwal lama" pada rumusan lama menunjuk halaman yang sama dan penjaga sebenarnya adalah server (`required`, maksimal 255); galat `reason` tampil di bawah kolom di dalam dialog sedangkan galat lain tetap di alert panel; alasan: satu tempat isian tepat di langkah konfirmasi dan perilaku yang sama dengan dialog kalender.
- D-435 — daftar sesi alternatif hanya di jalur petugas dan walk-in karena kebutuhan BOOK-18 menyebut petugas; pasien daring memilih sesi lain sendiri.
- D-436 — sesi dibatalkan membatalkan otomatis pendaftaran aktif, mengembalikan kuota, dan memberi tahu pasien agar tidak ada pendaftaran aktif di sesi yang tidak ada.
- D-453 — perubahan status pendaftaran dikirim juga lewat WhatsApp karena WhatsApp lebih mudah dijangkau pasien; notifikasi website dan daftar terdampak tetap sebagai cadangan.
- D-480 — alasan petugas ikut dikirim ke WhatsApp pasien (pilihan user, bukan rekomendasi), dengan petunjuk di kolom Alasan agar petugas tidak menulis hal medis.
- D-475 — tempat pasien Tidak Hadir dikembalikan ke kuota; petugas boleh memulihkan melebihi kuota setelah peringatan dan konfirmasi (diterapkan D-639, D-640).
- D-639 — `AppointmentStatus::consumesCapacity()` tidak lagi menghitung `no_show`; "pendaftaran aktif" BOOK-03 dipisah menjadi `occupiesSameSession()` (semua status kecuali `rejected` dan `cancelled`) dan `approvedValues()` (enam status disetujui); scope baru `Appointment::scopeOccupyingSameSession`. Akibat yang disadari: pasien Tidak Hadir tidak lagi masuk daftar terdampak dan tidak diberi tahu perubahan atau pembatalan sesi (`SaveSession::affectedAppointments` memakai pemakai kuota; [../09-notifications/backend.md §6.2](../09-notifications/backend.md)); alasan: keputusan user (D-475), diterapkan PK-35.
- D-640 — memulihkan pasien Tidak Hadir ke antrean saat sesi sudah penuh memerlukan konfirmasi petugas (`confirm_full_session`, pesan `queue.restore_session_full`), kuota boleh terlewati, Terlambat tidak pernah ditanya; urutan pemeriksaan: izin, sesi Dibatalkan, status asal, hari sesi, irisan jam, sesi penuh; kontrak di [../05-queue/backend.md](../05-queue/backend.md).
- D-641 — kartu "Terdaftar hari ini" dan "terdaftar" laporan operasional memakai `approvedValues()` dan hitungannya tidak berubah (keputusan orchestrator 14 Des 2026: §4.13 mendefinisikan kartu sebagai pendaftaran berstatus disetujui, bukan sebagai pemakai kuota).
- D-645 — pembatalan karena sesi dikerjakan `CancelSessionAppointments` di transaksi penyimpanan sesi: pelakunya petugas pembatal sesi, audit memakai `method` `session_cancelled`, pengganti dan asal pindah jadwal diperlakukan terpisah menurut sesinya masing-masing, dan notifikasi memakai jam sesi sebelum perubahan bila jam dan status diubah bersamaan; perubahan status, event, dan audit ditulis di satu tempat (`RecordAppointmentCancellation`) untuk semua jalur pembatalan; alasan: pembatalan harus bisa ditelusuri ke orangnya, tidak boleh setengah jalan, dan jam lama adalah yang dikenal pasien.
- D-464 — halaman pertama berbeda per peran: dokter dan admin dashboard kartu angka, asisten kalender.
- D-438 — larangan frasa "Pilih tanggal" hanya untuk tombol filter halaman daftar; label tersembunyi deretan tanggal pendaftaran tetap dicatat di [ui.md §4](ui.md#4-teks-ui-khusus-domain).
- D-473 — format `BK-YYYYMMDD-NNNN` resmi; kontak darurat dan tanda "data belum lengkap" tidak ada di aplikasi dan tidak ditulis sebagai fitur.
- D-491 — satu pasien tidak boleh punya pendaftaran aktif yang jamnya beririsan (satu waktu, satu cabang), per pasien sehingga anggota keluarga boleh di jam yang sama.
- D-498 — geser sesi oleh petugas ditolak bila membuat pasien terdaftar beririsan dengan pendaftaran aktif lain miliknya (dengan pesan yang menyebut pasien dan janji bentrok), supaya jalur geser tidak menjadi jalan pintas aturan satu waktu.
- D-513 — Satu pasien hanya sekali per sesi apa pun hasilnya.
- D-499 — aturan jam beririsan hanya menghitung pendaftaran yang masih berjalan (menunggu persetujuan, Terdaftar, Terlambat, Menunggu, Sedang Diperiksa) dan tidak sama dengan definisi pemakai kuota, supaya pasien yang sudah selesai atau tidak hadir tidak ditolak mendaftar di sesi lain.
- D-500 — pendaftaran asal yang sedang dipindah tidak dihitung pada pemeriksaan jam beririsan, supaya pasien dapat pindah ke sesi yang bersinggungan dengan asalnya; pendaftaran aktif lain tetap dihitung.
- D-489 — rumus interval bentrok (setengah terbuka, UTC) dipakai bersama aturan D-491; pemiliknya domain 03.
- D-630 — satu pemeriksa yang dapat dipakai ulang, `EnsureNoOverlappingAppointment`, menerima pasien, interval sesi, dan daftar pendaftaran yang dikecualikan (dirinya sendiri, asal pindah jadwal); status yang dihitung ada di `AppointmentStatus::blocksOverlappingBooking()` yang terpisah dari `consumesCapacity()`; satu query dengan join ke jam sesi; status sesi tidak disaring, yang menentukan status pendaftaran; alasan: rumus ditulis sekali dan jalur lain (geser sesi, PK-22) memakai pola yang sama. Pemeriksa dipanggil di `CreateOnlineAppointment` dan `CreateStaffAppointment` setelah pemeriksaan sesi, bukan di `EnsureAppointmentSessionAvailable`, karena teks pasien dan petugas berbeda dan pemeriksaan satu sesi tetap murni kuota.
- D-631 (dilengkapi D-680 dan D-691) — urutan kunci global: dokter, sesi (urut id, satu SELECT), lalu baris pasien (`patients`, urut id bila banyak), dan baris pasien dikunci segera setelah kunci sesi sebelum bacaan biasa mana pun; alasan: dua permintaan paralel untuk pasien yang sama di dua sesi berbeda tidak punya kunci bersama selain baris pasien, dan bacaan biasa sebelum menunggu kunci membuka snapshot REPEATABLE READ yang tidak melihat pendaftaran yang baru di-commit proses lain. Pada geser sesi id pasien dibaca di luar transaksi karena bacaan mengunci pada `appointments` menahan gap lock yang membuat INSERT pendaftaran di proses lain menunggu kunci pasien (deadlock terbukti di test paralel).
- D-691 — dokter dan cabang kedua sesi dikunci lebih dulu pada batal, ubah jadwal, dan setujui pengganti; alasan: catatan aktivitas meminta kunci bersama dokter dan cabang sesudah sesi terpegang sehingga dua petugas pada sesi yang sama dapat deadlock; rincian di [data.md §3](data.md#3-transaksi--locking) butir 8.
- D-632 — teks galat jam beririsan: dua bentuk menurut jalur (pasien tanpa nomor referensi, petugas dengan nomor referensi), kunci `patient_id` (pulihkan antrean: `status`), nama cabang ditulis apa adanya (tanpa kata "cabang" tambahan dari teks), jam dalam zona cabang sesi yang bentrok; alasan: teks pasien disetujui user 14 Des; pesan petugas perlu menunjuk pendaftaran yang bentrok agar dapat ditemukan di kalender.
- D-633 — geser jam atau tanggal sesi (sesi yang sudah ada, bukan Dibatalkan) diperiksa terhadap interval baru untuk tiap pendaftaran berjalan di sesi itu, dengan pendaftaran di sesi itu sendiri dikecualikan; pasien pertama menurut id yang bentrok yang disebut; ditolak dengan kunci `start_time` dan pesan `sessions.patient_overlap`; membuka kembali sesi Dibatalkan tanpa mengubah jam tidak diperiksa; alasan: jalur geser tidak boleh menjadi jalan pintas aturan satu waktu (D-498).
- D-466 — batas kuota divalidasi di domain 03.
- D-444 — tanpa izin 403, di luar lingkup 404.
- D-452 — ringkasan antrean publik hanya membaca; penandaan Terlambat di scheduler dan halaman berlogin.
- D-488 — lama sesi tidak boleh melebihi jam praktik jadwalnya (aturan lama sesi ≤ jam praktik, dicek di domain 03) dan toleransi pasien terlambat tidak diberi angka bawaan karena keadaan di lapangan bervariasi.

**Keputusan lama yang masih berlaku:**

- DL-30 — sembilan status dipakai; check-in adalah waktu pada `waiting`, ubah jadwal adalah peristiwa, bukan status.
- DL-31 — ubah jadwal mandiri hanya dari `registered`; yang `pending_approval` ditarik lalu didaftarkan ulang agar tidak ada rantai pending ke pending.
- DL-45 — selama [OQ-05](../../09-open-items.md#oq-05) terbuka, batas ubah jadwal mandiri sama dengan batas pembatalan mandiri (60 menit) dan ditandai aturan sementara di UI.
- DL-42 — alternatif walk-in paling banyak lima sesi berkuota dari dokter dan cabang yang sama karena PRD hanya menyebut sesi terdekat.
- DL-07 — transaksi pendaftaran mengunci baris sesi (`lockForUpdate`) tanpa `lock_version`: pola sederhana yang cocok dengan MySQL dan dibuktikan test paralel.
- DL-09 — `appointment_events` memuat `event_type` agar mencakup persetujuan dan penolakan, bukan hanya antrean.
- DL-15 — No. RM dan nomor referensi berbagi `number_sequences` dan `ReserveNextNumber` agar satu mekanisme.
- DL-35 — pelanggaran aturan bisnis menjadi `ValidationException` 422 supaya galat tampil di dekat isian.
- DL-50 — pendaftaran memakai daftar sesi dan kuota dengan alternatif yang sesuai, tanpa fitur di luar PRD.
- DL-59 — pendaftaran ke praktik nonaktif ditolak.
- D-15 — pola pendaftaran sama untuk online dan walk-in; identitas pasien lain disembunyikan dari pasien.
- D-48 — `allowedTransitions()` dan `ensureCanTransitionTo()` ada di enum, mengikuti diagram transisi.
- D-97 — relasi `rescheduledAppointment()` dua arah dipertahankan sebagai bagian kontrak model.
- D-115 — pencatatan event memisahkan perubahan status dari perubahan urutan; referensi memakai `ReserveNextNumber`.
- D-116 dan D-117 — pendaftaran dilindungi kuota, batas waktu, dan transaksi dengan sesi terkunci; route booking memeriksa role, permission, dan kepemilikan pasien serta memakai ulang props jadwal publik.
- D-120 dan D-121 — keputusan persetujuan menerapkan scope, mengunci sesi sebelum memuat ulang, dan daftar persetujuan dibatasi cakupan praktik.
- D-123 dan D-161 — pengingat dan kartu dashboard dihitung dari definisi di §4.13 dan dashboard membaca saja tanpa menandai Terlambat.
- D-125 — pembatalan otomatis memakai kunci dan cek ulang per sesi.
- D-126 — walk-in langsung `registered`, nomor antrean lewat kunci sesi, tanpa notifikasi persetujuan.
- D-128 — pencarian walk-in mencakup identitas pasien seluruh klinik dengan proyeksi terbatas, supaya pasien lama lintas praktik tidak dibuat ulang; tidak dibuka ulang. Hasil cari paling banyak 20 baris, urut `name` lalu `id` naik, tanpa paginasi; alasan urutannya tidak tertulis di sumber.
- D-130 dan D-131 — pembatalan membedakan aktor, tenggat, dan status; ubah jadwal memvalidasi akses, kuota, waktu, dan keterkaitan antarpendaftaran dalam transaksi.
- D-141 — riwayat untuk petugas tidak menampilkan nama pelaku (konsisten dengan sisi pasien).
- D-230 dan D-232 — pemeriksaan praktik aktif dijalankan paling awal untuk semua jalur daftar baru tanpa memblokir kelola pendaftaran lama.
- D-246 — permintaan ubah jadwal tetap menunggu bila asal dibatalkan atau tidak hadir, dan petugas mendapat petunjuk di daftar persetujuan.
- D-266 — dokter murni tidak membuat walk-in atau memindahkan jadwal pasien; dokter difokuskan pada tindakan dan rekam medis.
- D-271 dan D-272 — aksi massal hanya "Setujui yang dipilih" dan "Tandai tidak hadir"; persetujuan massal memproses `created_at` lalu `id` agar pendaftar lebih awal mendapat nomor lebih kecil.
- D-278 — teks horizon pendaftaran menampilkan batas dari konfigurasi, bukan angka tetap.
- D-279 — `Appointment::rescheduledAppointment()` dipertahankan.
- D-309 — klik ruang sesi terbuka yang masih punya sisa kuota membuka walk-in dengan konteks sesi dan dokter (kalender milik 08).
- D-316 — drag dalam sesi mengurutkan pendaftaran `registered`, `waiting`, `late`; drag pengganti antar sesi hanya untuk `registered` dan `late` dan menaruh pengganti di akhir antrean; alasan petugas disimpan di audit dan digabung ke riwayat pembatalan asal.
- D-341 — "pendaftaran mendatang" memakai hari lokal cabang, himpunan status belum final, dan `can_view`.
- D-389 — pola pindah, pengganti menunggu, dan syarat menyetujui dipusatkan bersama.
- D-561 — Aturan dan isi kartu "perlu ditangani" (dua jenis) disetujui user, dan susunan layarnya dibuat mengikuti design system saat tiket lalu diperiksa user saat meninjau hasil paket, bukan dirancang terpisah lebih dulu; alasan: keputusan user 13 Des 2026 (rancangan tidak perlu dibahas dua kali).
- D-539 — Pasien tersisa setelah sesi lewat hanya punya dua aksi, Tandai Tidak Hadir dan Pindah jadwal, di semua layar, karena satu aturan di semua layar menjaga data kehadiran tetap jujur; Batalkan tidak ditawarkan sebagai pengecualian atas pembatalan petugas tanpa batas waktu.

## 8. Hal terbuka

| Hal | Rujukan |
|---|---|
| Batas waktu ubah jadwal mandiri (sementara sama dengan pembatalan 60 menit) | [OQ-05](../../09-open-items.md#oq-05) |
| [OQ-90](../../09-open-items.md#oq-90) — Status Tidak Hadir belum ikut daftar pendaftaran mendatang; revisi menunggu penjelasan PRD | [09-open-items](../../09-open-items.md#oq-90) |
| Pekerjaan kode terpisah (aturan diputuskan, aplikasi belum mengikuti): alasan wajib pindah jadwal petugas; pop-up konfirmasi WhatsApp di halaman dan pesan batal sesi | [09-open-items](../../09-open-items.md) |
