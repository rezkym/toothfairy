# 10-reports-audit — Spesifikasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa yang dilakukan laporan operasional dan audit log, siapa boleh melihat apa, apa yang dicatat, dan berapa lama catatan disimpan. |
| Sumber kebenaran | `app/Actions/Reports/`, `app/Actions/Audit/`, `app/Support/Audit/`, `app/Actions/Admin/CleanAuditLogs.php`, `app/Http/Resources/AuditLogResource.php`, `config/activitylog.php`, `lang/id/audit-log.php`, `routes/console.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec-audit-aksi.md](spec-audit-aksi.md) (§4.3) · [backend.md](backend.md) · [data.md](data.md) · [ui.md](ui.md) · [tests.md](tests.md) · [04-security-privacy.md](../../04-security-privacy.md) §Audit, §Privasi · [11-admin-settings/spec.md](../11-admin-settings/spec.md) (layar masa simpan) · [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) · [09-open-items.md](../../09-open-items.md) |

Tanda dalam dokumen ini:
- **Disetujui, belum di kode** = keputusan user sudah ada, kodenya belum diubah. Pekerjaan kode terpisah, lihat [09-open-items.md](../../09-open-items.md#pekerjaan-kode-terpisah).

## 1. Batas domain

Termasuk:
- Laporan operasional: halaman `staff/reports`, angka agregat, filter, ekspor PDF/XLSX/CSV, log `reports`.
- Audit log: halaman baca-saja `admin/audit-log`, lingkup lihat per peran, pembatasan isi klinis dan pribadi, filter.
- Katalog kelompok audit (`log_name`) dan aksi yang dicatat per kelompok (§6).
- Penghubung catatan audit ke cabang dan praktik dokter (`activity_log_branches`, `activity_log_practices`).
- Pembersihan catatan audit terjadwal dan aturan masa simpan per kelompok (§4.4).

Tidak termasuk (hanya ditautkan):

| Hal | Pemilik |
|---|---|
| Layar, props, dan validasi pengaturan masa simpan | [11-admin-settings/](../11-admin-settings/spec.md) |
| Aturan retensi dan privasi umum | [04-security-privacy.md](../../04-security-privacy.md) §Audit, §Privasi |
| Tabel `appointment_events` (transisi status dan antrean, bukan activitylog) | [04-booking/data.md](../04-booking/data.md) §1 Tabel milik domain |
| Dashboard petugas (kartu angka, daftar sesi) | [04-booking/spec.md](../04-booking/spec.md) |
| Kalender asisten dan rekap "N janji temu" | [08-assistant-calendar/spec.md](../08-assistant-calendar/spec.md) |
| Isi properti yang ditulis tiap Action (nama kunci, nilai) | Domain pemilik Action (kolom "Aturan di" pada §4.3) |
| Status pendaftaran dan labelnya (`AppointmentStatus`) | [04-booking/spec.md](../04-booking/spec.md) §6 Istilah & enum |
| Role, permission, matriks akses | [02-access-organization/spec.md](../02-access-organization/spec.md) |
| Toleransi pasien terlambat (pengaturan dokter), batas nilainya, dan aturan jadwal mundur (siapa memasang, menit, alasan, hilang sendiri) | [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md); rumus Terlambat dan tanda "Melewati jam praktik" di halaman antrean: [05-queue/spec.md](../05-queue/spec.md) |
| Aturan pembatalan sesi otomatis dan kartu "perlu ditangani" | [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md); domain ini hanya mencatatnya di audit (§4.7) |
| Antrean pesan WhatsApp, tabel catatan pengiriman | [12-whatsapp-service/](../12-whatsapp-service/spec.md) |
| Kontrak cetak PDF (warna, ukuran) | [design/02-design-tokens-khusus.md](../../design/02-design-tokens-khusus.md) §15 Kontrak cetak PDF |

## 2. Peran yang terlibat

Izin dari `database/seeders/RoleAndPermissionSeeder.php:32–38`: `reports.view`, `reports.export`, dan `audit-log.view` dimiliki role `assistant`, `doctor`, `admin`, `superadmin`. Pasien tidak memilikinya.

| Peran | Laporan (`reports.view`) | Ekspor (`reports.export`) | Tindakan terbanyak | Audit log (`audit-log.view`) | Atur masa simpan |
|---|---|---|---|---|---|
| Superadmin | Seluruh klinik | Ya | Ya (seluruh klinik; hak baca klinis) | Semua kelompok, semua catatan; isi medis tetap metadata | Ya (rute, prop, dan layar ada, §4.4) |
| Admin cabang | Praktik di cabang yang ditugaskan | Ya | Tidak | Hanya kelompok operasional cabangnya (§4.2) | Tidak |
| Dokter | Praktik sendiri di cabang praktiknya | Ya | Ya (lingkup klinis sendiri) | Praktik sendiri + log medis kunjungan sendiri (metadata) | Tidak |
| Asisten | Praktik dokter yang dibantu (penugasan aktif) | Ya | Ya (lingkup klinis yang boleh dilihatnya) | Operasional praktik dokter yang dibantu; tidak pernah log medis | Tidak |
| Pasien | Tidak (403) | Tidak (403) | Tidak | Tidak (403) | Tidak |

Aturan peran:
- Tanpa izin atau peran: 403. Di luar lingkup (dokter atau cabang yang tidak berhak diketahui keberadaannya): 404. Aturan umum seluruh aplikasi, lihat [04-security-privacy.md](../../04-security-privacy.md) §Otorisasi berlapis.
- Superadmin hanya membaca rekam medis: `User::mayViewClinicalRecords()` benar bagi Superadmin yang role-nya memegang `medical-records.view`, dan bagi role dokter atau asisten dengan izin itu (`app/Models/User.php:111–124`). Setiap pembukaan data medis oleh Superadmin dicatat `view_medical_records` ([06](../06-clinical-records/spec.md)).
- Admin tanpa cabang ditolak untuk semua kemampuan oleh `Gate::before` (`app/Providers/AppServiceProvider.php:89–94`), termasuk laporan dan audit log.
- Hak hanya dari role (plus cabang Admin, profil dokter, penugasan asisten); izin langsung per akun tidak ada (D-439). `AuditLogViewerScope::for()` memberi lingkup `all` hanya kepada Superadmin; akun tanpa role admin, dokter, asisten, atau Superadmin mendapat 403 di halaman audit dan lingkupnya gagal-tertutup sebagai lapis kedua (D-581). `Appointment::scopeOperableBy()` dan `DoctorBranch::scopeOperableBy()` memakai `$user->can($permission)`; karena izin langsung tidak ada, hasilnya hanya dari paket role (`app/Models/Appointment.php:122–139`, `app/Models/DoctorBranch.php:21–51`). Aturan akses lengkap: [02-access-organization/spec.md](../02-access-organization/spec.md).
- Hak Admin cabang atas cabangnya dimiliki [02-access-organization](../02-access-organization/spec.md#43-admin-cabang); di domain ini Admin cabang hanya melihat laporan dan audit cabangnya dan tidak melihat log medis (matriks [§4.2](../02-access-organization/spec.md#42-matriks-hak-akses)).

## 3. Kebutuhan

ID lama dipertahankan. Kolom "Diuji di" menaut ke [tests.md](tests.md).

| ID | Kebutuhan | Keadaan | Diuji di |
|---|---|---|---|
| REPORT-01 | Dashboard operasional menampilkan daftar sesi, antrean, dan rekap harian. Halaman pertama berbeda per peran (lihat tabel di bawah). | Terpenuhi | [tests.md](tests.md) §1 (dashboard: domain 04 dan 08) |
| REPORT-02 | Laporan per hari, minggu, bulan; tanggal atau rentang dapat dipilih. | Terpenuhi | tests.md §1 TC-35 |
| REPORT-03 | Filter cabang, dokter, tanggal, status, sumber; lingkup diperiksa saat filter dan ekspor. | Terpenuhi | tests.md §1 TC-35 |
| REPORT-04 | Metrik terdaftar, selesai, dibatalkan, terlambat, tidak hadir dari definisi status yang sama dengan operasional. | Terpenuhi; "terlambat" = `ever_late` (§4.1) | tests.md §1 TC-04 |
| (baru, tanpa ID lama) | Laporan dan ekspor menambah empat angka keterlambatan: sesi pernah ditandai jadwal mundur, rata-rata menit jadwal mundur, rata-rata lama pemeriksaan, pemeriksaan setelah jam praktik selesai. | Terpenuhi (§4.1): dua angka waktu praktik (`practice_time`) dan dua angka jadwal mundur (`session_delays`) | tests.md §1.1, §3 |
| REPORT-05 | Pasien baru, kunjungan ulang, kunjungan per dokter dan per cabang. | Terpenuhi | tests.md §1 TC-04 |
| REPORT-06 | Ekspor PDF, CSV, XLSX; angka dan filter sama dengan layar. | Terpenuhi | tests.md §1 TC-35 |
| REPORT-07 | Analitik jenis tindakan terbanyak bila data tindakan ada; tidak menghitung isian kosong; "Tidak ada data" bila kosong. | Berjalan: dihitung dari pilihan bank tindakan per nama; kunjungan yang hanya berisi teks bebas dihitung di satu baris terpisah (§4.1) | tests.md §1 TC-35 |
| REPORT-08 | Asisten dan dokter hanya melihat lingkup kerja; URL tidak membuka data lintas lingkup. | Terpenuhi | tests.md §2 |
| REPORT-09 | Rekap harian tampil ≤ 5 detik; pekerjaan rekap ≤ 30 menit. | **Belum terbukti** (§4.1, §8) | Tidak ada uji (tests.md §3) |
| REPORT-10 | Ekspor data sensitif dibatasi kolomnya dan unduhan dicatat. | Terpenuhi | tests.md §2 |
| OPS-05 | Audit mencatat login sensitif, reset, perubahan permission, antrean, jadwal, approval, rekam medis, berkas; dapat ditelusuri dengan aktor, waktu, target. | Terpenuhi untuk 16 kelompok sekarang; aksi WhatsApp per sesi dan aksi Antrean pesan ("Kirim sekarang", "Kirim ulang") sudah diaudit (§4.3, §4.6) | tests.md §2 |
| NFR-15 | Keutuhan audit: perubahan medis, jadwal, antrean, izin, reset, dan ekspor terlacak. | Terpenuhi (antrean lewat `appointment_events`, bukan activitylog) | tests.md §2 |
| ACCESS-12 | Setiap pembukaan riwayat lintas dokter dicatat. | Penulis di domain 06; katalog di §6 | [06-clinical-records/tests.md](../06-clinical-records/tests.md) |

Pemetaan REPORT-01 per peran:

| Peran | Halaman pertama | Isi rekap | Pemilik |
|---|---|---|---|
| Dokter, Admin | `staff/dashboard` | Empat kartu angka (Menunggu persetujuan, Terdaftar hari ini, Sedang menunggu, Selesai hari ini), daftar "Sesi hari ini", tombol "Buka antrean"; dihitung dengan SQL tiap permintaan, tanpa polling | [04-booking/spec.md](../04-booking/spec.md); sumber `resources/js/pages/staff/dashboard.tsx:35–48`, `app/Support/StaffDashboardData.php` |
| Asisten | Kalender asisten | Rekap hanya "{jumlah} janji temu" di toolbar kalender, tanpa kartu angka dan daftar sesi | [08-assistant-calendar/spec.md](../08-assistant-calendar/spec.md); sumber `resources/js/components/assistant-calendar/toolbar-count.tsx`, `calendar-text.ts:11` |

Kalimat produk "halaman pertama berbeda per peran" ada di [01-product.md](../../01-product.md).

## 4. Aturan bisnis

### 4.1 Laporan operasional

Sumber: `app/Actions/Reports/BuildOperationalReport.php`, `app/Http/Requests/Staff/ReportIndexRequest.php`.

Paket yang dipakai domain ini: `barryvdh/laravel-dompdf` untuk PDF, `maatwebsite/excel` untuk XLSX dan CSV, `spatie/laravel-activitylog` untuk catatan audit dengan penulis dan pembersih kustom (§4.2, §4.4). Versi terpasang: [02-architecture.md](../../02-architecture.md) §Stack.

**Rentang dan zona waktu**
- Laporan baca-saja. Satuan hitung adalah pendaftaran yang tanggal mulai sesinya (`appointment_sessions.starts_at`) jatuh dalam rentang. Rentang diubah ke UTC dengan awal hari pertama inklusif dan awal hari setelah tanggal akhir eksklusif, memakai zona klinik `config('clinic.timezone')` (`BuildOperationalReport.php:44–46,74`; nilai `Asia/Jakarta` di `config/clinic.php:12`).
- Periode: `day`, `week`, `month` (`ReportIndexRequest.php:23`). Tanpa parameter: `week` = Senin–Minggu minggu ini menurut tanggal zona klinik (`:89`). `period` saja memilih rentang bawaan; `date_from` + `date_to` dipakai persis tanpa `period`.
- Rentang manual: `date_from` dan `date_to` wajib berpasangan, `date_to` ≥ `date_from`, maksimum 366 hari kalender inklusif (`ReportIndexRequest.php:25,107`). Lebih dari itu → 422 pada `date_to`.

**Filter**: `branch_id`, `doctor_id`, `status` (`AppointmentStatus`), `source` (`AppointmentSource`). Dokter atau cabang di luar lingkup, tidak ada, atau silang → 404; Superadmin hanya 404 untuk ID yang tidak ada (`ReportIndexRequest.php:119`). Urutan galat: 403 → 422 → 404.

**Lingkup data**: `Appointment::operableBy($actor, 'reports.view')` (`BuildOperationalReport.php:72`). Superadmin semua; selain itu pasangan dokter–cabang milik dokter itu, penugasan aktif asisten, atau cabang Admin, dengan syarat pasangan dokter–cabang, cabang, dan dokter berstatus aktif (`app/Models/DoctorBranch.php:33–35`). Pasangan, cabang, atau dokter yang dinonaktifkan keluar dari laporan non-Superadmin pada permintaan berikutnya. Pencabutan penugasan berlaku langsung pada permintaan berikutnya.

**Metrik** (satu `BuildOperationalReport::handle`, dipakai layar dan ekspor):

| Kunci | Definisi | Sumber |
|---|---|---|
| `registered` | Pendaftaran berstatus disetujui: `AppointmentStatus::approvedValues()` (`registered`, `waiting`, `in_service`, `completed`, `late`, `no_show`; D-641) | `BuildOperationalReport.php:88` (definisi sama dengan dashboard petugas) |
| `completed` | Status `completed` | `:92` |
| `cancelled` | Status `cancelled` | `:93` |
| `ever_late` | Pendaftaran yang pernah memiliki event `to_status = late` di `appointment_events`, dihitung sekali walau kini selesai atau batal. Label kartu "Terlambat". Tetap seperti kode sekarang | `:94` |
| `no_show` | Status `no_show` | `:95` |
| `status_counts` | Jumlah per status untuk sembilan status, dengan label dari server | `:152–163` |
| `new_patients` / `returning_patients` | Pasien unik dari kunjungan selesai dalam rentang. "Baru" bila kunjungan selesai pertamanya di seluruh klinik jatuh pada atau setelah awal rentang; "ulang" bila sebelum awal rentang. Riwayat memakai seluruh klinik tanpa lingkup dan filter pemanggil (hanya klasifikasi, angka saja) | `:179–192` |
| `practice_time.average_exam_minutes` | Rata-rata `visits.finished_at − visits.started_at` dalam detik untuk kunjungan dari pendaftaran berstatus `completed` yang `finished_at`-nya terisi, dibagi 60 dan dibulatkan ke menit bulat dengan setengah ke atas; `null` bila tidak ada kunjungan selesai dalam rentang dan filter. Satu kueri agregat atas pendaftaran terfilter yang digabung `visits` | `BuildOperationalReport::practiceTime` |
| `practice_time.after_hours_exams` | Jumlah kunjungan (satu kunjungan satu hitungan, pasien yang sama dapat terhitung lebih dari sekali) dari status pendaftaran apa pun, termasuk yang masih berjalan, yang `visits.started_at` lebih besar dari `appointment_sessions.ends_at` sesinya; sama persis tidak dihitung. `0` bila tidak ada | `BuildOperationalReport::practiceTime` |
| `session_delays.marked_sessions` | Jumlah sesi berbeda (`appointment_session_id`) yang pernah ditandai jadwal mundur, yaitu punya sedikitnya satu baris `session_delay_histories` berangka menit (`new_minutes` tidak kosong). Satu sesi dihitung sekali walau tandanya diubah, dihapus, atau sesinya dibatalkan. Rentang memakai tanggal sesi (`appointment_sessions.starts_at`, awal inklusif dan akhir eksklusif), bukan waktu tanda dibuat; filter dan lingkup petugas mengikuti pendaftaran sesi itu (sesi dihitung bila punya sedikitnya satu pendaftaran yang lolos filter dan lingkup); sesi tanpa pendaftaran tidak masuk. `0` bila tidak ada | `BuildOperationalReport::sessionDelays` |
| `session_delays.average_minutes` | Rata-rata, atas sesi-sesi di atas, dari **angka terbesar** (`MAX(new_minutes)`) yang pernah dipasang pada tiap sesi, dibulatkan ke menit bulat dengan setengah ke atas; satu sesi satu bobot berapa pun pendaftarannya. `null` bila tidak ada sesi bertanda. Alasan, catatan, dan pelaku tanda tidak dibaca dan tidak pernah masuk hasil | `BuildOperationalReport::sessionDelays` |
| `visits_by_doctor`, `visits_by_branch` | Hitung kunjungan selesai; urut jumlah menurun lalu ID | `:198–218` |
| `top_treatments`, `free_text_treatment_visits` | Lihat "Tindakan" di bawah | `:227–258` |

**Angka keterlambatan tambahan.** Laporan operasional dan ekspornya menambah empat angka per periode dan per dokter, memakai rentang dan filter yang sudah ada. Dua angka waktu praktik ada di kunci `practice_time` dan dua angka jadwal mundur di kunci `session_delays` pada tabel Metrik di atas:

| Angka | Definisi | Keadaan |
|---|---|---|
| Rata-rata lama pemeriksaan | Rata-rata `visits.finished_at − visits.started_at` untuk kunjungan selesai, menit bulat (`practice_time.average_exam_minutes`) | Terpenuhi |
| Diperiksa setelah jam praktik | Jumlah pemeriksaan yang `visits.started_at`-nya melewati `ends_at` sesinya (`practice_time.after_hours_exams`) | Terpenuhi |
| Sesi jadwal mundur | Jumlah sesi yang pernah diberi tanda jadwal mundur dalam rentang (`session_delays.marked_sessions`) | Terpenuhi |
| Rata-rata jadwal mundur | Rata-rata menit jadwal mundur per sesi, memakai **angka terbesar** yang pernah dipasang pada sesi itu, menit bulat (`session_delays.average_minutes`) | Terpenuhi |

- Aturan jadwal mundur dan tempat riwayatnya: [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md). Rumus Terlambat dan tanda "Melewati jam praktik": [05-queue/spec.md](../05-queue/spec.md).
- Kartu "Terlambat" (`ever_late`) tetap. Keempat angka tetap angka sederhana, tanpa grafik. Keempat angka tampil di kelompok kartu ketiga "Waktu praktik" ([ui.md](ui.md) §2.1, §4.1) dan di empat baris Ringkasan berkas ekspor.

**Tindakan terbanyak**
- Hanya dihitung dan ditampilkan bila `$actor->mayViewClinicalRecords()` benar (`BuildOperationalReport.php:49,60–61`); selain itu `top_treatments` kosong, `free_text_treatment_visits` = `0`, dan `can_view_treatments = false`.
- Sumber keduanya adalah rekam medis kunjungan selesai yang boleh dibaca pemanggil (`clinicallyViewableBy`).
- `top_treatments`: pilihan [bank tindakan](../06-clinical-records/spec-bank-tindakan.md) yang masih berlaku, dikelompokkan per nama **terbaru** di bank (`treatments.name`, bukan salinan nama di rekam medis), sehingga tindakan senama dari dua cabang jadi satu baris. Kesamaan huruf besar-kecil mengikuti collation kolom, dan nama yang tampil adalah nama tindakan berid terkecil di antara yang dihitung. Tindakan nonaktif tetap dihitung; pilihan yang sudah dilepas tidak. Angkanya jumlah kunjungan (satu kunjungan dihitung sekali per nama), sepuluh teratas, urut jumlah menurun lalu nama (`:33,227–243`).
- `free_text_treatment_visits`: jumlah kunjungan tanpa pilihan berlaku yang kolom tindakannya (`medical_records.treatment`) tidak kosong sesudah spasi, tab, dan baris baru di tepi dibuang; tidak masuk batas sepuluh (`:250–258`). Isi tulisannya tidak pernah keluar dari Action.
- Layar, PDF, XLSX, dan CSV menampilkan angka teks bebas sebagai baris paling akhir **"Ditulis bebas (dari teks bebas, belum sah)"**, hanya bila lebih dari nol. "Tidak ada data" tampil hanya bila tidak ada tindakan maupun teks bebas.

**Performa (REPORT-09, NFR-08)**
- Target: rekap tampil ≤ 5 detik dan pekerjaan rekap ≤ 30 menit.
- **Belum terbukti.** Tidak ada folder `tests/Load/` dan tidak ada skrip k6 di repo. Yang ada hanya uji jumlah query laporan yang tetap saat data bertambah (sembilan `SELECT` agregat; [tests.md](tests.md) §3).
- Target dan jadwal pengukuran diputuskan user kemudian; lihat §8. Dokumen ini tidak menyatakan target terpenuhi.

### 4.2 Audit log (halaman)

Sumber: `app/Http/Controllers/Admin/AuditLogController.php`, `app/Actions/Admin/ListAuditLogs.php`, `app/Support/Audit/AuditLogViewerScope.php`, `BranchAuditScope.php`, `PracticeAuditScope.php`, `app/Http/Resources/AuditLogResource.php`.

**Akses dan bentuk**
- Halaman baca-saja: satu route GET; membuka halaman tidak menulis log. Gerbang halaman adalah ability `view-audit-log` di `AuditLogPolicy` (izin `audit-log.view` dan salah satu role superadmin, admin, doctor, assistant; D-581, D-584), dipanggil `IndexAuditLogRequest::authorize()` lewat Gate (`app/Http/Requests/Admin/IndexAuditLogRequest.php:17–20`) tanpa logika izin sendiri.
- Daftar terbaru dulu (`created_at`, lalu `id` menurun). Pelaku dimuat sebagai nama akun saja; subjek tidak dimuat, objek tampil tipe berlabel + ID.

**Lingkup lihat** (`AuditLogViewerScope`, ditentukan role dan hubungan; izin langsung tidak ada):

| Lingkup (`scope`) | Pemirsa | Yang tampil |
|---|---|---|
| `all` | Superadmin | Semua kelompok dan semua catatan, termasuk catatan tanpa cabang |
| `branches` | Admin cabang | Catatan yang tertaut ke cabangnya, hanya kelompok `access`, `medical-edit-rights`, `schedules`, `appointments`, `doctor-settings`, `branches` (semua aksi) dan kelompok `auth` hanya aksi `issue_manual_password_reset` dan `create_temporary_account` (`BranchAuditScope.php`). Login, ganti password, dan OTP pengguna tidak tampil. Catatan tanpa cabang tidak tampil |
| `practice` | Dokter | Catatan operasional praktik sendiri (`medical-edit-rights`, `schedules`, `appointments`, `doctor-settings`, dan `access` untuk 7 aksi di `PracticeAuditScope::ACCESS_ACTIONS`) di semua cabang praktiknya, ditambah `medical-records` dan `medical-files` kunjungan yang ia tangani (metadata saja), dan `view_cross_doctor_history` bila ia pembaca atau pemilik data yang dibaca |
| `practice` | Asisten | Hanya catatan operasional praktik dokter yang dibantu pada penugasan berstatus aktif saat halaman dibuka; dicabut → hilang. Tidak pernah `medical-*` |
| `branches_practice` | Akun ganda (Admin + dokter/asisten) | Gabungan; `medical-*` hanya dari lingkup dokternya |

- Gagal-tertutup: tanpa klausul lingkup apa pun, kueri tidak mengembalikan baris (`AuditLogViewerScope.php:171`). Role dokter tanpa profil dokter tidak punya praktik dan tidak punya akses `medical-*` (`:77–80`); asisten tanpa penugasan aktif dan Admin tanpa cabang melihat kosong.
- `medical-records` dan `medical-files` tidak pernah diberi baris cabang dan selalu disaring ulang saat dibaca bagi Admin (dua lapis; `BranchAuditScope::NEVER_LOG_NAMES`, `:25`).
- Detail catatan multi-cabang disaring ke irisan cabang pemirsa agar ID atau nama cabang lain tidak bocor (`AuditLogViewerScope::detailBranchIds`, `AuditLogResource::limitToBranches`).
- Kelompok yang boleh dipilih di filter = kelompok yang boleh dilihat pemirsa (`allowedLogNames`); nilai di luar itu → 422.

**Filter dan urutan**
- `log_name`, `causer` (potongan nama akun pelaku, tanpa membedakan huruf besar-kecil; catatan tanpa pelaku tidak ikut), rentang `date_from` + `date_to` (berpasangan; awal inklusif, akhir eksklusif hari berikutnya menurut kalender zona klinik; tanpa batas panjang rentang), `per_page`, urut (`time`, `causer`).
- Semua filter digabung dengan AND di dalam lingkup pemirsa. Aturan umum daftar (paginasi, urut): [design/04-components/04-data-table.md](../../design/04-components/04-data-table.md).

**Pembatasan isi (tolak secara bawaan)**
- `AuditLogResource::RULES` (`app/Http/Resources/AuditLogResource.php:36–76`) menentukan per kelompok dan per aksi: properti tingkat atas yang tampil (`info`), apakah `before`/`after` tampil (`diff`), dan nama field berubah. Kelompok atau aksi yang tidak terdaftar: semua properti ditolak (`DENY_ALL`, `:26`).
- Kunci properti yang namanya memuat `password`, `otp`, `token`, `secret`, atau `hash` dibuang di kedalaman berapa pun (`:23`).
- Nilai klinis, nilai identitas pasien, dan nama berkas asli tidak pernah dikirim ke siapa pun. Untuk kelompok medis dan data pasien yang `restricted`, hanya metadata (siapa, kapan, apa, ID objek) dan nama field yang berubah yang tampil.
- Pembatasan sama untuk semua pemegang, tanpa memandang izin klinis lain.

| Kelompok | Tampil | Disembunyikan |
|---|---|---|
| `auth` | `user_id`, `result`, `method`, `verification_method`, `reason`, `branch_id` (hanya `create_temporary_account` untuk akun asisten buatan Admin cabang, D-627) | properti lain |
| `branches` | `branch_id`, `contact_phone_changed` (penanda tanpa nomor, D-617), `before`, `after` (untuk aksi jam buka cabang: peta `monday` … `sunday` ke `HH:MM-HH:MM` atau kosong bila tutup, atau isi pengecualian `date`, `is_closed`, `opens_at`, `closes_at`, `reason`; D-620) | nomor kontak cabang tidak pernah disimpan di catatan (D-612) |
| `access` | `giver_user_id`, `receiver_user_id`, `scope`, `before`, `after` | tidak ada |
| `schedules` | `doctor_id`, `branch_id`, `reason`, `affected_appointment_ids`, `before`, `after` | tidak ada |
| `medical-edit-rights` | `giver_user_id`, `receiver_user_id`, `scope`, `before`, `after` | tidak ada |
| `system-settings` | `key`, `keys` (daftar nama kunci Kontak bantuan yang berubah, D-617), `before`, `after`; `update_audit_retention` hanya `key`, `log_name`, `before`, `after`; `update_branch_session_quota` hanya `branch_id`, `before`, `after` (masing-masing `initial_capacity` dan `max_capacity`; D-625) | nomor kontak tidak pernah disimpan di catatan (D-612) |
| `tooth-conditions` | `code`, `before`, `after` | tidak ada |
| `treatments` | `code`, `branch_id`, `before`, `after` | tidak ada |
| `doctor-settings` | `doctor_id`, `before`, `after` | tidak ada |
| `consents` | `consent_type`, `version`, `previous_version` | isi teks tidak disimpan |
| `whatsapp` | `session`, `result`, `device_unlinked`, `error_code` | tidak ada |
| `reports` | `filters`, `format`, `includes_treatments` | tidak ada |
| `appointments` | `source`, `appointment_session_id`, `method`, `cancellation_reason`, `before`, `after` | tidak ada |
| `patients` | `update_patient_identity`: nama field berubah dan penanda `phone_changed`; aksi lain: `reason`, `before`, `after` | nilai identitas (NIK, alamat, tanggal lahir, jenis kelamin) tersimpan di `before` dan `after` tetapi tidak ditampilkan; nomor HP anggota tidak disimpan di catatan |
| `medical-records` | Per aksi: `version`, `method`, `delegation_ids`, `giver_user_id`, `change_request_id`, `tooth_number`, `field`, `old`/`new` (status atau boolean pada visibilitas dan permintaan perubahan), `patient_id`, `doctor_ids`, `sources`, `source`, `visit_ids`; nama field berubah untuk `save_medical_record` dan `save_follow_up`; `update_patient_dentition`: seluruh isi disembunyikan | seluruh nilai catatan, tindak lanjut, odontogram, ukuran periodontal, nilai jenis gigi |
| `medical-files` | `visit_id`, `size`, `mime_type`, `old`/`new` (boolean) | nama berkas asli |

- Risiko yang diterima: teks alasan bebas yang ditampilkan (`cancellation_reason`, `reason`, `verification_method`) diisi petugas dan dapat memuat identitas atau situasi pasien; nama field yang berubah terlihat walau nilainya tidak; nilai klinis dan identitas tetap tersimpan di `activity_log` dan akses langsung ke database di luar aplikasi tidak dilindungi halaman ini. Ringkasan risiko: [04-security-privacy.md](../../04-security-privacy.md) §Ancaman.

**Penulisan dan penghubung**
- Penulis log (`activity(...)->log(...)`) tidak berubah. `config/activitylog.php:17` memasang `LogActivityWithBranches` sebagai Action penulis; setelah catatan tersimpan ia menulis baris penghubung cabang dan praktik. Ia tidak membuka transaksi sendiri: bila penulis log dipanggil di dalam transaksi, rollback membatalkan catatan dan baris penghubungnya (`app/Support/Audit/LogActivityWithBranches.php:20–61`).
- Baris cabang hanya untuk jenis di `BranchAuditScope`; baris praktik dokter hanya untuk jenis di `PracticeAuditScope`. Aturan penentu cabang dan pasangan praktik ada di `ResolveActivityBranchIds` dan `ResolveActivityPracticePairs`, satu sumber untuk penulisan dan isi ulang. Rincian: [data.md](data.md) §2 Invarian.
- Reset password manual dan akun sementara yang menargetkan pasien murni dipetakan ke cabang pelaku saat catatan ditulis (Superadmin = tanpa cabang). Catatan lama tidak diisi ulang (`ResolveActivityBranchIds.php:101–138`).
- Isi ulang catatan lama: hanya jenis yang cabangnya pasti, idempoten, per batch 500, tidak menghapus apa pun.
- Cabang NULL pada pasangan praktik berarti berlaku di semua cabang dokter; dipakai untuk `update_late_tolerance`.

### 4.3 Audit aksi milik domain lain

Aturan penulisan dan katalog aksi ada di [spec-audit-aksi.md](spec-audit-aksi.md) §4.3.

### 4.4 Masa simpan dan pembersihan catatan audit

**Aturan yang berlaku.**
- Masa simpan diatur per kelompok audit (kelompok yang sama dengan saringan "Jenis log"), hanya oleh Superadmin.
- Empat kelompok terkunci selamanya, tidak bisa diatur dan tidak pernah dihapus: **Rekam medis** (`medical-records`), **Berkas medis** (`medical-files`), **Hak ubah rekam medis** (`medical-edit-rights`), **Pengaturan sistem** (`system-settings`).
- Dua belas kelompok lain bawaan 365 hari (1 tahun = 365 hari), dengan pilihan tetap **1 tahun, 2 tahun, 3 tahun, 5 tahun, 10 tahun, Selamanya**: `auth`, `access`, `schedules`, `doctor-settings`, `appointments`, `patients`, `branches`, `tooth-conditions`, `treatments`, `consents`, `whatsapp`, `reports`. Tidak ada nilai di bawah 1 tahun dan tidak ada isian angka bebas. Kelompok terkunci ditolak di server, bukan hanya disembunyikan di layar.
- Catatan tanpa `log_name` atau dengan `log_name` yang tidak dikenal tetap 365 hari.
- Memperpendek masa simpan: sebelum disimpan tampil peringatan dengan perkiraan jumlah catatan yang akan terhapus pada pembersihan berikutnya ("tidak bisa dikembalikan"), lalu Superadmin wajib konfirmasi. Penghapusan tetap terjadi pada jadwal harian 03:00; sebelum jam itu perubahan dapat dibatalkan dengan mengembalikan pengaturan. Tidak ada penghapusan seketika.
- Setiap perubahan masa simpan diaudit di kelompok `system-settings` (aktor, kelompok, nilai lama dan baru); nilai sama tidak diaudit.
- Nilai bawaan sama dengan perilaku sebelum fitur ini untuk kelompok yang bisa diatur; dua kelompok yang dulu 365 hari menjadi terkunci selamanya (Hak ubah rekam medis dan Pengaturan sistem).
- Hak lihat tidak berubah. Kelompok **Hak ubah rekam medis** tampil bagi pelaku yang dulu melihat aksi delegasi di `access` (Superadmin semua; Admin cabangnya; dokter dan asisten untuk praktiknya) dan **bukan** log medis untuk aturan visibilitas.
- Jejak lima aksi delegasi edit medis (`grant_medical_edit_delegation`, `revoke_medical_edit_delegation` termasuk pencabutan berantai dari `revoke_assignment`, `request_medical_edit_delegation`, `approve_medical_edit_delegation_request`, `reject_medical_edit_delegation_request`) disimpan selamanya di kelompok `medical-edit-rights`, termasuk catatan lama yang dulu di `access`: dipindah satu kali, hanya nama kelompok yang diganti, tidak ada yang dihapus. Aksi `revoke_assignment` sendiri bukan bagian dari lima aksi itu dan tetap di `access`.
- Riwayat perubahan jenis gigi (`update_patient_dentition`) disimpan di `medical-records` (tidak dibersihkan), termasuk jejak lama yang dulu di `patients`. Isinya tetap tersembunyi penuh di halaman Audit log, dan hak lihat tidak berubah: Admin, dokter, dan asisten tidak melihatnya. Pemilik aturan jenis gigi: [07-odontogram/spec.md](../07-odontogram/spec.md).
- Layar, props, validasi, dan teks pengaturan masa simpan: [11-admin-settings/spec.md](../11-admin-settings/spec.md). Aturan retensi umum: [04-security-privacy.md](../../04-security-privacy.md) §Audit.

**Baris "Pengiriman WhatsApp".**
- Baris masa simpan **"Pengiriman WhatsApp"**: bawaan 1 tahun, pilihan sama dengan di atas, **bukan** kelompok terkunci. Baris ini mengatur catatan pengiriman WhatsApp (OTP dan pemberitahuan; tabel milik [12-whatsapp-service/data.md](../12-whatsapp-service/data.md)), bukan kelompok `whatsapp` di audit log, dan dibersihkan pada jadwal 03:00 oleh perintah tersendiri. Bukan data medis. Tabel kaitan pesan `appointment_whatsapp_messages` ([09-notifications/data.md](../09-notifications/data.md) §1.2) tidak diatur baris ini dan tidak ikut pembersihan apa pun: disimpan selamanya (D-851).
- Kebijakan penghapusan data nyata ([OQ-10](../../09-open-items.md#oq-10)) tetap terbuka dan wajib diputuskan sebelum data nyata; pilihan 10 tahun atau Selamanya tidak menjawabnya (§8).

**Keadaan kode sekarang** (satu-satunya pemilik isi ini; [04-security-privacy.md](../../04-security-privacy.md#kelompok-dan-masa-simpan) hanya menautkan ke sini):
- Masa simpan tersimpan di satu baris `system_settings` berkunci `audit_retention` (`SystemSettingKey::AuditRetention`): peta `log_name` → `1`, `2`, `3`, `5`, `10`, atau `null` (Selamanya). Kelompok atau baris yang tidak ada = 1 tahun; N tahun = N × 365 hari. Empat kelompok terkunci dan dua belas kelompok yang dapat diatur ada di satu tempat, `app/Support/Audit/AuditRetention.php`; kunci peta tambahan `whatsapp-deliveries` (baris "Pengiriman WhatsApp") bukan kelompok audit dan tidak masuk daftar kelompok.
- `activitylog:clean --force` harian 03:00 zona klinik (`routes/console.php:18`) dan perintah manual memakai `CleanAuditLogs`: tiap kelompok yang dapat diatur memakai nilainya sendiri (bawaan 365 hari); kelompok terkunci dan Selamanya tidak pernah dihapus. `--days` (atau `clean_after_days = 365`) hanya berlaku untuk `log_name` kosong atau tak dikenal; argumen `log` membatasi ke satu kelompok. Menyimpan pengaturan tidak menghapus apa pun. Catatan pengiriman WhatsApp dibersihkan perintah terpisah `app:clean-whatsapp-delivery-attempts` (harian 03:00 zona klinik, `routes/console.php:19–20`; `app/Actions/Whatsapp/CleanWhatsappDeliveryAttempts.php`): menghapus catatan `whatsapp_delivery_attempts` (semua jenis) yang `created_at`-nya lebih tua dari N × 365 hari menurut kunci `whatsapp-deliveries` (bawaan 1 tahun, Selamanya tidak menghapus; tepat di batas dipertahankan), tanpa menyentuh `activity_log`, `otp_challenges`, `notifications`, atau `system_settings`; `activitylog:clean` tetap hanya untuk catatan aktivitas.
- Lima aksi delegasi tertulis ke `medical-edit-rights` dan `update_patient_dentition` ke `medical-records`. Catatan lama dipindah satu kali oleh migrasi `2026_12_14_100000_move_audit_log_groups_for_medical_edit_rights_and_dentition` (hanya `log_name`, idempoten, tanpa hapus; `down()` mengembalikan berdasarkan nama aksi).
- Rute simpan `PATCH admin/settings/audit-retention` (`admin.settings.audit-retention.update`), hanya Superadmin pemegang `settings.manage`: satu baris per permintaan (`log_name` = salah satu dua belas kelompok yang dapat diatur atau `whatsapp-deliveries`, `retention` = `1`, `2`, `3`, `5`, `10`, `forever`, `confirm_shorten`). Kelompok terkunci, nama lain, dan nilai di luar pilihan → 422; memperpendek tanpa `confirm_shorten` → 422; nilai sama tidak menulis dan tidak diaudit. Audit: `system-settings`, aksi `update_audit_retention`, properti `key`, `log_name`, `before`, `after`. Rute simpan pengaturan umum `PATCH admin/settings` tidak ada (405); kunci `audit_retention` hanya dapat diubah lewat rute di atas, dan kuota diubah lewat `PATCH admin/settings/session-quotas` ([../11-admin-settings/backend.md](../11-admin-settings/backend.md)).
- `GET admin/settings` mengirim prop `auditRetention` (17 baris: 16 kelompok berurutan §6.1, lalu "Pengiriman WhatsApp" (`whatsapp-deliveries`); `log_name`, `label`, `locked`, `retention`, dan untuk baris yang dapat diatur `estimates` = pilihan yang lebih pendek dari nilai sekarang → jumlah catatan baris itu yang lebih tua dari batas pilihan; untuk Pengiriman WhatsApp dihitung dari `whatsapp_delivery_attempts.created_at`, semua jenis). Layar: seksi "Masa simpan catatan aktivitas" di Pengaturan sistem, hanya Superadmin ([11-admin-settings/ui.md](../11-admin-settings/ui.md) §2.A).
- Baris penghubung cabang dan praktik ikut terhapus lewat FK cascade saat catatan dihapus (`domains/10-reports-audit/data.md` §1).

### 4.5 Hapus permanen data bukan medis

- Hapus permanen hanya untuk data bukan medis: catatan aktivitas sesuai masa simpan per kelompok (§4.4) dan sesi login kedaluwarsa. Kelompok rekam medis tetap selamanya.
- Keadaan kode: `CleanAuditLogs::execute` menghapus baris `activity_log` dengan `->delete()` per kelompok menurut masa simpannya (§4.4). `InvalidateOtherSessions` menghapus baris sesi login akun, termasuk sesi yang masih aktif, saat ganti atau reset password dan saat akun dinonaktifkan (`app/Actions/Auth/InvalidateOtherSessions.php:11–17`; milik [01-auth-account/backend.md](../01-auth-account/backend.md)). Ini lebih luas daripada aturan "sesi login kedaluwarsa"; selisihnya belum diputuskan (§8). Penghapusan sesi yang kedaluwarsa oleh Laravel: `[VERIFIKASI]` (tidak ada kodenya di repo). Tidak ada hapus permanen data medis. Aturan umum DB: [03-data-model.md](../../03-data-model.md) §Aturan DB umum.

### 4.6 Audit aksi WhatsApp

**Sudah di kode (aksi per sesi):** aksi tulis diaudit di kelompok `whatsapp` dengan properti tanpa QR, nomor lengkap, isi pesan, URL, dan secret: `reset_whatsapp_pairing` (sambung ulang nomor utama atau nomor cabang), `connect_whatsapp_session` (hubungkan cabang yang belum punya sesi), dan `delete_whatsapp_session` (hapus sesi nomor utama atau cabang), dan `open_whatsapp_qr` (membuka kode QR sesi yang perlu scan QR; `result` `success`, `unavailable` bila layanan menjawab QR belum siap, atau `failed`; tidak dicatat bila tidak ada QR yang diminta), masing-masing dengan properti `session` (`main` atau `branch:<id>`), `result`, `device_unlinked` (kosong untuk `open_whatsapp_qr`), `error_code`, dicatat juga saat gagal (D-885, D-481).

**Sudah di kode (aksi Antrean pesan):** "Kirim sekarang" (`send_whatsapp_message_now`, label "Kirim sekarang pesan WhatsApp") dan "Kirim ulang" (`resend_whatsapp_message`, label "Kirim ulang pesan WhatsApp") diaudit di kelompok `whatsapp` dengan properti hanya `session` (pengirim pesan; boleh kosong bila belum diisi), `result`, dan `error_code`; tanpa subjek model, nomor, isi pesan, dan `request_id`. Dicatat juga saat ditolak atau gagal, dan tidak dicatat saat 403 atau 404. `result` Kirim sekarang: `success`, `not_waiting`, `not_found`, `failed`; Kirim ulang: `success` atau `rejected` dengan `error_code` kode tolak. Aturan lengkap, termasuk `error_code` per hasil: [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §4.19.

Tidak ada tombol untuk OTP dan kode OTP tidak pernah tampil. Pembacaan status dan pembacaan antrean tidak diaudit; membuka halaman QR diaudit hanya bila QR benar-benar diminta (D-481). Hak lihat kelompok `whatsapp` sekarang: hanya lingkup `all` (Superadmin); `whatsapp` tidak ada di `BranchAuditScope::ADMIN_LOG_NAMES` (`BranchAuditScope.php:17`) maupun di jenis praktik (`PracticeAuditScope.php:16–26`), sehingga Admin cabang tidak melihat jejak aksi WhatsApp cabangnya sendiri. Apakah itu berubah belum diputuskan (§8). Hak aksi (Superadmin semua; Admin cabang untuk cabangnya, tanpa nomor utama dan tanpa OTP): [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) dan [11-admin-settings/spec.md](../11-admin-settings/spec.md).

Keadaan kode: dua aksi Antrean pesan diaudit lewat `app/Actions/Admin/AuditWhatsappMessage.php` (dipanggil `SendWhatsappMessageNow` dan `ResendAppointmentWhatsapp`), labelnya di `lang/id/audit-log.php`, dan ketiga propertinya sudah ada di `AuditLogResource::RULES`. Empat aksi per sesi diaudit lewat `AuditWhatsappSession` (`app/Actions/Admin/AuditWhatsappSession.php:13-21`; dipanggil `ResetWhatsappPairing.php:25-38`, `ConnectWhatsappBranch.php:26-45`, `DeleteWhatsappSession.php:25-38`, dan `WhatsappConnectionController::requestAuditedQr`); label di `lang/id/audit-log.php:120-123` dan properti yang tampil di `AuditLogResource::RULES` (`session`, `result`, `device_unlinked`, `error_code`). Admin cabang sudah dapat menjalankan aksi untuk cabangnya (ability `manage-whatsapp-branch`, [12-whatsapp-service/backend.md](../12-whatsapp-service/backend.md) §4 A), tetapi belum melihat jejaknya ([OQ-123](../../09-open-items.md#oq-123)).

### 4.7 Audit pembatalan sesi otomatis; riwayat jadwal mundur bukan catatan aktivitas

Aturan yang memicu pembatalan sesi otomatis milik [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md); domain ini hanya menetapkan bahwa pembatalan itu tercatat.

1. **Pembatalan sesi otomatis.** Setiap sesi yang dibatalkan otomatis karena jadwal, jam buka cabang, atau pengecualian/cuti diubah dicatat di catatan aktivitas, satu catatan per sesi: aktor (pihak yang mengubah jadwal, jam buka, atau pengecualian), sesi yang dibatalkan, dan alasan. Dasar: BR-06 (perubahan jadwal atau sesi diaudit).
2. **Jadwal mundur.** Riwayat pasang, ubah, dan hapus jadwal mundur bukan catatan aktivitas: tidak masuk kelompok audit (§6.1), tidak punya baris masa simpan, dan tidak ikut pembersihan di §4.4. Isi dan aturan simpannya milik [03-schedule-sessions/data.md](../03-schedule-sessions/data.md#1-tabel-milik-domain).
3. Nama aksi pembatalan sesi otomatis `auto_cancel_session`, di kelompok `schedules` (D-687 di [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md#7-keputusan--alasan)). `reason` tampil sebagai nilai mentah (mis. `pattern_changed`), sama seperti `state`.
4. Aturan penulisan yang sama dengan aksi lain: [spec-audit-aksi.md](spec-audit-aksi.md) §4.3 (transaksi yang sama, tanpa data berlebih).

**Keadaan kode sekarang:** pembatalan sesi otomatis dan catatannya sudah ada (`ReconcileAffectedSessions::cancel` menulis `auto_cancel_session` di kelompok `schedules`, satu catatan per sesi, D-687); riwayat jadwal mundur sudah ada di tabel domain sesi `session_delay_histories` dan tidak menulis catatan aktivitas; baris tabel aksi: [spec-audit-aksi.md](spec-audit-aksi.md) §4.3.

## 5. Status & transisi

Tidak ada.

## 6. Istilah & enum

### 6.1 Kelompok audit (`log_name`)

Satu katalog, domain pemilik aksi menautkan. Label dari `lang/id/audit-log.php` (`logs`). Penampil: kelompok mana yang tampil bagi Admin cabang (A), dokter (D), asisten (S); Superadmin melihat semua.

| `log_name` | Label | Aksi (ringkas, lihat §4.3) | A | D | S | Masa simpan |
|---|---|---|---|---|---|---|
| `medical-records` | Rekam medis | `save_medical_record`, `save_follow_up`, `save_odontogram`, `save_periodontal`, `update_medical_record_visibility`, `reject_medical_change_request`, `conflict_medical_change_request`, `view_cross_doctor_history`, `view_medical_records`, `print_visit_summary`, `update_patient_dentition` | tidak | kunjungan sendiri (jenis gigi: tidak) | tidak | Selamanya, terkunci |
| `medical-files` | Berkas medis | `upload_medical_file`, `download_medical_file`, `update_medical_file_visibility` | tidak | kunjungan sendiri | tidak | Selamanya, terkunci |
| `medical-edit-rights` | Hak ubah rekam medis | Lima aksi delegasi edit medis (§4.4) | cabangnya | praktiknya | praktik dokter yang dibantu | Selamanya, terkunci |
| `system-settings` | Pengaturan sistem | `update_system_setting`, `update_audit_retention`, `update_branch_session_quota` (kuota awal dan batas maksimal satu cabang; ditulis juga saat Admin cabang mengubah kuota cabangnya, tetapi tidak tampil bagi Admin cabang karena kelompok ini tidak ada di lingkup `branches`, D-625) | tidak | tidak | tidak | Selamanya, terkunci |
| `auth` | Akun & login | §4.3 | dua aksi petugas | tidak | tidak | 365 hari bawaan, bisa diatur |
| `access` | Hak akses | §4.3 (tanpa lima aksi delegasi) | ya | 7 aksi praktik | 7 aksi praktik | 365 hari bawaan, bisa diatur |
| `schedules` | Jadwal & sesi | §4.3 | ya | ya | ya | 365 hari bawaan, bisa diatur |
| `doctor-settings` | Pengaturan dokter | `update_late_tolerance` | ya | ya | ya | 365 hari bawaan, bisa diatur |
| `appointments` | Pendaftaran | `cancel_appointment`, `reschedule_appointment` | ya | ya | ya | 365 hari bawaan, bisa diatur |
| `patients` | Data pasien | `update_patient_identity`, `move_patient_to_account`, `link_patient_to_account` | tidak | tidak | tidak | 365 hari bawaan, bisa diatur |
| `branches` | Cabang | `create_branch`, `update_branch`, `update_branch_opening_hours`, `create_branch_opening_exception`, `update_branch_opening_exception`, `delete_branch_opening_exception` | ya | tidak | tidak | 365 hari bawaan, bisa diatur |
| `tooth-conditions` | Kondisi gigi | `create_tooth_condition`, `update_tooth_condition` | tidak | tidak | tidak | 365 hari bawaan, bisa diatur |
| `treatments` | Bank tindakan | `create_treatment`, `update_treatment` | tidak | tidak | tidak | 365 hari bawaan, bisa diatur |
| `consents` | Teks persetujuan | `create_consent_text`, `publish_consent_text` | tidak | tidak | tidak | 365 hari bawaan, bisa diatur |
| `whatsapp` | WhatsApp | `reset_whatsapp_pairing`, `connect_whatsapp_session`, `delete_whatsapp_session`, `open_whatsapp_qr`, `send_whatsapp_message_now`, `resend_whatsapp_message` | tidak | tidak | tidak | 365 hari bawaan, bisa diatur |
| `reports` | Laporan | `export_operational_report` | tidak | tidak | tidak | 365 hari bawaan, bisa diatur |

Kelompok yang ditulis kode: 16 (`lang/id/audit-log.php`, `logs`): empat terkunci, dua belas bisa diatur (`app/Support/Audit/AuditRetention.php`). "Pengiriman WhatsApp" (§4.4) adalah baris masa simpan tambahan (baris ke-17 di layar, label `lang/id/system-settings.php`), bukan kelompok audit log; filter Jenis log tetap 16 kelompok.

Kolom A/D/S sumber: `BranchAuditScope`, `PracticeAuditScope`. Aksi `auth` bagi Admin hanya `issue_manual_password_reset` dan `create_temporary_account`.

### 6.2 Istilah

| Istilah | Arti |
|---|---|
| Kelompok audit | Satu nilai `log_name`; sama dengan saringan "Jenis log". Satuan pengaturan masa simpan |
| Masa simpan | Lamanya catatan satu kelompok catatan aktivitas, atau catatan pengiriman WhatsApp (baris "Pengiriman WhatsApp"), disimpan sebelum dihapus oleh pembersihan harian |
| Kelompok terkunci | Kelompok yang masa simpannya Selamanya dan tidak bisa diatur (empat kelompok, §4.4) |
| Lingkup lihat (`scope`) | Nilai `all`, `branches`, `practice`, `branches_practice` (§4.2) |
| Riwayat perubahan per cabang | Audit log yang dibatasi pada catatan yang berkaitan dengan cabang Admin: hanya jenis operasional cabang, tanpa `medical-*`. Reset password manual dan akun sementara berobjek pasien dipetakan ke cabang pelaku |
| Lingkup praktik | Batas riwayat perubahan dokter dan asisten: pasangan (dokter, cabang) praktiknya; asisten hanya dokter yang ia bantu dengan penugasan aktif saat halaman dibuka; ditentukan role; tanpa klausul = nol baris (gagal-tertutup) |
| Riwayat perubahan praktik | Audit log yang dibatasi lingkup praktik: dokter melihat catatan operasional praktiknya dan `medical-*` kunjungan yang ia tangani tanpa isi klinis; asisten hanya operasional; akun ganda = gabungan |
| Periode (`period`) | Nilai `day`, `week`, `month`; label layar Hari, Minggu, Bulan |
| Format ekspor | Nilai `pdf`, `xlsx`, `csv` (`ExportOperationalReport::FORMATS`) |
| Ekspor | Hasil yang dibuat sistem (laporan); berkas yang sudah ada disebut "Unduh" (lihat [design/05-ux-writing.md](../../design/05-ux-writing.md)) |

Indeks istilah: [README.md](../../README.md) §Indeks istilah menautkan ke bagian ini.

## 7. Keputusan & alasan

- D-526 — Jadwal mundur hanya mengumpulkan data (riwayat pasang, ubah, hapus tanpa hapus permanen; alasan terstruktur; jam mulai praktik sebenarnya per sesi). Kutipan user: "abaikan improve nya fokus ke gathering data yang berdampak". Tidak ada pengolahan atau perkiraan otomatis.
- D-544 — Riwayat jadwal mundur adalah data domain sesi, bukan catatan aktivitas, sehingga tidak ikut pembersihan otomatis dan tidak punya masa simpan; alasan: datanya untuk perkiraan di masa depan, kecil, tanpa data medis atau identitas pasien, dan masa simpan bawaan 365 hari akan menghapusnya sebelum terpakai.
- D-527 — Laporan dan ekspor menambah empat angka keterlambatan; rata-rata menit jadwal mundur memakai angka terbesar per sesi (jawaban user); "Pernah Terlambat" tetap; tetap angka sederhana tanpa grafik ramai (SOUL B3).
- D-763 — "Diperiksa setelah jam praktik" dihitung per pemeriksaan: satu kunjungan satu hitungan (pasien yang sama dapat terhitung lebih dari sekali), termasuk kunjungan yang belum selesai, bila `visits.started_at` lebih besar dari `ends_at` sesinya (sama persis tidak dihitung); alasan: keputusan orchestrator 17 Des 2026 sebagai wakil user, dilaporkan ke user; sejalan dengan aturan antrean bahwa pasien yang mulai diperiksa setelah `ends_at` dihitung dilayani setelah jam praktik.
- D-764 — Dua angka waktu praktik tampil di kelompok kartu ketiga "Waktu praktik" berlabel "Rata-rata lama pemeriksaan" dan "Diperiksa setelah jam praktik"; rata-rata dalam menit bulat dibulatkan setengah ke atas ("24 menit"), "—" bila tanpa data, hitungan "0" bila tanpa data; server mengirim bilangan bulat di `practice_time` dan ekspor menulis dua baris Ringkasan dengan teks yang sama; alasan: usulan mandor disetujui orchestrator 17 Des 2026 agar layar dan berkas tidak berbeda dan tujuh kartu lama tidak berubah.
- D-769 — Sesi yang pernah ditandai jadwal mundur dihitung sekali per sesi, juga bila tandanya diubah, dihapus, atau sesinya kemudian dibatalkan; rentang memakai tanggal sesi, dan filter serta lingkup petugas mengikuti pendaftaran sesi itu; alasan: D-527 menghitung sesi yang "pernah" ditandai, dan semua angka laporan memakai rentang dan filter yang sama. Akibatnya: tanda yang salah lalu cepat dikoreksi tetap dihitung dengan angka terbesarnya (dipasang 60 lalu diubah 10 dihitung 60), karena angka terbesar adalah pilihan user (D-527).
- D-770 — Dua angka jadwal mundur tampil di kelompok kartu "Waktu praktik" berlabel "Sesi jadwal mundur" dan "Rata-rata jadwal mundur", dalam menit bulat dibulatkan setengah ke atas ("28 menit"), "0" dan "—" bila tanpa data; server mengirimnya di `session_delays` dan ekspor menulis dua baris Ringkasan dengan teks yang sama; alasan: sejalan dengan D-764 dan keempat angka tetap satu baris kartu.
- D-772 — Di halaman Laporan pada lebar 390 dan 768 px, angka kartu yang labelnya membungkus menjadi dua baris turun sehingga tidak sejajar dengan angka kartu sebelahnya, dan keadaan ini dibiarkan; alasan: keputusan user 17 Des 2026.
- D-530 — Sesi yang dibatalkan otomatis dicatat di catatan aktivitas dengan aktor, sesi, dan alasan, sesuai BR-06 (perubahan jadwal atau sesi diaudit).
- D-600 — Kelompok baru bernama `medical-edit-rights` ("Hak ubah rekam medis") menampung lima aksi delegasi edit; `revoke_assignment` tetap di `access`. Catatan lama dipindah satu kali oleh satu migrasi data (hanya `log_name`, idempoten, tanpa hapus; baris cabang dan praktik tetap). Hak lihat sama dengan aksi delegasi di `access` dulu (Superadmin semua; Admin cabangnya; dokter dan asisten praktiknya) dan kelompok ini bukan log medis untuk aturan visibilitas; alasan: jejak siapa memberi hak ubah rekam medis harus tersimpan selamanya (D-451) tanpa mengubah siapa yang melihatnya.
- D-601 — `update_patient_dentition` ditulis ke `medical-records` dan jejak lama dipindah dari `patients` oleh migrasi yang sama; isinya tetap tersembunyi penuh, dibuktikan test bahwa Admin, dokter, dan asisten tetap tidak melihatnya; alasan: riwayat jenis gigi adalah jejak medis yang tidak boleh dibersihkan.
- D-602 — Masa simpan tersimpan sebagai satu kunci `audit_retention` di `system_settings`: peta `log_name` → `1`, `2`, `3`, `5`, `10`, `null` (Selamanya); kelompok atau kunci yang tidak ada = 1 tahun; N tahun = N × 365 hari; `log_name` kosong atau tak dikenal tetap 365 hari (`--days` hanya untuk itu). Daftar empat kelompok terkunci dan dua belas kelompok yang dapat diatur ada di satu tempat (`AuditRetention`); alasan: satu tempat simpan yang mudah dibaca pembersihan dan layar, tanpa tabel baru.
- D-603 — Simpan lewat rute tersendiri `PATCH admin/settings/audit-retention` (satu kelompok per permintaan; pilihan `1`, `2`, `3`, `5`, `10`, `forever`; kelompok terkunci dan angka lain 422; memperpendek wajib `confirm_shorten`; nilai sama tanpa tulis dan tanpa audit; audit `update_audit_retention` di `system-settings` dengan `forever` untuk Selamanya). Kunci `audit_retention` tidak lewat rute kuota; alasan: bentuk nilainya peta, bukan bilangan bulat kuota, dan kelompok terkunci harus ditolak di server.
- D-604 — Layar membaca prop `auditRetention` (16 baris berurutan §6.1, ditambah baris ke-17 "Pengiriman WhatsApp" pada D-826) dengan perkiraan jumlah catatan per pilihan yang lebih pendek, dihitung dengan satu query agregat; alasan: peringatan memperpendek butuh angka yang benar tanpa bebankan satu query per kelompok.
- D-617 — Properti `keys` (kelompok `system-settings`, aksi selain `update_audit_retention`) dan `contact_phone_changed` (kelompok `branches`) ditampilkan di Audit log sebagai keterangan, berlabel "Pengaturan yang berubah" dan "Nomor kontak cabang berubah"; keduanya tidak memuat nomor telepon sehingga D-612 tetap terpenuhi, dan nilai `keys` tampil sebagai nama kunci mentah seperti `key`; alasan: tujuan D-612 mencatat penanda itu adalah agar perubahan bisa diketahui dari Audit log, dan tanpa ini perubahan Kontak bantuan tampil tanpa keterangan dan perubahan nomor cabang tampil seperti perubahan kosong (keputusan orchestrator utama, 14 Des 2026).
- D-451 — Masa simpan diatur per kelompok oleh Superadmin dan empat kelompok dikunci selamanya, supaya jejak medis dan jejak siapa yang mengatur penghapusan tidak pernah hilang sementara catatan operasional tetap bisa dibersihkan.
- D-418 — 365 hari untuk audit nonmedis dikonfirmasi sebagai nilai bawaan (bukan batas tunggal); kebijakan penghapusan data nyata ([OQ-10](../../09-open-items.md#oq-10)) tetap terbuka.
- D-482 — Catatan pengiriman WhatsApp diberi baris masa simpan sendiri, bawaan 1 tahun, bukan kelompok terkunci karena bukan data medis.
- D-481 — Aksi WhatsApp baru (scan QR, sambung ulang, hapus sesi cabang, kirim sekarang atau ulang) diaudit di kelompok `whatsapp`; Admin cabang mengelola WhatsApp cabangnya.
- D-476 — Angka tindakan sah bila berasal dari [bank tindakan](../06-clinical-records/spec-bank-tindakan.md).
- D-1031 — Angka tindakan dihitung per nama terbaru di bank, dan kunjungan yang hanya berisi teks bebas dihitung di satu baris terpisah tanpa isinya; alasan: nama yang diganti atau dibuat dua cabang tidak memecah angka, dan teks bebas tidak bisa dihitung per jenis dengan benar.
- D-557 — Penanda angka dari teks bebas memakai satu kalimat pendek "dari teks bebas, belum sah" di semua dokumen, dan di layar serta ekspor hanya dipakai pada baris "Ditulis bebas" (keputusan orchestrator, 13 Des 2026, atas persetujuan user untuk perapian salah tulis kecil); alasan: satu label di semua dokumen agar teks UI dan ekspor tidak berbeda.
- D-463 — Target performa rekap (≤ 5 detik, ≤ 30 menit) dicatat "belum terbukti" agar tidak dianggap terpenuhi; target dan jadwal ukur diputuskan user kemudian.
- D-464 — Pemetaan REPORT-01 per peran ditulis, dan produk memuat kalimat "halaman pertama berbeda per peran", karena asisten memakai kalender tanpa kartu angka.
- D-473 (12.22) — Hapus permanen sengaja hanya untuk data bukan medis; kelompok rekam medis tetap selamanya.
- D-473 (12.20) — Ukuran dan bentuk komponen belum diputuskan, dicatat sebagai hal terbuka (§8).
- D-475 — Tempat pasien Tidak Hadir dikembalikan ke kuota (diterapkan D-639); metrik `registered` tidak berubah karena memakai `approvedValues()` (D-641, §8).
- D-444 — Tanpa izin atau peran 403, di luar lingkup 404, supaya keberadaan data yang tidak berhak diketahui tidak bocor.
- D-439 — Hak hanya dari role dan lingkup, izin langsung dihapus. Bagian "Superadmin tanpa akses rekam medis" pada keputusan itu digantikan D-1010.
- D-1010, D-1011 — Superadmin membaca semua data medis tanpa mengubahnya, dan setiap pembukaannya dicatat; alasan di [06](../06-clinical-records/spec.md).
- D-1030 — Perubahan pilihan tindakan dicatat pada `save_medical_record` sebagai `treatment_choices`; halaman Audit log hanya menampilkan bahwa bagian itu berubah; alasan: tindakan adalah isi rekam medis, yang tidak ditampilkan di Audit log.
- D-584 — gerbang halaman audit adalah ability `view-audit-log` di `AuditLogPolicy` (izin `audit-log.view` dan role petugas, D-581) yang dipanggil `IndexAuditLogRequest` lewat Gate, karena 05-code-style-laravel §3.6 melarang logika izin ditulis di FormRequest; perilaku tidak berubah.
- D-581 — akun tanpa role petugas yang memegang izin lihat audit mendapat 403, dan lingkup lihatnya gagal-tertutup sebagai lapis kedua; alasan: hak hanya dari role (D-439) dan tanpa peran berarti 403 (D-444).
- D-441 — Riwayat jenis gigi disimpan di jejak medis permanen karena jenis gigi adalah bagian rekam medis.
- D-208 — Laporan membaca tanggal sesi di zona klinik dengan definisi metrik tertulis; klasifikasi pasien baru atau ulang memakai riwayat seluruh klinik dan hanya berupa angka (keputusan user).
- DL-44 — Definisi pasien baru, pasien ulang, dan terlambat memakai kunjungan selesai dan event pendaftaran (REPORT-05 meminta definisi tertulis).
- D-209 — Halaman laporan dirutekan lewat pengontrol dan request berizin dan menyajikan hasil `BuildOperationalReport`.
- D-210 — Susunan halaman laporan: header, bar filter, kartu angka dua kelompok, tabel agregat, tanpa grafik; label dan keadaan tertulis di [ui.md](ui.md).
- D-211 — Ekspor sinkron (PDF, XLSX, CSV) dari agregat yang sama dengan layar dan satu baris log `reports` per unduhan; tindakan terbanyak ikut hanya bila pemanggil boleh melihatnya (keputusan user); CSV berpemisah titik koma dengan BOM.
- DL-19 — Ekspor berjalan sinkron tanpa tabel `export_jobs` karena volume pilot kecil.
- DL-32 — Hasil laporan dikirim lewat whitelist Resource agar tidak membawa identitas atau catatan klinis.
- D-212 — Menu "Ekspor" hanya ada di halaman laporan dengan kontrak interaksi yang diuji Browser.
- D-218 — Halaman audit memfilter metadata dan membatasi nilai klinis lewat Resource whitelist yang menolak secara bawaan; izin `audit-log.view`; alasan per butir tidak tertulis di sumber.
- D-219 — Audit log memiliki filter, Data Table, dan lembar detail sebelum/sesudah; alasan tidak tertulis di sumber.
- D-286, D-289 — Daftar audit memakai paginasi server dengan jumlah baris per halaman yang dapat dipilih.
- D-292, D-295, D-299 (i5–i6), D-302 — Pemilih tanggal dengan pilihan cepat; laporan memakai toolbar tanpa kolom cari dan segmen Periode Hari/Minggu/Bulan; filter pilihan selebar penuh di bawah 768 px agar teks pemicu muat. Aturan bar satu baris mulai 1536 px disebut dalam keputusan tetapi tidak ditemukan di kode dan tidak diuji (ui.md §6, `[VERIFIKASI]`).
- D-242 (3d), D-244 (5), D-251 (6) — Admin hanya melihat audit dalam cabangnya, tanpa log klinis; penghubung cabang diisi terpusat; reset dan akun sementara berobjek pasien dipetakan ke cabang pelaku; alasan tidak tertulis di sumber.
- D-238 (2), D-250 — Dokter melihat audit praktik sendiri dan asisten melihat riwayat tugas sendiri, dengan batas isi klinis (menjalankan akses riwayat perubahan di PRD §4.2).
- D-241 (1c) — Tambah dan ubah cabang dicatat dalam audit log.
- D-229 — Perubahan cabang praktik dan status dokter divalidasi, dikunci dalam transaksi, dan diaudit.
- DL-17 — Perubahan toleransi dokter dicatat di activitylog tanpa tabel khusus, karena paket audit sudah disepakati dan menghindari duplikasi.
- D-220 (5), D-226 — `activity_log.created_at` diindeks karena kueri audit dan pembersihan membutuhkan indeks waktu.
- DL-59 (e) — Indeks `created_at` dipakai agar pertumbuhan log tidak memperlambat halaman audit.
- D-134 — Audit pindah dan tautkan akun pasien tanpa nama, HP, NIK, alamat; alasan tidak tertulis di sumber.
- D-145 — Pembuatan akun sementara, pemberian role, dan pemindahan pasien diaudit dalam satu transaksi; alasan tidak tertulis di sumber.
- D-169 (d), D-181 (d), D-184 (d), D-188 (d), D-191 (c), D-193 (c)(d) — Audit catatan medis jalur delegasi, visibilitas, berkas, tindak lanjut, pembacaan lintas dokter, dan cetak ringkasan kunjungan ditulis tanpa isi klinis; alasan tidak tertulis di sumber.
- D-199 (h), D-200 (g), D-204 (4)(d) — Audit OTP dan reset manual mencatat peristiwa dan hasil tanpa kode, hash, HP, atau IP; alasan tidak tertulis di sumber.
- D-202 (g) — QR pairing diberi `Cache-Control: no-store` karena QR adalah kredensial pairing; reset pairing diaudit tanpa merekam kunjungan halaman. Diubah D-885: membuka rute QR saat `needs_pairing` diaudit; halaman status tetap tidak.
- D-216 — Teks persetujuan berversi dibuat dan diterbitkan lewat Action dan diaudit di kelompok `consents`; alasan tidak tertulis di sumber.
- D-477 — Lampiran pasien tetap di disk privat server; pemakaiannya diaudit per berkas.

## 8. Hal terbuka

| Hal | Keadaan | Rujukan |
|---|---|---|
| Kebijakan retensi dan penghapusan data nyata | Terbuka, wajib diputuskan sebelum data nyata; tidak terjawab oleh pilihan 10 tahun atau Selamanya | [09-open-items.md](../../09-open-items.md) §OQ ([OQ-10](../../09-open-items.md#oq-10)) |
| Infrastruktur publik dan biaya | Sisa [OQ-14](../../09-open-items.md#oq-14) setelah masa simpan tercatat | 09-open-items.md §OQ ([OQ-14](../../09-open-items.md#oq-14)) |
| Target performa REPORT-09, TC-31 bagian performa, TC-38 | Belum terbukti; target dan jadwal ukur ditunda, sebaiknya sebelum data nyata | [OQ-112](../../09-open-items.md#oq-112) |
| Penggantian nama segmen Periode | Terbuka | 09-open-items.md §OQ ([OQ-61](../../09-open-items.md#oq-61)) |
| Kepala tabel laporan menempel saat digulir | Gagasan terbuka; aplikasi sekarang tidak menempel. Apakah butir ini termasuk keputusan 12.20 (ukuran dan bentuk komponen terbuka) belum dipastikan | [OQ-122](../../09-open-items.md#oq-122) |
| Hak lihat jejak aksi WhatsApp bagi Admin cabang | Terbuka; sekarang hanya lingkup `all` yang melihat kelompok `whatsapp` (§4.6) | [OQ-123](../../09-open-items.md#oq-123) |
| Sesi login yang masih aktif ikut terhapus saat ganti atau reset password dan saat akun dinonaktifkan | Terbuka; aturan menyebut "sesi login kedaluwarsa", kode menghapus semua sesi akun (§4.5) | [01-auth-account/spec.md](../01-auth-account/spec.md); [OQ-124](../../09-open-items.md#oq-124) |
| Layar pengaturan masa simpan di Pengaturan sistem | Sudah dikerjakan, termasuk baris "Pengiriman WhatsApp" (§4.4) | [11-admin-settings/spec.md](../11-admin-settings/spec.md) §4.B.3; 09-open-items.md |
| Pemakaian [bank tindakan](../06-clinical-records/spec-bank-tindakan.md) di laporan dan tanda "belum sah" pada angka tindakan | Sudah dikerjakan (§4.1) | §4.1 |
| Pekerjaan kode audit aksi WhatsApp per sesi dan Antrean pesan | Sudah dikerjakan (D-885, D-481) | 09-open-items.md; [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) |
| Baris masa simpan "Pengiriman WhatsApp" dan pembersihan catatan pengiriman | Sudah dikerjakan | [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) §8 butir 13 |
| Dampak tempat Tidak Hadir yang kembali ke kuota pada metrik `registered` | **Terjawab (PK-35, D-641):** `registered` memakai `AppointmentStatus::approvedValues()` (enam status disetujui, Tidak Hadir ikut) sehingga angkanya tidak berubah walau Tidak Hadir tidak lagi memakai kuota; definisi kartu ada di [04-booking/spec.md §4.13](../04-booking/spec.md) | [04-booking/spec.md](../04-booking/spec.md) |
| Uji beban dan uji keamanan resmi | Ditunda; sebaiknya sebelum data nyata | 09-open-items.md |
