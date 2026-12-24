# Teks galat, peringatan, dan validasi

| Kunci | Isi |
|---|---|
| Tujuan | Menetapkan teks umum untuk keadaan gagal, peringatan yang memungkinkan aksi dilanjutkan, dan pesan validasi. |
| Sumber kebenaran | `lang/id/errors.php`, `lang/id/validation.php`, `resources/js/components/live/freshness-indicator.tsx`, `app/Http/Requests/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [05-ux-writing.md](05-ux-writing.md) §Pola pesan · [06-accessibility.md](06-accessibility.md) §Nama aksesibel, field, dan perubahan dinamis · [06-testing.md](../06-testing.md) §Konvensi |

## 9. Pola pesan dan halaman galat

### 9.1 Halaman galat

Halaman galat 403, 404, 419, 500, dan 503 merender satu halaman Inertia (`errors/show`) dengan kode HTTP yang sama dan props hanya `{status, title, message}`; satu tombol utama **"Kembali ke Beranda"**. Teks dari `lang/id/errors.php`; tanpa detail teknis, tanpa data. Alur dan layout (kerangka aplikasi untuk pengguna login, kerangka publik selain itu; mode pemeliharaan memakai halaman yang sama): [../02-architecture.md](../02-architecture.md) §Alur request dan [03-layout-navigation.md](03-layout-navigation.md).

| Status | Judul (h1, juga `<title>`) | Kalimat | Sumber |
|---|---|---|---|
| 403 | Akses ditolak | Anda tidak memiliki akses ke halaman ini. | `lang/id/errors.php:5` |
| 404 | Halaman tidak ditemukan | Halaman yang Anda cari tidak ada atau sudah dipindahkan. | `lang/id/errors.php:6` |
| 419 | Halaman kedaluwarsa | Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi. | `lang/id/errors.php:7` |
| 500 | Terjadi kesalahan | Terjadi kesalahan pada server kami. Coba lagi beberapa saat lagi. | `lang/id/errors.php:8` |
| 503 | Layanan sedang tidak tersedia | Layanan sedang dalam pemeliharaan. Coba lagi beberapa saat lagi. | `lang/id/errors.php:9` |

- Aturan umum akses: tanpa izin atau peran = 403; data di luar lingkup (pengguna tidak berhak tahu keberadaannya) = 404. Kalimat 404 sama untuk alamat yang tidak ada dan data di luar lingkup, sehingga keberadaan data tidak bocor. Aturan otorisasinya: [../04-security-privacy.md](../04-security-privacy.md) §Otorisasi berlapis.
- Respons JSON 419 tidak berubah (bukan halaman). Handler halaman galat hanya memproses status 403, 404, 419, 500, dan 503; permintaan JSON dan status lain (kode menyebut 405 sebagai contoh) tidak diubah (`bootstrap/app.php:49,58`), sehingga teks halaman untuk status itu tidak diatur di dokumen ini. `[VERIFIKASI]` status lain yang mungkin muncul, seperti 401 dan 429, dan bahasa halaman bawaannya: belum dicek.
- Test: `tests/Feature/Errors/ErrorPagesTest.php`, `resources/js/pages/errors/show.test.tsx`, `tests/Browser/ErrorPagesFlowTest.php`, `tests/Browser/ExpiredPageErrorTest.php`. Test mode pemeliharaan (503) memakai driver cache `array` per proses: [../06-testing.md](../06-testing.md) §Konvensi.

### 9.2 Galat global

Keadaan halaman global di kerangka: password sementara (wajib ganti), perubahan persetujuan, onboarding, dan galat terlokalisasi. Tata letak dan pengecualian kerangka (alamat tanpa route, status bawaan): [03-layout-navigation.md](03-layout-navigation.md) §Keadaan halaman global; teks per keadaan: [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md) §5 Keadaan dan [../domains/02-access-organization/ui.md](../domains/02-access-organization/ui.md) §5. Pola teks galat terlokalisasi: halaman galat §9.1; tampilan komponen: [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) §8 Memuat, kosong, dan galat dan §9 Halaman galat global.

Peringatan batas percobaan (throttle) memakai kalimat dengan hitung mundur dan tampil sebagai alert warning, contoh: "Terlalu banyak percobaan masuk. Coba lagi dalam :seconds detik." (`lang/id/auth.php:6`) dan "Terlalu banyak percobaan mengganti password. Coba lagi dalam :seconds detik." (`lang/id/auth.php:4`). Komponen alert: [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md). Pesan verifikasi Kode OTP dan pembuatan password baru ada di [teks pemulihan akun](../domains/01-auth-account/ui.md#4-teks-ui-khusus-domain); angka detik pada kedua pesan itu berjalan mundur di layar ([keadaan](../domains/01-auth-account/ui.md#5-keadaan)).

### 9.3 Pola galat sebaris

Galat dan data basi pada komponen yang tampil terus (kalender, kartu antrean) ditulis sebaris dengan indikator kesegaran, bukan alert yang mengubah tinggi ([05-ux-writing.md](05-ux-writing.md) §Pesan kesegaran). Teks galat kalender yang berlaku: "Data belum dapat dimuat" (belum pernah berhasil) dan "Belum diperbarui sejak {HH.MM}" (data basi) (`resources/js/components/live/freshness-indicator.tsx:120–125`). Varian sebaris juga memiliki satu tautan aksi ulang di samping teks (`onRetry`, `freshness-indicator.tsx:139–147`; dipasang kalender di `resources/js/components/assistant-calendar/calendar-toolbar.tsx:219–225`); label tautan itu tidak dicatat sebagai teks galat kalender. Rincian pemakaian di kalender: [../domains/08-assistant-calendar/ui.md](../domains/08-assistant-calendar/ui.md) §5 Keadaan.

## 10. Rujukan aturan galat yang disetujui

Pesan berikut disetujui. Pesan yang sudah terpasang di kode menyebut berkas pemasangnya di kolom pemilik; selebihnya belum diterapkan dan pekerjaan terpisah dicatat di [09-open-items.md](../09-open-items.md#pekerjaan-kode-terpisah). Aturan lengkap ada di domain pemilik.

**Pola umum pesan galat aturan bisnis:** (1) menyebut **penyebab** dengan kata sehari-hari; (2) menyebut **langkah berikutnya** bila ada; (3) **tanpa data medis** dan tanpa nama pasien lain yang bukan milik akun pengguna (kecuali pesan petugas yang memang perlu menyebut pasien terkait: nama pasien dan janji yang bentrok); (4) tampil di tempatnya (alert di dalam dialog atau panel), bukan hanya toast.

| Aturan | Teks persis atau ketentuan pesan | Pemilik dan keadaan kode |
|---|---|---|
| Simpan catatan klinis ditolak karena sudah diubah orang lain | "Catatan sudah diubah orang lain. Salin isian Anda bila masih diperlukan, lalu muat ulang." | [../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md) §4.18. Terpasang: `lang/id/medical-records.php` (`version_conflict`), dibandingkan di `app/Support/ClinicalVersion.php`. Tampil di dekat pekerjaan yang ditolak dengan tombol "Muat ulang" ([04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) §8); pada data periodontal diawali nomor gigi, mis. "Gigi 16: …" atau "Gigi 16 dan 17: …". Lihat juga [../domains/07-odontogram/spec.md](../domains/07-odontogram/spec.md) dan [../domains/08-assistant-calendar/spec.md](../domains/08-assistant-calendar/spec.md) (wizard) |
| Simpan catatan klinis tanpa versi yang sah | "Versi catatan tidak ikut terkirim. Muat ulang halaman, lalu simpan lagi." | [../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md) §4.18. Terpasang: `lang/id/medical-records.php` (`version_missing`) |
| Simpan catatan klinis dijawab berhasil tanpa bukti versi tersimpan | "Belum pasti tersimpan. Salin isian Anda bila masih diperlukan, lalu muat ulang untuk memeriksanya." Tombol "Muat ulang"; nomor gigi diawalkan seperti baris di atas. | [../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md) §4.18. Terpasang: `resources/js/lib/clinical-version.ts` (`UNCERTAIN_SAVE_TEXT`) |
| Geser jam atau tanggal sesi ditolak karena membuat pasien terdaftar bentrok dengan pendaftaran aktif lain miliknya | "Jam sesi tidak bisa diubah karena {nama} sudah punya pendaftaran lain di jam itu: {nomor referensi}, {hari, tanggal} {jam mulai}–{jam selesai} {zona} di {nama cabang}." Kunci galat `start_time`. Pasien pertama menurut id yang bentrok yang disebut. | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §Perubahan sesi dan pasien terdampak dan [../domains/04-booking/spec.md](../domains/04-booking/spec.md) §4.3. Terpasang: `lang/id/sessions.php` `patient_overlap`, dipanggil `app/Actions/Schedules/SaveSession.php` lewat `app/Actions/Appointments/EnsureNoOverlappingAppointment.php`. |
| Petugas membatalkan pasien yang tersisa setelah sesi lewat (D-696) | "Pendaftaran pada sesi yang sudah lewat tidak dapat dibatalkan. Pilih Tandai Tidak Hadir atau Pindah jadwal." Kunci galat `status` (`appointments.cancel_remaining_after_passed`). | [../domains/04-booking/spec.md](../domains/04-booking/spec.md) §4.6 butir 4. Sudah di kode (PK-38). |
| Sesi tidak dapat dibatalkan karena masih ada pasien Sedang Diperiksa | "Sesi tidak dapat dibatalkan karena {nama} sedang diperiksa. Tandai pasien itu Selesai dulu, lalu batalkan sesi." Kunci galat `state`. Bila lebih dari satu, yang disebut pasien pertama menurut id pendaftaran. | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §Perubahan sesi dan pasien terdampak. Terpasang: `lang/id/sessions.php` `patient_in_service`, dipanggil `app/Actions/Appointments/CancelSessionAppointments.php`. |
| Jadwal mingguan atau baris jadwal onboarding ditolak karena slotnya bentrok dengan sesi lain dokter yang sama | "Jam praktik bertumpang tindih dengan sesi lain dokter ini pada {hari, tanggal}. Silakan pilih jam lain." Contoh: "Jam praktik bertumpang tindih dengan sesi lain dokter ini pada Senin, 10 November 2036. Silakan pilih jam lain." Tanggal bentrok paling awal di zona cabang jadwal; tidak menyebut cabang atau jam sesi lain. Kunci galat `start_time` (onboarding: `practice_schedules.{index}.start_time`). | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4. Terpasang: `lang/id/schedules.php` `overlap`, dipanggil `app/Actions/Schedules/EnsureNoOverlappingDoctorSession.php`. |
| Tanggal pengecualian jadwal tidak dapat dipindah karena jadwal di tanggal lama bentrok dengan sesi lain dokter yang sama | "Tanggal pengecualian tidak dapat dipindah karena jadwal pada {hari, tanggal lama} bertumpang tindih dengan sesi lain dokter ini." Kunci galat `date`. | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4. Terpasang: `lang/id/schedules.php` `exception_overlap`, dipanggil `app/Actions/Schedules/EnsureNoOverlappingDoctorSession.php`. |
| Durasi sesi pada jadwal mingguan atau baris jadwal onboarding melebihi jam praktik jadwalnya | "Durasi sesi maksimal {n} menit, sepanjang jam praktik jadwal ini." Contoh: "Durasi sesi maksimal 120 menit, sepanjang jam praktik jadwal ini." ({n} = menit antara jam mulai dan jam selesai.) Kunci galat `session_duration_minutes` (onboarding: `practice_schedules.{index}.session_duration_minutes`, tampil di bawah barisnya). | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4 (D-647). Terpasang: `lang/id/schedules.php` `duration_above_block`, dipanggil `app/Actions/Schedules/SavePracticeSchedule.php` dan `app/Actions/Assistants/CompleteAssignmentOnboarding.php`. |
| Sesi manual atau sesi yang digeser, di luar blok jadwal dokter, lebih lama dari jam buka cabang pada tanggal itu | "Lama sesi maksimal {n} menit, sepanjang jam buka cabang pada {hari, tanggal}." Contoh: "Lama sesi maksimal 480 menit, sepanjang jam buka cabang pada Senin, 10 November 2036." Tanggal di zona cabang sesi; tidak menyebut cabang lain. Kunci galat `end_time`. | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4 (D-647). Terpasang: `lang/id/sessions.php` `length_above_opening_hours`, dipanggil `app/Actions/Schedules/SaveSession.php`. |
| Jadwal mingguan atau baris jadwal onboarding berada di luar jam buka mingguan cabang pada hari itu | "Jam praktik berada di luar jam buka cabang pada hari {hari} ({buka}–{tutup}). Silakan pilih jam lain." Contoh: "Jam praktik berada di luar jam buka cabang pada hari Senin (08.00–16.00). Silakan pilih jam lain." Hari tanpa baris jam buka: "Cabang tutup pada hari {hari}. Silakan pilih hari lain." Dibandingkan dengan jam buka mingguan hari itu saja; tidak menyebut cabang lain. Kunci galat `start_time` (onboarding: `practice_schedules.{index}.start_time`). | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §Jam buka cabang dan horizon sesi (D-503, D-674, D-679). Terpasang: `lang/id/schedules.php` `outside_opening_hours` dan `branch_closed_day`, dipanggil `app/Actions/Schedules/SavePracticeSchedule.php` (`openingHoursMessage`) dan `app/Actions/Assistants/CompleteAssignmentOnboarding.php`. |
| Sesi manual, sesi yang digeser, atau sesi yang dibuka kembali berada di luar jam buka cabang pada tanggal itu | "Jam sesi berada di luar jam buka cabang pada {hari, tanggal} ({buka}–{tutup}). Silakan pilih jam lain." Contoh: "Jam sesi berada di luar jam buka cabang pada Senin, 28 Desember 2026 (08.00–16.00). Silakan pilih jam lain." Tanggal tutup (hari tanpa baris jam buka atau pengecualian tutup): "Cabang tutup pada {hari, tanggal}. Silakan pilih tanggal lain." Tanggal dan jam di zona cabang sesi; tidak menyebut cabang lain. Kunci galat `start_time`. | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §Jam buka cabang dan horizon sesi (D-503, D-675, D-679). Terpasang: `lang/id/sessions.php` `outside_opening_hours` dan `branch_closed`, dipanggil `app/Actions/Schedules/SaveSession.php` (`validateOpeningHours`). |
| Jadwal mingguan, baris onboarding, atau sesi pada cabang yang belum diatur jam bukanya | "Jam buka cabang ini belum diatur. Minta Admin mengisi jam buka cabang lebih dulu." Cabang tanpa baris jam buka mingguan sama sekali, walau punya pengecualian tanggal. Kunci galat `start_time` (onboarding per baris). | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §Jam buka cabang dan horizon sesi (D-515, D-679). Terpasang: `lang/id/schedules.php` dan `lang/id/sessions.php` `opening_hours_not_configured`. |
| Tanggal sesi manual atau sesi yang digeser lewat batas pemesanan | "Tanggal sesi paling lambat {hari, tanggal}." Contoh: "Tanggal sesi paling lambat Selasa, 21 Desember 2027." (tanggal terakhir lokal cabang yang masih dapat dipesan; tanggal itu sendiri diterima). Kunci galat `date`. | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §Jam buka cabang dan horizon sesi (D-678). Terpasang: `lang/id/sessions.php` `after_horizon`, dipanggil `app/Actions/Schedules/SaveSession.php` (`validateHorizon`). |
| Simpanan jadwal, pengecualian jadwal, onboarding, atau jam buka cabang mengenai sesi yang sedang dipakai petugas lain, sesudah semua percobaan ulang | "Jadwal sedang dipakai petugas lain. Silakan simpan lagi." Kunci galat: jadwal `start_time`; pengecualian dokter dan pengecualian jam buka `date`; jam buka mingguan `days`; onboarding `assignment`. | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §Perubahan pola jadwal mingguan (D-688). Terpasang: `lang/id/schedules.php` `sessions_busy`, dipanggil `app/Support/AffectedSessionsRetry.php`. |
| Toleransi pasien terlambat melebihi batas dokter | "Toleransi keterlambatan maksimal {n} menit, sepanjang jam praktik atau sesi terpanjang dokter ini." Contoh: "Toleransi keterlambatan maksimal 180 menit, sepanjang jam praktik atau sesi terpanjang dokter ini." Tanpa nama cabang. Kunci galat `late_after_minutes`; teks bantu "Maksimal {n} menit." tampil di bawah isian di halaman Jadwal. | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4 (D-648). Terpasang: `lang/id/doctor-settings.php` `above_limit`, dipanggil `app/Actions/Schedules/UpdateDoctorLateTolerance.php`. |
| Toleransi diisi atau disimpan selama dokter belum punya jadwal mingguan aktif atau sesi | "Buat jadwal praktik dulu" (teks tanpa titik; sekaligus teks bantu isian yang dinonaktifkan di halaman Jadwal). Kunci galat `late_after_minutes`. | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4 (D-648). Terpasang: `lang/id/doctor-settings.php` `no_schedule`, dipanggil `app/Actions/Schedules/UpdateDoctorLateTolerance.php`. |
| Tambah jadwal atau Buat sesi manual tanpa toleransi saat toleransi dokter masih kosong | "Toleransi keterlambatan wajib diisi." (pola validasi `required` dengan label atribut, §11). Isian "Toleransi keterlambatan (menit)" hanya tampil bila toleransi dokter yang dipilih kosong. Kunci galat `late_after_minutes`. | [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4 (D-648). Terpasang: `lang/id/validation.php` `required`, dipanggil `app/Actions/Schedules/UpdateDoctorLateTolerance.php` (`fillWhenEmpty`). |
| Pendaftaran ditolak karena pasien punya pendaftaran aktif lain yang jamnya beririsan: daftar daring dan pindah jadwal mandiri (jalur pasien) | "{nama} sudah punya pendaftaran lain di jam yang sama: {hari, tanggal} {jam mulai}–{jam selesai} {zona} di {nama cabang}. Pilih sesi lain." Contoh: "Budi sudah punya pendaftaran lain di jam yang sama: Senin, 21 Desember 2026 09.00–10.00 WIB di Padang. Pilih sesi lain." Kunci galat `patient_id`. Teks disetujui user 14 Des 2026. | [../domains/04-booking/spec.md](../domains/04-booking/spec.md) §4.3 butir 7. Terpasang: `lang/id/appointments.php` `overlapping_booking`, dipanggil `app/Actions/Appointments/CreateOnlineAppointment.php`. |
| Pendaftaran ditolak karena pasien punya pendaftaran aktif lain yang jamnya beririsan: walk-in (halaman dan panel kalender), pindah jadwal petugas termasuk drag, persetujuan tunggal dan massal (termasuk pengganti), pulihkan antrean (jalur petugas) | Sama dengan baris sebelumnya, dengan nomor referensi pendaftaran yang bentrok setelah titik dua: "{nama} sudah punya pendaftaran lain di jam yang sama: {nomor referensi}, {hari, tanggal} {jam mulai}–{jam selesai} {zona} di {nama cabang}. Pilih sesi lain." Kunci galat `patient_id` (pulihkan antrean: `status`). Pada persetujuan massal pesan menjadi alasan baris yang dilewati. | [../domains/04-booking/spec.md](../domains/04-booking/spec.md) §4.3 butir 7. Terpasang: `lang/id/appointments.php` `overlapping_booking_staff`, dipanggil `app/Actions/Appointments/CreateStaffAppointment.php`, `ApproveAppointment.php`, dan `app/Actions/Queue/RestoreAppointmentToQueue.php`. |
| Panggil ditolak karena dokter masih punya pasien Sedang Diperiksa di sesi lain | "{nama} (nomor {nomor}) di sesi {hari, tanggal} {jam mulai}–{jam selesai} {zona} masih Sedang Diperiksa. Tandai Selesai dulu sebelum memanggil pasien berikutnya." Contoh: "Budi (nomor 3) di sesi Senin, 10 November 2036 08.00–12.00 WIB masih Sedang Diperiksa. Tandai Selesai dulu sebelum memanggil pasien berikutnya." Tanggal dan jam di zona cabang sesi pasien yang tertinggal; kunci galat `status`. | [../domains/05-queue/spec.md](../domains/05-queue/spec.md) §4. Terpasang: `lang/id/queue.php` kunci `doctor_in_service_elsewhere`, dijalankan `app/Actions/Queue/EnsureNoActiveExaminationElsewhere.php` (D-638). |
| Panggil ditolak karena pasien sedang diperiksa di sesi lain | "{nama} sedang diperiksa di {nama cabang}. Tunggu sampai pemeriksaan itu selesai." Contoh: "Siti sedang diperiksa di Padang. Tunggu sampai pemeriksaan itu selesai." Nama cabang apa adanya; kunci galat `status`. | [../domains/05-queue/spec.md](../domains/05-queue/spec.md) §4. Terpasang: `lang/id/queue.php` kunci `patient_in_service_elsewhere`, dijalankan `app/Actions/Queue/EnsureNoActiveExaminationElsewhere.php` (D-638). |
| Jadwal mundur ditolak: menit tidak sah atau melebihi jam praktik hari itu, alasan atau catatan kosong, sesi tanpa pasien, di luar hari sesi, Dibatalkan, atau tandanya sudah tidak aktif saat dihapus | Contoh: "Jadwal mundur maksimal 180 menit, sepanjang jam praktik hari itu." Teks tiap keadaan dan kunci galatnya ada di dokumen pemilik. | [../domains/05-queue/backend.md](../domains/05-queue/backend.md) §7. Terpasang: `lang/id/queue.php` kunci `delay`, dijalankan `SaveSessionDelayRequest.php`, `app/Actions/Queue/SaveSessionDelay.php`, dan `RemoveSessionDelay.php` (D-714). |

Keputusan lain yang memakai pola yang sama dan teksnya ditulis di domain pemilik: pasien tidak boleh punya pendaftaran aktif beririsan di semua jalur ([../domains/04-booking/spec.md](../domains/04-booking/spec.md)); Panggil ditolak selama dokter masih punya pasien Sedang Diperiksa ([../domains/05-queue/spec.md](../domains/05-queue/spec.md)); sesi dokter yang sama tidak boleh bentrok ([../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md)); menit jadwal mundur tidak boleh melebihi jam praktik hari itu ([../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md)); lama sesi dan toleransi pasien terlambat teksnya ada di tabel di atas; teks kirim kode OTP gagal milik [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md) dan [../domains/12-whatsapp-service/ui.md](../domains/12-whatsapp-service/ui.md).

### Peringatan bentrok tugas asisten

Peringatan tampil sebagai **satu toast `warning`** (komponen toast yang ada) sesudah simpanan berhasil, berisi kalimat berhasil biasa lalu kalimat peringatan, dipisah satu spasi. Simpanan tidak ditolak.

| Bentuk | Kapan | Kalimat |
|---|---|---|
| Bernama lengkap | Yang menyimpan berhak atas praktik lawan (aturan `canOperatePractice`; Superadmin selalu) | "Asisten {nama} juga bertugas untuk {nama dokter} di cabang {nama cabang} pada jam ini." |
| Tersembunyi | Yang menyimpan tidak berhak atas praktik lawan | "Asisten {nama} juga bertugas di cabang lain pada jam ini." (tanpa nama dokter dan cabang) |
| Diri sendiri | Yang menyimpan adalah asisten itu | "Anda juga bertugas untuk {nama dokter} di cabang {nama cabang} pada jam ini." |

Contoh: "Jadwal rutin berhasil ditambahkan. Asisten Rina juga bertugas untuk drg. Budi di cabang Bukittinggi pada jam ini." Nama dokter sudah memuat gelar; nama cabang ditulis apa adanya.
- Satu kalimat per pasangan asisten, dokter lawan, dan cabang lawan; bentuk tersembunyi disatukan per asisten. Paling banyak tiga kalimat (urut nama asisten, dokter, cabang), sisanya satu kalimat utuh "Ada {n} bentrok tugas asisten lainnya." ({n} menghitung kalimat yang tidak ditampilkan; "bentrok tugas asisten" mengikuti judul bagian ini).
- Peringatan hanya untuk bentrok di **cabang lain**; bentrok di cabang yang sama tanpa peringatan.
- Saat asisten sendiri menerima undangan atau menyelesaikan onboarding yang menimbulkan bentrok, peringatan tampil kepada asisten itu (pihak yang menyimpan).
- Teks tidak masuk log, catatan aktivitas, maupun notifikasi (D-244, D-649).

Aturan milik [03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4 (D-649, D-650) dan [02-access-organization/spec-aturan-operasional.md](../domains/02-access-organization/spec-aturan-operasional.md#410-penugasan-asisten-dan-onboarding). Terpasang: `lang/id/assistant-clashes.php`, disusun `app/Support/AssistantClashWarning.php`, dipanggil `PracticeScheduleController`, `SessionController`, `AssignmentOnboardingController`, dan `AssistantInviteController`.

Untuk jalur pasien sendiri dan aturan privasi pesannya, lihat [01-auth-account/ui.md](../domains/01-auth-account/ui.md) dan [04-booking/ui.md](../domains/04-booking/ui.md).

## 11. Pesan validasi

Pesan validasi (JSON 422 dan `errors.<field>` Inertia) dirakit dari tiga bahan: kalimat dasar per aturan di `lang/id/validation.php`, label atribut di bagian `attributes` file yang sama (bahasa Indonesia), dan parameter aturan di FormRequest (`:min`, `:max`, `:digits`, `:format`).

- **Kalimat dasar** diambil dari kunci aturan. Aturan bervarian tipe (`min`, `max`, `size`, `between`) memakai varian sesuai tipe nilai: `numeric`, `string`, `array`, `file`.
- **`:Attribute`** (huruf awal kapital) diganti label atribut, jadi pesan selalu diawali huruf besar ("Toleransi keterlambatan wajib diisi."). Kunci `confirmed` memakai `:attribute` setelah kata "Konfirmasi".
- **Atribut khusus FormRequest** lewat `attributes()`: `StoreBranchRequest` dan `UpdateBranchRequest` memetakan field `name` ke `validation.attributes.branch_name` ("nama cabang"), agar tidak menjadi "nama lengkap".
- **Pesan khusus satu fitur** (kalimat yang tidak bisa dirakit dari pola) berada di `lang/id/<modul>.php` atau di `messages()`/`attributes()` FormRequest, dan dikutip di kontrak fiturnya. Contoh: `SessionQuotaRequest::messages()` → `system-settings.session_quota.*`; `CompleteAssignmentOnboardingRequest::messages()` → `schedules.end_time_after_start`; `AcceptConsentRequest::messages()` → `auth.consent_text_updated`; `StoreAssistantInviteRequest::messages()` → `assistants.unavailable_branch`; `AcceptAssistantInviteRequest::messages()` → `assistants.invalid_code`.
- **Pengecualian teks literal di kode:** `app/Support/PhoneNumber.php` ("Nomor HP tidak valid. Contoh: 0812 3456 7890.") dan `app/Enums/AppointmentStatus.php` ("Status pendaftaran tidak dapat diubah dari … ke ….").
- Nama atribut field memakai bahasa Indonesia, misalnya "nomor HP". Validasi pencarian ada di [05-ux-writing.md](05-ux-writing.md) §Aturan pencarian.
- Contoh validasi keterlambatan mengikuti label dan aturan sekarang di `lang/id/validation.php:268` dan `app/Http/Requests/Staff/UpdateDoctorLateToleranceRequest.php:21`. Teks batas toleransi, keadaan tanpa jadwal, dan toleransi wajib pada formulir pertama ada di tabel §10. Aturan: [03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §4.

**Pola aturan** (teks persis dari `lang/id/validation.php`; hanya aturan yang dipakai fitur dan test):

| Aturan | Pola persis | Baris | Contoh hasil |
|---|---|---|---|
| `required` | `:Attribute wajib diisi.` | 144 | Toleransi keterlambatan wajib diisi. |
| `min` (numeric) | `:Attribute minimal :min.` | 112 | Toleransi keterlambatan minimal 1. |
| `min` (string) | `:Attribute minimal :min karakter.` | 113 | Password minimal 8 karakter. |
| `max` (string) | `:Attribute tidak boleh lebih dari :max karakter.` | 104 | Nama lengkap tidak boleh lebih dari 150 karakter. |
| `integer` | `:Attribute harus berupa bilangan bulat.` | 80 | Kuota default harus berupa bilangan bulat. |
| `string` | `:Attribute harus berupa teks.` | 162 | Nama lengkap harus berupa teks. |
| `confirmed` | `Konfirmasi :attribute tidak sama.` | 38 | Konfirmasi password tidak sama. |
| `accepted` | `:Attribute wajib disetujui.` | 15 | Persetujuan penyimpanan dan pemrosesan data wajib disetujui. |
| `in` / `exists` / `enum` | `:Attribute yang dipilih tidak valid.` | 77 / 59 / 58 | Hubungan keluarga yang dipilih tidak valid. |
| `timezone` | `:Attribute harus berupa zona waktu yang valid.` | 163 | Zona waktu harus berupa zona waktu yang valid. |
| `unique` | `:Attribute sudah dipakai.` | 164 | Nomor HP sudah dipakai. |
| `digits` | `:Attribute harus terdiri dari :digits digit.` | 48 | NIK harus terdiri dari 16 digit. |
| `date_format` | `:Attribute harus sesuai format :format.` | 43 | Tanggal lahir harus sesuai format Y-m-d. |

**Atribut** (kunci → label, dari bagian `attributes` di `lang/id/validation.php`):

| Kunci | Label | Baris |
|---|---|---|
| `late_after_minutes` | toleransi keterlambatan | 268 |
| `valid_days` | masa berlaku | 301 |
| `branch_id` | cabang | 290 |
| `branch_ids`, `branch_ids.*` | cabang | 288, 289 |
| `branch_name` (dipakai `attributes()` cabang untuk field `name`) | nama cabang | 280 |
| `day_of_week`, `practice_schedules.*.day_of_week` | hari | 261, 254 |
| `password` | password | 271 |
| `display_name` | nama tampil dokter | 286 |
| `timezone` | zona waktu | 284 |
| `default_capacity`, `practice_schedules.*.default_capacity` | kuota default | 265, 258 |
| `name` | nama lengkap | 269 |
| `phone` | nomor HP | 270 |

**Aturan rujukan:** teks yang dirakit dari satu baris tabel pola + satu label tabel atribut dianggap tertulis di dokumen ini, sehingga test boleh memeriksa teks lengkapnya tanpa kutipan tambahan. Pesan khusus fitur tetap dikutip di kontrak fiturnya. Pesan "Kuota default minimal 1." dirakit dari pola `min` numeric + atribut `default_capacity` (jadwal rutin); pesan kuota di Pengaturan sistem ("Kuota awal minimal 1.", "Batas maksimal minimal 1.") adalah pesan khusus fitur di `lang/id/system-settings.php` (kunci `session_quota.*`) yang dikutip di [../domains/11-admin-settings/backend.md](../domains/11-admin-settings/backend.md) §2. Aturan di sisi test: [../06-testing.md](../06-testing.md) §Konvensi; aturan bahasa di kode: [../05-code-style.md](../05-code-style.md) §2 Bahasa dan penamaan.

Teks validasi khusus satu domain: ganti nomor HP admin dan undangan asisten di [../domains/02-access-organization/ui.md](../domains/02-access-organization/ui.md) §4; ringkasan status WhatsApp di [../domains/11-admin-settings/ui.md](../domains/11-admin-settings/ui.md) §4 dan [../domains/12-whatsapp-service/ui.md](../domains/12-whatsapp-service/ui.md).

## Keputusan & alasan

- D-444 — tanpa izin atau peran = 403 dan di luar lingkup = 404 sebagai aturan umum aplikasi, sesuai pola Policy yang ada dan praktik OWASP.
- D-495 — simpan klinis yang tertimpa ditolak dengan pesan yang meminta muat ulang; teks finalnya diputuskan di [../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md) §7.
- D-498 — geser sesi ditolak bila membuat pasien terdaftar bentrok; pesan menyebut nama pasien dan janji yang bentrok.
- D-500 — pada pindah jadwal pendaftaran asal tidak dihitung bentrok; teks pesan penolakan ada di §10 (disetujui user 14 Des 2026, D-632).
- D-516 — asisten yang bentrok dengan dokter lain di cabang lain tidak ditolak, hanya diberi peringatan "Asisten X juga bertugas untuk dokter Y di cabang Z pada jam ini"; asisten melihat kedua sesi dan memilih sendiri. Kutipan user: "seharusnya sesi dokter ga di tolak, dokter tetap bisa praktek tanpa asisten."
- D-531 — rincian D-516: peringatan bentrok asisten hanya untuk bentrok di cabang lain (cabang sama tanpa peringatan), dan saat asisten sendiri menerima undangan yang menimbulkan bentrok, peringatan tampil ke asisten itu (pihak yang menyimpan); alasan tidak tertulis di sumber.
- D-505 — permintaan izin edit ganda ditolak dengan "Permintaan Anda masih menunggu jawaban dokter." (kunci `delegations.request_pending_exists`; kontrak di [../domains/06-clinical-records/backend.md](../domains/06-clinical-records/backend.md) §7.5).
- D-509 — Panggil ditolak bila pasien sedang diperiksa di sesi lain, dengan pesan yang menyebut cabangnya; teks final dan pesan per dokter ditetapkan D-638 (milik domain 05).
- D-113 — pesan validasi dirakit dari kalimat dasar, label atribut, dan parameter FormRequest.
- D-245, D-251 — teks halaman galat 403/404/500/503 dan 419 berbahasa Indonesia, netral, tanpa detail teknis, satu tombol "Kembali ke Beranda"; D-251 butir 2 menetapkan teks 419 (keputusan user).
