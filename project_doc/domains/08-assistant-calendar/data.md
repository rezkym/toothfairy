# Kalender asisten — data

| Kunci | Isi |
|---|---|
| Tujuan | Menyatakan data yang dibaca kalender asisten: kalender tidak memiliki tabel, hanya membaca tabel domain lain dengan batas lingkup, urutan, dan anggaran query tetap. |
| Sumber kebenaran | `app/Support/AssistantCalendarData.php`, `app/Http/Resources/AssistantCalendarResource.php`, `app/Http/Resources/CalendarAppointmentDetailResource.php`, `app/Http/Controllers/Staff/CalendarVisitHistoryController.php`, `database/seeders/NearNowScheduleSeeder.php`, test di [tests.md](tests.md). |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [ui.md](ui.md), [tests.md](tests.md), [../03-schedule-sessions/data.md](../03-schedule-sessions/data.md), [../04-booking/data.md](../04-booking/data.md), [../05-queue/data.md](../05-queue/data.md), [../06-clinical-records/data.md](../06-clinical-records/data.md), [../02-access-organization/data.md](../02-access-organization/data.md). |

## 1. Tabel milik domain

Tidak ada. Kalender asisten tidak punya migrasi, model, atau kolom sendiri. Semua yang tampil dibaca dari tabel domain lain; kalender tidak menulis ke tabel mana pun. Penulisan terjadi lewat route milik domain lain yang dipanggil panel dan dialog kalender (daftar di [backend.md](backend.md) §1).

Tabel yang dibaca (pemilik menjelaskan kolomnya):

| Tabel | Pemilik | Dipakai kalender untuk |
|---|---|---|
| `appointment_sessions` | [../03-schedule-sessions/data.md](../03-schedule-sessions/data.md) | pita sesi, rentang jam, kapasitas, `state`, penanda berjalan |
| `schedule_exceptions` | [../03-schedule-sessions/data.md](../03-schedule-sessions/data.md) | blok Cuti per cabang, dipetakan ke irisan hari kolom |
| `doctor_branches` | [../02-access-organization/data.md](../02-access-organization/data.md) | pasangan dokter dan cabang yang ditangani, zona waktu cabang, cakupan `operableBy` |
| `doctors`, `branches`, `users` | [../02-access-organization/data.md](../02-access-organization/data.md) | nama dokter, nama dan zona cabang, nama pasien pada kotak |
| `doctor_assistant_assignments` | [../02-access-organization/data.md](../02-access-organization/data.md) | asisten hanya melihat pasangan dokter dan cabang yang assignment-nya berstatus aktif |
| `appointments` | [../04-booking/data.md](../04-booking/data.md) | kotak janji temu dan kotak menunggu; status, `queue_number`, `sort_order`, `created_at`, sumber; relasi diri `rescheduledFromAppointment` (jadwal asal pada pengganti yang menunggu) dan `pendingReplacement` |
| `patients` | [../01-auth-account/data.md](../01-auth-account/data.md) | nama pasien pada kotak dan panel; pilihan hubungan keluarga (`FamilyRelationship` tanpa `Self`) untuk panel walk-in |
| `visits`, `medical_records` | [../06-clinical-records/data.md](../06-clinical-records/data.md) | panel detail (ada atau tidaknya catatan), wizard (isi tujuh field), riwayat kunjungan |
| `medical_record_treatments`, `treatments` | [../06-clinical-records/data.md](../06-clinical-records/data.md) | pilihan tindakan berlaku di wizard dan riwayat; daftar pilihan wizard |
| `medical_edit_delegations`, `medical_change_requests` | [../06-clinical-records/data.md](../06-clinical-records/data.md) | menentukan mode wizard `direct`, `request_change`, atau `unavailable` |
| `media` (lampiran kunjungan, Spatie Media Library) | [../06-clinical-records/data.md](../06-clinical-records/data.md) | daftar lampiran di wizard dan panel detail lewat `StaffMedicalFileResource::listFor` |

## 2. Invarian

1. **Hanya baca.** `GET staff/dashboard` varian asisten, `GET staff/calendar/appointments/{appointment}`, dan `GET .../visit-history` tidak mengubah baris mana pun.
2. **Cakupan.** Sesi yang tampil harus lolos `whereExists` terhadap `DoctorBranch::operableBy($user, 'appointments.manage')` (`app/Support/AssistantCalendarData.php`). Filter `doctor_id` yang tidak ada dalam cakupan ditolak validasi ([backend.md](backend.md) §2), bukan dipersempit diam-diam.
3. **Hari kalender.** Sesi non-batal yang beririsan dengan hari kolom ikut tampil; sesi yang melewati tengah malam ditandai `continuesBefore` / `continuesAfter` di klien. Zona sumbu = zona cabang pertama (urut `branch_id`) dalam cakupan; tanpa praktik = `config('clinic.timezone')`. Jam pada kotak tetap berzona cabangnya; singkatan zona ditambahkan bila berbeda dari sumbu. Batas aksi menggunakan [hari sesi menurut Antrean](../05-queue/spec.md#hari-sesi-dan-sesi-dibatalkan), sesuai rancangan [spec.md §4.7](spec.md#47-aksi-dari-kalender).
4. **Sumbu jam.** Bawaan `DEFAULT_AXIS = [8, 17]`; bila ada sesi, awal = pembulatan ke bawah jam mulai sesi paling awal dan akhir = pembulatan ke atas jam selesai sesi paling akhir di semua kolom (`AssistantCalendarData.php`). Tampilan Hari di klien menghitung ulang sumbu dari kolom yang tampil saja (`calendar-geometry.ts` `dayAxis`).
5. **Kuota terisi.** `filled_capacity` = jumlah pendaftaran yang memakai kuota menurut `consumingCapacity` (termasuk Menunggu Persetujuan); `remaining_capacity` = kapasitas dikurangi itu. Kalender tidak menghitung kuota sendiri. Tempat pasien Tidak Hadir langsung kembali ke kuota sesi: `AppointmentStatus::consumesCapacity` tidak menghitung Tidak Hadir sehingga `filled_capacity` tidak memuatnya, walau kartu pasien Tidak Hadir tetap tampil di kalender (D-639); pemilik aturan [../05-queue/spec.md](../05-queue/spec.md).
6. **Isi kolom.** Kotak berantrean = status dalam `StaffQueueData::ROW_STATUSES`, diurut `sort_order` lalu `id` (sama dengan layar Antrean, [../05-queue/spec.md](../05-queue/spec.md) §4). Kotak menunggu = status `pending_approval`, diurut `created_at` lalu `id`. `ROW_STATUSES` = Terdaftar, Menunggu, Sedang Diperiksa, Terlambat, Selesai, Tidak Hadir (`app/Support/StaffQueueData.php:26`); Ditolak dan Dibatalkan tidak tampil di kalender. Kalender tidak menambah filter status sendiri.
7. **Hari Minggu.** Satu dokter, Senin sampai Minggu; tanpa `doctor_id` memakai dokter pertama dalam cakupan (urut `doctor_id`).
8. **Pengganti menunggu.** `has_pending_replacement` dihitung dengan `withExists('pendingReplacement')` pada query kotak yang sama (bukan query tambahan per baris) dan menentukan `can_reschedule`.
9. **Tanpa data sensitif pada kalender.** Props kalender tidak memuat NIK, nomor HP, akun, catatan internal, odontogram, atau isi rekam medis. Panel detail memakai whitelist datar ([backend.md](backend.md) §5). Riwayat kunjungan hanya memuat tujuh field catatan dan nama pilihan tindakan, tanpa `internal_note`.
10. **Pengingat.** `pendingApprovalsReminderCount` diambil dari `StaffDashboardData::reminderCount` (pendaftaran menunggu pada sesi hari ini atau yang sedang berjalan dalam cakupan, BOOK-17); kalender hanya menampilkannya, aturan hitungnya milik [../04-booking/spec.md](../04-booking/spec.md).
11. **Waktu klien.** Garis waktu sekarang dan bubble jam memakai jam peramban dengan timer satu menit (`use-now-time.ts`), bukan data server; kesegaran data (`lastUpdatedAt`) dihitung dari reload terakhir yang berhasil.

### Anggaran query (dijaga test)

| Titik | Batas | Dijaga di |
|---|---|---|
| Halaman dashboard asisten (seluruh permintaan) | ≤ 14 query | `tests/Feature/Calendar/AssistantCalendarPageTest.php` |
| Penyusun data kalender (`AssistantCalendarData`) | ≤ 12 query | `tests/Feature/Calendar/AssistantCalendarPageTest.php:404` |
| Halaman dashboard asisten dengan kartu "perlu ditangani" (PK-26, PK-38) | tetap ≤ 14 query (terukur 14, sama dengan dan tanpa baris kartu, termasuk lebih dari lima baris dan kedua jenis; gerbang onboarding digabung jadi satu query, D-695); tiap jenis satu query | `tests/Feature/Calendar/AssistantCalendarNeedsAttentionTest.php` |
| JSON detail pendaftaran (termasuk pasien tersisa dengan `no_show_notice`) | ≤ 40 query, tetap terhadap jumlah lampiran, permintaan, delegasi, pilihan tindakan, dan isi bank | `CalendarAppointmentDetailTest.php:288`, `:429` |
| JSON detail kotak menunggu | ≤ 40 query | `CalendarPendingDetailTest.php:158` |
| JSON riwayat kunjungan | ≤ 8 query, termasuk satu query pilihan tindakan seluruh daftar | `CalendarVisitHistoryTest.php:109` |

Kartu "perlu ditangani" menambah satu query per jenis. Jenis sesi berpasien: join dokter dan cabang, `withCount` pendaftaran pemakai kuota, `COUNT(*) OVER ()` untuk total. Jenis pasien tersisa (PK-38, D-698): satu query sendiri (`RemainingPatientsAfterPassed`) yang memuat baris dan total sekaligus (`tests/Feature/Appointments/DashboardRemainingPatientsTest.php:225`) dan tidak dijalankan tanpa hak yang bersangkutan. Dua query itu hanya bisa memenuhi batas di atas karena scope "hari ini" memakai zona dari enum `BranchTimezone` tanpa query ke tabel cabang ([D-692](../03-schedule-sessions/spec.md#7-keputusan--alasan); risiko: cabang bezona di luar tiga zona tidak dianggap "hari ini").

Izin dihitung sekali per respons (`walk_in`, `reschedule`, `reorder`, `approve` di `AssistantCalendarResource`), bukan per kotak, sehingga jumlah query tidak tumbuh bersama jumlah pasien.

## 3. Transaksi & locking

Kalender tidak membuka transaksi dan tidak mengambil kunci. Semua perubahan yang dipicu dari kalender dijalankan oleh Action milik domain lain di dalam transaksi domain itu:

| Aksi dari kalender | Pemilik transaksi dan kunci |
|---|---|
| Setujui, tolak, batalkan, ubah jadwal | [../04-booking/data.md](../04-booking/data.md) §3 |
| Check-in, panggil, selesai, tidak hadir, pulihkan, urut ulang | [../05-queue/data.md](../05-queue/data.md) §3 |
| Simpan catatan, permintaan perubahan, visibilitas, lampiran | [../06-clinical-records/data.md](../06-clinical-records/data.md) §3 |
| Daftar walk-in | [../04-booking/data.md](../04-booking/data.md) §3 |

Akibat bagi kalender: data di layar bisa basi sampai reload berikutnya (10 detik). Bila server menolak karena data sudah berubah, panel menampilkan galat dan kalender dimuat ulang; kalender tidak menyelesaikan konflik sendiri ([ui.md](ui.md) §5).

## 4. ERD

Relasi yang dibaca kalender (garis menunjukkan arah baca; tidak ada tabel baru):

```mermaid
erDiagram
    doctor_branches ||--o{ appointment_sessions : "praktik"
    doctor_branches ||--o{ schedule_exceptions : "cuti"
    appointment_sessions ||--o{ appointments : "kotak"
    appointments ||--o| appointments : "jadwal asal dan pengganti menunggu"
    appointments ||--o| visits : "kunjungan"
    visits ||--o| medical_records : "catatan"
    visits ||--o{ media : "lampiran"
    patients ||--o{ appointments : "pasien"
    patients ||--o{ visits : "riwayat"
```

## 5. Seeder/factory

Kalender tidak punya seeder produksi. Untuk uji visual manual ada alat uji `database/seeders/NearNowScheduleSeeder.php` dengan pembantu di `database/seeders/NearNow/` (`NearNowSessions`, `NearNowScheduleBlocks`, `NearNowWeekPattern`, `NearNowTodayAppointments`, `NearNowVisitHistory`, `NearNowTestPatients`, `NearNowAppointmentFlow`, `NearNowMedicalCases`, `NearNowSettings` untuk jam buka dan toleransi contoh, serta `NearNowAvailablePatient` untuk memilih pasien bebas):

- Membuat sesi dekat jam sekarang menurut zona cabang untuk dokter aktif yang memiliki cabang praktik yang bisa dipakai dan sudah memiliki jam buka saat sesi direncanakan. Seeder juga mencoba enam hari berikutnya (`NearNowWeekPattern::WEEK_DAYS_AHEAD`). Sesi berlangsung 60 menit dengan kapasitas 1 dan batas lima sesi per dokter per hari. Enam hari berikutnya mengikuti pola mingguan dokter dan jam buka cabang.
- Bila ada akun pasien demo aktif, seeder juga mencoba membuat pendaftaran uji untuk dokter yang diproses. Pendaftaran daring yang tidak kebagian sesi hari ini dapat dititipkan ke sesi kosong dalam enam hari berikutnya. Seeder juga mencoba membuat riwayat kunjungan uji. Rinciannya ada di [Data jadwal dan sesi](../03-schedule-sessions/data.md#5-seederfactory-terkait).
- Dijalankan manual (tidak dipanggil `DatabaseSeeder`) dan hanya di lingkungan local, testing, atau staging.

Test memakai factory model biasa dan pembantu `tests/Browser/AssistantCalendarHelpers.php` untuk membuat dokter, asisten, assignment, sesi, dan pendaftaran; pola dan jam beku ada di [tests.md](tests.md) §3.
