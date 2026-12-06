# 10-reports-audit — Spesifikasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa yang dilakukan laporan operasional dan audit log, siapa boleh melihat apa, apa yang dicatat, dan berapa lama catatan disimpan. |
| Sumber kebenaran | `app/Actions/Reports/`, `app/Actions/Audit/`, `app/Support/Audit/`, `app/Actions/Admin/CleanAuditLogs.php`, `app/Http/Resources/AuditLogResource.php`, `config/activitylog.php`, `lang/id/audit-log.php`, `routes/console.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [backend.md](backend.md) · [data.md](data.md) · [ui.md](ui.md) · [tests.md](tests.md) · [04-security-privacy.md](../../04-security-privacy.md) §Audit, §Privasi · [11-admin-settings/spec.md](../11-admin-settings/spec.md) (layar masa simpan) · [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) · [09-open-items.md](../../09-open-items.md) |

Tanda dalam dokumen ini:
- **Disetujui, belum di kode** = keputusan user sudah ada, kodenya belum diubah. Pekerjaan kode terpisah, lihat [09-open-items.md](../../09-open-items.md).
- **Menunggu hasil sesi keterlambatan** = keadaan kode sekarang ditulis apa adanya; aturan keterlambatan belum final (sesi diskusi khusus keterlambatan dan efek domino sedang berjalan, tanpa nomor keputusan).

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
| Toleransi terlambat dokter | [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) |
| Antrean pesan WhatsApp, tabel catatan pengiriman | [12-whatsapp-service/](../12-whatsapp-service/spec.md) |
| Kontrak cetak PDF (warna, ukuran) | [design/02-design-tokens.md](../../design/02-design-tokens.md) |

## 2. Peran yang terlibat

Izin dari `database/seeders/RoleAndPermissionSeeder.php:32–38`: `reports.view`, `reports.export`, dan `audit-log.view` dimiliki role `assistant`, `doctor`, `admin`, `superadmin`. Pasien tidak memilikinya.

| Peran | Laporan (`reports.view`) | Ekspor (`reports.export`) | Tindakan terbanyak | Audit log (`audit-log.view`) | Atur masa simpan |
|---|---|---|---|---|---|
| Superadmin | Seluruh klinik | Ya | Tidak pernah (bukan pemegang akses rekam medis) | Semua kelompok, semua catatan; isi medis tetap metadata | Ya (disetujui, belum di kode) |
| Admin cabang | Praktik di cabang yang ditugaskan | Ya | Tidak | Hanya kelompok operasional cabangnya (§4.2) | Tidak |
| Dokter | Praktik sendiri di cabang praktiknya | Ya | Ya (lingkup klinis sendiri) | Praktik sendiri + log medis kunjungan sendiri (metadata) | Tidak |
| Asisten | Praktik dokter yang dibantu (penugasan aktif) | Ya | Ya (lingkup klinis yang boleh dilihatnya) | Operasional praktik dokter yang dibantu; tidak pernah log medis | Tidak |
| Pasien | Tidak (403) | Tidak (403) | Tidak | Tidak (403) | Tidak |

Aturan peran:
- Tanpa izin atau peran: 403. Di luar lingkup (dokter atau cabang yang tidak berhak diketahui keberadaannya): 404. Aturan umum seluruh aplikasi, lihat [04-security-privacy.md](../../04-security-privacy.md) §Otorisasi berlapis.
- Superadmin tanpa akses rekam medis: `User::mayViewClinicalRecords()` mensyaratkan bukan Superadmin, punya role dokter atau asisten, dan `medical-records.view` (`app/Models/User.php:88–91`).
- Admin tanpa cabang ditolak untuk semua kemampuan oleh `Gate::before` (`app/Providers/AppServiceProvider.php:75–80`), termasuk laporan dan audit log.
- Hak hanya dari role (plus cabang Admin, profil dokter, penugasan asisten); izin langsung per akun dihapus. **Disetujui, belum di kode.** Keadaan kode: `AuditLogViewerScope::for()` memberi lingkup `all` kepada akun tanpa role admin/dokter/asisten yang memegang `audit-log.view` (`app/Support/Audit/AuditLogViewerScope.php:40`). `Appointment::scopeOperableBy()` dan `DoctorBranch::scopeOperableBy()` memakai `$user->can($permission)` sehingga izin langsung tetap berlaku di sana (`app/Models/Appointment.php:113–128`, `app/Models/DoctorBranch.php:21–51`). Pekerjaan kode terpisah, lihat [09-open-items.md](../../09-open-items.md). Aturan akses lengkap: [02-access-organization/spec.md](../02-access-organization/spec.md).
- Admin cabang "boleh apa pun di cabangnya" masih arah, belum rinci. Dokumen ini menulis keadaan sekarang saja; lihat §8.

## 3. Kebutuhan

ID lama dipertahankan. Kolom "Diuji di" menaut ke [tests.md](tests.md).

| ID | Kebutuhan | Keadaan | Diuji di |
|---|---|---|---|
| REPORT-01 | Dashboard operasional menampilkan daftar sesi, antrean, dan rekap harian. Halaman pertama berbeda per peran (lihat tabel di bawah). | Terpenuhi | [tests.md](tests.md) §1 (dashboard: domain 04 dan 08) |
| REPORT-02 | Laporan per hari, minggu, bulan; tanggal atau rentang dapat dipilih. | Terpenuhi | tests.md §1 TC-35 |
| REPORT-03 | Filter cabang, dokter, tanggal, status, sumber; lingkup diperiksa saat filter dan ekspor. | Terpenuhi | tests.md §1 TC-35 |
| REPORT-04 | Metrik terdaftar, selesai, dibatalkan, terlambat, tidak hadir dari definisi status yang sama dengan operasional. | Terpenuhi; "terlambat" menunggu hasil sesi keterlambatan (§4.1) | tests.md §1 TC-04 |
| REPORT-05 | Pasien baru, kunjungan ulang, kunjungan per dokter dan per cabang. | Terpenuhi | tests.md §1 TC-04 |
| REPORT-06 | Ekspor PDF, CSV, XLSX; angka dan filter sama dengan layar. | Terpenuhi | tests.md §1 TC-35 |
| REPORT-07 | Analitik jenis tindakan terbanyak bila data tindakan ada; tidak menghitung isian kosong; "Tidak ada data" bila kosong. | Berjalan dari teks bebas; angka belum sah sampai katalog tindakan ada (§4.1) | tests.md §1 TC-35 |
| REPORT-08 | Asisten dan dokter hanya melihat lingkup kerja; URL tidak membuka data lintas lingkup. | Terpenuhi | tests.md §2 |
| REPORT-09 | Rekap harian tampil ≤ 5 detik; pekerjaan rekap ≤ 30 menit. | **Belum terbukti** (§4.1, §8) | Tidak ada uji (tests.md §3) |
| REPORT-10 | Ekspor data sensitif dibatasi kolomnya dan unduhan dicatat. | Terpenuhi | tests.md §2 |
| OPS-05 | Audit mencatat login sensitif, reset, perubahan permission, antrean, jadwal, approval, rekam medis, berkas; dapat ditelusuri dengan aktor, waktu, target. | Terpenuhi untuk 14 kelompok sekarang; kelompok baru dan aksi WhatsApp baru **disetujui, belum di kode** (§4.3, §4.6) | tests.md §2 |
| NFR-15 | Keutuhan audit: perubahan medis, jadwal, antrean, izin, reset, dan ekspor terlacak. | Terpenuhi (antrean lewat `appointment_events`, bukan activitylog) | tests.md §2 |
| ACCESS-12 | Setiap pembukaan riwayat lintas dokter dicatat. | Penulis di domain 06; katalog di §6 | [06-clinical-records/tests.md](../06-clinical-records/tests.md) |

Pemetaan REPORT-01 per peran:

| Peran | Halaman pertama | Isi rekap | Pemilik |
|---|---|---|---|
| Dokter, Admin | `staff/dashboard` | Empat kartu angka (Menunggu persetujuan, Terdaftar hari ini, Sedang menunggu, Selesai hari ini), daftar "Sesi hari ini", tombol "Buka antrean"; dihitung dengan SQL tiap permintaan, tanpa polling | [04-booking/spec.md](../04-booking/spec.md); sumber `resources/js/pages/staff/dashboard.tsx:30–43`, `app/Support/StaffDashboardData.php` |
| Asisten | Kalender asisten | Rekap hanya "{jumlah} janji temu" di toolbar kalender, tanpa kartu angka dan daftar sesi | [08-assistant-calendar/spec.md](../08-assistant-calendar/spec.md); sumber `resources/js/components/assistant-calendar/toolbar-count.tsx`, `calendar-text.ts:10` |

Kalimat produk "halaman pertama berbeda per peran" ada di [01-product.md](../../01-product.md).

## 4. Aturan bisnis

### 4.1 Laporan operasional

Sumber: `app/Actions/Reports/BuildOperationalReport.php`, `app/Http/Requests/Staff/ReportIndexRequest.php`.

Paket yang dipakai domain ini (`composer.json:13,20,21`; versi terpasang `composer.lock`): `barryvdh/laravel-dompdf` 3.1.2 untuk PDF, `maatwebsite/excel` 4.0.6 untuk XLSX dan CSV, `spatie/laravel-activitylog` 5.1.4 untuk catatan audit dengan penulis dan pembersih kustom (§4.2, §4.4).

**Rentang dan zona waktu**
- Laporan baca-saja. Satuan hitung adalah pendaftaran yang tanggal mulai sesinya (`appointment_sessions.starts_at`) jatuh dalam rentang. Rentang diubah ke UTC dengan awal hari pertama inklusif dan awal hari setelah tanggal akhir eksklusif, memakai zona klinik `config('clinic.timezone')` (`BuildOperationalReport.php:33–35,60`; nilai `Asia/Jakarta` di `config/clinic.php:12`).
- Periode: `day`, `week`, `month` (`ReportIndexRequest.php:23`). Tanpa parameter: `week` = Senin–Minggu minggu ini menurut tanggal zona klinik (`:89`). `period` saja memilih rentang bawaan; `date_from` + `date_to` dipakai persis tanpa `period`.
- Rentang manual: `date_from` dan `date_to` wajib berpasangan, `date_to` ≥ `date_from`, maksimum 366 hari kalender inklusif (`ReportIndexRequest.php:25,107`). Lebih dari itu → 422 pada `date_to`.

**Filter**: `branch_id`, `doctor_id`, `status` (`AppointmentStatus`), `source` (`AppointmentSource`). Dokter atau cabang di luar lingkup, tidak ada, atau silang → 404; Superadmin hanya 404 untuk ID yang tidak ada (`ReportIndexRequest.php:119`). Urutan galat: 403 → 422 → 404.

**Lingkup data**: `Appointment::operableBy($actor, 'reports.view')` (`BuildOperationalReport.php:58`). Superadmin semua; selain itu pasangan dokter–cabang milik dokter itu, penugasan aktif asisten, atau cabang Admin, dengan syarat pasangan dokter–cabang, cabang, dan dokter berstatus aktif (`app/Models/DoctorBranch.php:33–35`). Pasangan, cabang, atau dokter yang dinonaktifkan keluar dari laporan non-Superadmin pada permintaan berikutnya. Pencabutan penugasan berlaku langsung pada permintaan berikutnya.

**Metrik** (satu `BuildOperationalReport::handle`, dipakai layar dan ekspor):

| Kunci | Definisi | Sumber |
|---|---|---|
| `registered` | Pendaftaran berstatus enam status yang memakan kuota selain `pending_approval` | `BuildOperationalReport.php:74` (definisi sama dengan dashboard petugas) |
| `completed` | Status `completed` | `:78` |
| `cancelled` | Status `cancelled` | `:79` |
| `ever_late` | Pendaftaran yang pernah memiliki event `to_status = late` di `appointment_events`, dihitung sekali walau kini selesai atau batal. Label kartu "Terlambat". Menunggu hasil sesi keterlambatan | `:80` |
| `no_show` | Status `no_show` | `:81` |
| `status_counts` | Jumlah per status untuk sembilan status, dengan label dari server | `:91–101` |
| `new_patients` / `returning_patients` | Pasien unik dari kunjungan selesai dalam rentang. "Baru" bila kunjungan selesai pertamanya di seluruh klinik jatuh pada atau setelah awal rentang; "ulang" bila sebelum awal rentang. Riwayat memakai seluruh klinik tanpa lingkup dan filter pemanggil (hanya klasifikasi, angka saja) | `:118–131` |
| `visits_by_doctor`, `visits_by_branch` | Hitung kunjungan selesai; urut jumlah menurun lalu ID | `:137–157` |
| `top_treatments` | Lihat "Tindakan" di bawah | `:163–173` |

**Tindakan terbanyak**
- Hanya dihitung dan ditampilkan bila `$actor->mayViewClinicalRecords()` benar (`BuildOperationalReport.php:38,47`); selain itu `top_treatments` kosong dan `can_view_treatments = false`.
- Dihitung dari kunjungan yang boleh dibaca pemanggil (`clinicallyViewableBy`), isian `medical_records.treatment` dipotong spasi di tepi, pembanding peka huruf besar-kecil (`COLLATE utf8mb4_bin`), isian kosong dibuang, sepuluh teratas, urut jumlah menurun lalu teks (`:24,163–173`).
- **Disetujui, belum di kode:** angka tindakan hanya sah bila ada katalog tindakan (fitur baru, pekerjaan kode terpisah). Sampai itu, angka tindakan di laporan ditandai **"dari teks bebas, belum sah sampai katalog ada"**. Keadaan kode: tanda itu belum ada di halaman (`resources/js/pages/staff/reports/index.tsx:154–167` hanya judul "Tindakan terbanyak") dan belum ada di ekspor (`lang/id/reports.php:15`). Rancangan katalog tindakan (pengelola, wajib atau boleh teks bebas tambahan, nasib data lama) belum dirancang; lihat §8 dan [06-clinical-records/spec.md](../06-clinical-records/spec.md).

**Performa (REPORT-09, NFR-08)**
- Target: rekap tampil ≤ 5 detik dan pekerjaan rekap ≤ 30 menit.
- **Belum terbukti.** Tidak ada folder `tests/Load/` dan tidak ada skrip k6 di repo. Yang ada hanya uji jumlah query laporan yang tetap saat data bertambah (enam `SELECT` agregat; [tests.md](tests.md) §3).
- Target dan jadwal pengukuran diputuskan user kemudian; lihat §8. Dokumen ini tidak menyatakan target terpenuhi.

### 4.2 Audit log (halaman)

Sumber: `app/Http/Controllers/Admin/AuditLogController.php`, `app/Actions/Admin/ListAuditLogs.php`, `app/Support/Audit/AuditLogViewerScope.php`, `BranchAuditScope.php`, `PracticeAuditScope.php`, `app/Http/Resources/AuditLogResource.php`.

**Akses dan bentuk**
- Halaman baca-saja: satu route GET; membuka halaman tidak menulis log. Izin `audit-log.view` diperiksa di `IndexAuditLogRequest::authorize()` (`app/Http/Requests/Admin/IndexAuditLogRequest.php:17–20`), tanpa Policy.
- Daftar terbaru dulu (`created_at`, lalu `id` menurun). Pelaku dimuat sebagai nama akun saja; subjek tidak dimuat, objek tampil tipe berlabel + ID.

**Lingkup lihat** (`AuditLogViewerScope`, ditentukan role dan hubungan, tidak oleh izin langsung):

| Lingkup (`scope`) | Pemirsa | Yang tampil |
|---|---|---|
| `all` | Superadmin; akun tanpa role admin/dokter/asisten yang memegang `audit-log.view` (disetujui diubah, belum di kode, §2) | Semua kelompok dan semua catatan, termasuk catatan tanpa cabang |
| `branches` | Admin cabang | Catatan yang tertaut ke cabangnya, hanya kelompok `access`, `schedules`, `appointments`, `doctor-settings`, `branches` (semua aksi) dan kelompok `auth` hanya aksi `issue_manual_password_reset` dan `create_temporary_account` (`BranchAuditScope.php:17–22`). Login, ganti password, dan OTP pengguna tidak tampil. Catatan tanpa cabang tidak tampil |
| `practice` | Dokter | Catatan operasional praktik sendiri (`schedules`, `appointments`, `doctor-settings`, dan `access` untuk 12 aksi di `PracticeAuditScope::ACCESS_ACTIONS`, `PracticeAuditScope.php:16,21–26`) di semua cabang praktiknya, ditambah `medical-records` dan `medical-files` kunjungan yang ia tangani (metadata saja), dan `view_cross_doctor_history` bila ia pembaca atau pemilik data yang dibaca |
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
- `AuditLogResource::RULES` (`app/Http/Resources/AuditLogResource.php:36–69`) menentukan per kelompok dan per aksi: properti tingkat atas yang tampil (`info`), apakah `before`/`after` tampil (`diff`), dan nama field berubah. Kelompok atau aksi yang tidak terdaftar: semua properti ditolak (`DENY_ALL`, `:26`).
- Kunci properti yang namanya memuat `password`, `otp`, `token`, `secret`, atau `hash` dibuang di kedalaman berapa pun (`:23`).
- Nilai klinis, nilai identitas pasien, dan nama berkas asli tidak pernah dikirim ke siapa pun. Untuk kelompok medis dan data pasien yang `restricted`, hanya metadata (siapa, kapan, apa, ID objek) dan nama field yang berubah yang tampil.
- Pembatasan sama untuk semua pemegang, tanpa memandang izin klinis lain.

| Kelompok | Tampil | Disembunyikan |
|---|---|---|
| `auth` | `user_id`, `result`, `method`, `verification_method`, `reason` | properti lain |
| `branches` | `branch_id`, `before`, `after` | tidak ada |
| `access` | `giver_user_id`, `receiver_user_id`, `scope`, `before`, `after` | tidak ada |
| `schedules` | `doctor_id`, `branch_id`, `affected_appointment_ids`, `before`, `after` | tidak ada |
| `system-settings` | `key`, `before`, `after` | tidak ada |
| `tooth-conditions` | `code`, `before`, `after` | tidak ada |
| `doctor-settings` | `doctor_id`, `before`, `after` | tidak ada |
| `consents` | `consent_type`, `version`, `previous_version` | isi teks tidak disimpan |
| `whatsapp` | `result`, `device_unlinked`, `error_code` | tidak ada |
| `reports` | `filters`, `format`, `includes_treatments` | tidak ada |
| `appointments` | `source`, `appointment_session_id`, `method`, `cancellation_reason`, `before`, `after` | tidak ada |
| `patients` | `update_patient_identity`: hanya nama field berubah; `update_patient_dentition`: seluruh isi disembunyikan; aksi lain: `reason`, `before`, `after` | nilai identitas, nilai jenis gigi |
| `medical-records` | Per aksi: `version`, `method`, `delegation_ids`, `giver_user_id`, `change_request_id`, `tooth_number`, `field`, `old`/`new` (status atau boolean pada visibilitas dan permintaan perubahan), `patient_id`, `doctor_ids`, `sources`; nama field berubah untuk `save_medical_record` dan `save_follow_up` | seluruh nilai catatan, tindak lanjut, odontogram, ukuran periodontal |
| `medical-files` | `visit_id`, `size`, `mime_type`, `old`/`new` (boolean) | nama berkas asli |

- Risiko yang diterima: teks alasan bebas yang ditampilkan (`cancellation_reason`, `reason`, `verification_method`) diisi petugas dan dapat memuat identitas atau situasi pasien; nama field yang berubah terlihat walau nilainya tidak; nilai klinis dan identitas tetap tersimpan di `activity_log` dan akses langsung ke database di luar aplikasi tidak dilindungi halaman ini. Ringkasan risiko: [04-security-privacy.md](../../04-security-privacy.md) §Ancaman.

**Penulisan dan penghubung**
- Penulis log (`activity(...)->log(...)`) tidak berubah. `config/activitylog.php:17` memasang `LogActivityWithBranches` sebagai Action penulis; setelah catatan tersimpan ia menulis baris penghubung cabang dan praktik di transaksi yang sama (rollback membatalkan keduanya; `app/Support/Audit/LogActivityWithBranches.php:20–61`).
- Baris cabang hanya untuk jenis di `BranchAuditScope`; baris praktik dokter hanya untuk jenis di `PracticeAuditScope`. Aturan penentu cabang dan pasangan praktik ada di `ResolveActivityBranchIds` dan `ResolveActivityPracticePairs`, satu sumber untuk penulisan dan isi ulang. Rincian: [data.md](data.md) §2 Invarian.
- Reset password manual dan akun sementara yang menargetkan pasien murni dipetakan ke cabang pelaku saat catatan ditulis (Superadmin = tanpa cabang). Catatan lama tidak diisi ulang (`ResolveActivityBranchIds.php:101–138`).
- Isi ulang catatan lama: hanya jenis yang cabangnya pasti, idempoten, per batch 500, tidak menghapus apa pun.
- Cabang NULL pada pasangan praktik berarti berlaku di semua cabang dokter; dipakai untuk `update_late_tolerance` (menunggu hasil sesi keterlambatan).

### 4.3 Audit aksi milik domain lain

Domain pemilik menulis aksinya; domain ini memegang katalog kelompok (§6) dan aturan lihat (§4.2). Aturan penulisan yang sama untuk semua aksi:
- Catatan ditulis dalam transaksi yang sama dengan perubahannya; gagal tulis audit membatalkan perubahan. Penolakan (403/404/422) tidak dicatat.
- Tanpa password, OTP, token, kode reset, hash, IP, nomor HP, QR, atau URL pada properti. Aksi berobjek klinis tanpa isi klinis.
- Nilai sama dengan nilai lama: tanpa perubahan dan tanpa audit pada aksi yang menerapkannya (mis. identitas pasien, pengaturan sistem, kondisi gigi, teks persetujuan).

| Aksi (`description`) | Kelompok | Penulis | Aturan di |
|---|---|---|---|
| `request_password_reset_otp` (hanya nomor terdaftar aktif, pelaku tamu, `result: requested`, `method: whatsapp_otp`) | `auth` | `app/Actions/Otp/RequestPasswordResetOtp.php:88–92` | [01-auth-account/spec.md](../01-auth-account/spec.md) |
| `verify_password_reset_otp` (`success`/`failed`/`locked`/`expired`; satu baris `locked` pada kesalahan ke-5; tanpa audit untuk nomor tak terdaftar), `reset_password` (`method: whatsapp_otp`) | `auth` | `app/Actions/Otp/VerifyPasswordResetOtp.php:77–81`, `ResetPasswordWithToken.php:64–68` | 01-auth-account |
| `issue_manual_password_reset` (`result: issued`, `method: manual_code`, `verification_method`, `reason` maksimum 255 karakter), `verify_manual_reset_code`, `reset_password` (`method: manual_code`); kode reset tidak pernah dicatat | `auth` | `app/Actions/Auth/IssueManualPasswordReset.php:45–51`, `VerifyManualResetCode.php:66–70`, `ResetPasswordWithManualCode.php:59–63` | 01-auth-account |
| `login`, `change_password`, `change_phone` (ganti nomor sendiri) | `auth` | `app/Providers/FortifyServiceProvider.php:67–84`, `app/Actions/Auth/ChangePassword.php`, `ChangePhone.php:21`, `ChangeTemporaryPassword.php` | 01-auth-account |
| `change_phone` oleh petugas untuk akun yang belum aktif (`method: admin_change`, `reason`; tanpa nomor) | `auth` | `app/Actions/Admin/ChangeInactiveUserPhone.php:37–42` | 01-auth-account |
| `create_temporary_account` + `assign_role` (+ `move_patient_to_account` pada pindah ke akun baru), satu transaksi, rollback bila salah satu gagal | `auth`, `access`, `patients` | `app/Actions/Patients/CreateTemporaryAccountUser.php:54–60` | 01-auth-account |
| `create_temporary_account` (`method: admin_assistant` / `admin_doctor`) + `assign_role` (dokter: `scope` berisi `doctor_id` dan `branch_ids`) saat Admin atau Superadmin membuat akun asisten atau dokter | `auth`, `access` | `app/Actions/Admin/CreateAssistant.php:32–45`, `CreateDoctor.php:38–53` | 02-access-organization |
| `move_patient_to_account` `{before:{account_user_id, relationship_to_account}, after, reason}`, `link_patient_to_account` `{before, after}`; tanpa nama, HP, NIK, alamat | `patients` | `app/Actions/Patients/AssignsPatientAccount.php:44` | 01-auth-account |
| `update_patient_identity` (perubahan parsial, hanya field yang berubah) | `patients` | `app/Actions/Patients/UpdatePatientIdentity.php:30–33` | 01-auth-account |
| `reset_whatsapp_pairing` (sukses dan gagal; properti `result`, `device_unlinked`, `error_code`; tanpa QR, nomor, URL, secret; pembacaan status tidak diaudit). Kewenangan saat ini hanya `whatsapp.manage`; Admin cabang untuk cabangnya **disetujui, belum di kode** (§4.6) | `whatsapp` | `app/Actions/Admin/ResetWhatsappPairing.php:39–43` | [11-admin-settings/spec.md](../11-admin-settings/spec.md), 12-whatsapp-service |
| `save_medical_record` (jalur dokter: empat kunci; jalur delegasi: `old`, `new`, `version`, `method: delegation`, `delegation_ids`, `giver_user_id`), `save_follow_up`, `update_medical_record_visibility` (`field`, `old`, `new`, `method`, `delegation_ids` bila izin tampilan, `giver_user_id`) | `medical-records` | `app/Actions/MedicalRecords/SaveMedicalRecord.php:45–48`, `SaveFollowUp.php:57–60`, `UpdateMedicalRecordVisibility.php:48–50` | [06-clinical-records/spec.md](../06-clinical-records/spec.md) |
| `reject_medical_change_request`, `conflict_medical_change_request`, persetujuan (`save_medical_record` lewat jalur persetujuan) | `medical-records` | `app/Actions/MedicalRecords/RejectMedicalChangeRequest.php:37–40`, `ApproveMedicalChangeRequest.php:45–76` | 06-clinical-records |
| `save_odontogram`, `save_periodontal` | `medical-records` | `app/Actions/MedicalRecords/SaveOdontogram.php:56–58`, `app/Actions/Periodontal/SavePeriodontalTooth.php:48–50` | [07-odontogram/spec.md](../07-odontogram/spec.md) |
| `update_patient_dentition` (`old`, `new`, `visit_id`); setiap simpan dicatat | `patients` | `app/Actions/Periodontal/SetPatientDentition.php:33–35` | 07-odontogram; pemindahan ke kelompok medis: lihat §4.4 |
| `view_cross_doctor_history` (ACCESS-12): ID pasien, ID dokter, sumber pembacaan, tanpa deduplikasi; pencetak dokter lain juga menulisnya (sumber `visit`) | `medical-records` | `app/Actions/MedicalRecords/LogCrossDoctorHistoryRead.php:44–48` | 06-clinical-records |
| `print_visit_summary` (subjek Visit, pelaku pencetak, properti tepat `{patient_id}`, tanpa dedup) | `medical-records` | `app/Actions/MedicalRecords/PrintVisitSummary.php:31–32` | 06-clinical-records |
| `upload_medical_file` (per file; `visit_id`, `size`, `mime_type`, nama berkas disimpan tetapi tidak tampil), `download_medical_file`, `update_medical_file_visibility` | `medical-files` | `app/Actions/MedicalFiles/UploadMedicalFile.php:74–76`, `DownloadMedicalFile.php:25–27`, `UpdateMedicalFileVisibility.php:29–31` | 06-clinical-records (berkas tetap di disk privat server) |
| `grant_medical_edit_delegation`, `revoke_medical_edit_delegation` (termasuk pencabutan berantai dari `revoke_assignment`), `request_medical_edit_delegation`, `approve_medical_edit_delegation_request`, `reject_medical_edit_delegation_request`; properti `giver_user_id`, `receiver_user_id`, `scope`, `before`, `after` (grant: `status`, `allowed_fields`, `can_manage_visibility`, `valid_until`) | `access` sekarang; kelompok **Hak ubah rekam medis** disetujui (§4.4) | `app/Actions/Assistants/GrantMedicalEditDelegation.php:37–45`, `RevokeMedicalEditDelegation.php:23–28`, `RevokeAssignment.php:47–51`, `RequestMedicalEditDelegation.php:43–44`, `ApproveMedicalEditDelegationRequest.php:33–34`, `RejectMedicalEditDelegationRequest.php:26–27` | 06-clinical-records |
| `create_assistant_invite`, `accept_assistant_invite`, `revoke_assistant_invite`, `complete_assignment_onboarding`, `revoke_assignment` | `access` | `app/Actions/Assistants/` (`CreateAssistantInvite.php:35–39`, `AcceptAssistantInvite.php:81–85`, `RevokeAssistantInvite.php:22–26`, `CompleteAssignmentOnboarding.php:71–75`, `RevokeAssignment.php:26–31`) | [02-access-organization/spec.md](../02-access-organization/spec.md) |
| `update_user_access`, `update_account_status`, `assign_role`, `update_doctor_branches`, `update_doctor_status`, `update_doctor_branch_status` | `access` | `app/Actions/Admin/UpdateUserAccess.php:73–79`, `UpdateUserAccountStatus.php:49–55`, `UpdateDoctorBranches.php:84–90`, `UpdateDoctorStatus.php:32–38`, `UpdateDoctorBranchStatus.php:38–44` | 02-access-organization |
| `create_branch`, `update_branch` (hanya bila ada nilai berubah; `branch_id`, `before`, `after`) | `branches` | `app/Actions/Admin/CreateBranch.php:22–24`, `UpdateBranch.php:29–31` | 02-access-organization |
| `update_late_tolerance` (nilai lama dan baru). **Menunggu hasil sesi keterlambatan** | `doctor-settings` | `app/Actions/Schedules/UpdateDoctorLateTolerance.php:21–25` | [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md) |
| `create_practice_schedule`, `update_practice_schedule`, `create_schedule_exception`, `update_schedule_exception`, `create_manual_session`, `update_session` | `schedules` | `app/Actions/Schedules/SavePracticeSchedule.php:39`, `SaveScheduleException.php:32`, `SaveSession.php:167` | 03-schedule-sessions |
| `cancel_appointment` (alasan, aktor, sumber), `reschedule_appointment` (sesi lama dan baru, alasan petugas) | `appointments` | `app/Actions/Appointments/CancelAppointment.php:75–79`, `RescheduleAppointment.php:115–122` | [04-booking/spec.md](../04-booking/spec.md) |
| `update_system_setting` (`key`, `before:{value}`, `after:{value}`; subjek kosong) | `system-settings` | `app/Actions/Admin/UpdateSystemSetting.php:23–25` | 11-admin-settings |
| `create_tooth_condition`, `update_tooth_condition` (`code`, `before`, `after`; kondisi tidak pernah dihapus) | `tooth-conditions` | `app/Actions/Admin/CreateToothCondition.php:34–36`, `UpdateToothCondition.php:34–36` | 07-odontogram, 11-admin-settings |
| `create_consent_text`, `publish_consent_text` (`consent_type`, `version`, `previous_version`; tanpa isi teks) | `consents` | `app/Actions/Consents/CreateConsentTextVersion.php:28–30`, `PublishConsentText.php:32–35` | 11-admin-settings |
| `export_operational_report` | `reports` | `app/Actions/Reports/ExportOperationalReport.php:54–58` | §4.1 dan [backend.md](backend.md) §3 |

Tabel properti lengkap tiap aksi ditulis dan dijaga domain pemilik. Yang tampil di halaman audit ditentukan whitelist §4.2.

### 4.4 Masa simpan dan pembersihan catatan audit

**Aturan yang disetujui. Disetujui, belum di kode.**
- Masa simpan diatur per kelompok audit (kelompok yang sama dengan saringan "Jenis log"), hanya oleh Superadmin.
- Empat kelompok terkunci selamanya, tidak bisa diatur dan tidak pernah dihapus: **Rekam medis**, **Berkas medis**, **Hak ubah rekam medis** (kelompok baru), **Pengaturan sistem**.
- Kelompok lain bawaan 365 hari, dengan pilihan tetap **1 tahun, 2 tahun, 3 tahun, 5 tahun, 10 tahun, Selamanya**. Tidak ada nilai di bawah 1 tahun dan tidak ada isian angka bebas. Kelompok terkunci ditolak di server, bukan hanya disembunyikan di layar.
- Memperpendek masa simpan: sebelum disimpan tampil peringatan dengan perkiraan jumlah catatan yang akan terhapus pada pembersihan berikutnya ("tidak bisa dikembalikan"), lalu Superadmin wajib konfirmasi. Penghapusan tetap terjadi pada jadwal harian 03:00; sebelum jam itu perubahan dapat dibatalkan dengan mengembalikan pengaturan. Tidak ada penghapusan seketika.
- Setiap perubahan masa simpan diaudit di kelompok `system-settings` (aktor, kelompok, nilai lama dan baru); nilai sama tidak diaudit.
- Nilai bawaan saat fitur dipasang sama dengan perilaku sekarang untuk 11 kelompok yang bisa diatur; dua kelompok yang sekarang 365 hari menjadi terkunci selamanya (Hak ubah rekam medis dan Pengaturan sistem).
- Hak lihat tidak berubah. Kelompok **Hak ubah rekam medis** tampil bagi pelaku yang sekarang melihat aksi delegasi di `access` (Superadmin semua; Admin cabangnya; dokter dan asisten untuk praktiknya) dan **bukan** log medis untuk aturan visibilitas.
- Jejak lima aksi delegasi edit medis (`grant_medical_edit_delegation`, `revoke_medical_edit_delegation` termasuk pencabutan berantai dari `revoke_assignment`, `request_medical_edit_delegation`, `approve_medical_edit_delegation_request`, `reject_medical_edit_delegation_request`) disimpan selamanya di kelompok baru, termasuk catatan lama yang sekarang di `access`: dipindah satu kali, hanya nama kelompok yang diganti, tidak ada yang dihapus. `revoke_assignment` sendiri tetap di `access`.
- Riwayat perubahan jenis gigi (`update_patient_dentition`) disimpan di kelompok jejak medis yang tidak dibersihkan, termasuk jejak lama (pekerjaan kode terpisah). Pemilik aturan jenis gigi: [07-odontogram/spec.md](../07-odontogram/spec.md).
- Baris masa simpan **"Pengiriman WhatsApp"**: bawaan 1 tahun, pilihan sama dengan di atas, **bukan** kelompok terkunci. Baris ini mengatur catatan pengiriman WhatsApp (OTP dan pemberitahuan; tabel milik [12-whatsapp-service/data.md](../12-whatsapp-service/data.md)), bukan kelompok `whatsapp` di audit log, dan dibersihkan pada jadwal 03:00. Bukan data medis.
- Nama teknis kelompok baru, bentuk penyimpanan di pengaturan sistem, perlakuan catatan tanpa nama kelompok, dan batas aksi `revoke_assignment`: **nama teknis ditetapkan saat implementasi**.
- Layar, props, validasi, dan teks pengaturan masa simpan: [11-admin-settings/spec.md](../11-admin-settings/spec.md). Aturan retensi umum: [04-security-privacy.md](../../04-security-privacy.md) §Audit.
- Kebijakan penghapusan data nyata (OQ-10) tetap terbuka dan wajib diputuskan sebelum data nyata; pilihan 10 tahun atau Selamanya tidak menjawabnya (§8).

**Keadaan kode sekarang** (belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md)):
- Satu batas umum `clean_after_days = 365` (`config/activitylog.php:13`). Jadwal harian `activitylog:clean --force` pukul 03:00 zona klinik (`routes/console.php:18`).
- `CleanAuditLogs` menghapus catatan yang `created_at`-nya lebih tua dari batas, kecuali `log_name` `medical-records` dan `medical-files` (`app/Actions/Admin/CleanAuditLogs.php:16,23`). Catatan tanpa `log_name` ikut 365 hari. Perintah `activitylog:clean` manual memakai Action yang sama sehingga tidak pernah menghapus log medis.
- Tidak ada kelompok "Hak ubah rekam medis"; lima aksi delegasi tertulis di `access`. `access` ikut 365 hari, `system-settings` dan `patients` (termasuk jenis gigi) juga.
- `SystemSettingKey` hanya memuat `default_session_capacity` (`app/Enums/SystemSettingKey.php:7`); tidak ada pengaturan masa simpan.
- Baris penghubung cabang dan praktik ikut terhapus lewat FK cascade saat catatan dihapus ([data.md](data.md) §1).

### 4.5 Hapus permanen data bukan medis

- Hapus permanen hanya untuk data bukan medis: catatan aktivitas sesuai masa simpan per kelompok (§4.4) dan sesi login. Kelompok rekam medis tetap selamanya.
- Keadaan kode: `CleanAuditLogs::deleteOldActivities` menghapus baris `activity_log` dengan `->delete()` (`CleanAuditLogs.php:18–26`). `InvalidateOtherSessions` menghapus baris sesi login akun saat ganti atau reset password dan saat akun dinonaktifkan (`app/Actions/Auth/InvalidateOtherSessions.php:11–19`); penghapusan sesi yang kedaluwarsa oleh Laravel: `[VERIFIKASI]` (tidak ada kodenya di repo). Tidak ada hapus permanen data medis. Aturan umum DB: [03-data-model.md](../../03-data-model.md) §Aturan DB umum.

### 4.6 Audit aksi WhatsApp baru

**Disetujui, belum di kode** (kodenya belum ada). Aksi tulis baru diaudit di kelompok `whatsapp` dengan properti tanpa QR, nomor lengkap, isi pesan, URL, dan secret:
- scan QR dan sambung ulang nomor utama atau nomor cabang;
- hapus sesi cabang;
- "Kirim sekarang" dan "Kirim ulang" di halaman Antrean pesan WhatsApp.

Tidak ada tombol untuk OTP dan kode OTP tidak pernah tampil. Pembacaan status dan antrean tidak diaudit. Hak lihat kelompok `whatsapp` di audit log tidak diubah oleh keputusan ini. Hak aksi (Superadmin semua; Admin cabang untuk cabangnya, tanpa nomor utama dan tanpa OTP): [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) dan [11-admin-settings/spec.md](../11-admin-settings/spec.md).

Keadaan kode: hanya `reset_whatsapp_pairing` yang diaudit (`app/Actions/Admin/ResetWhatsappPairing.php:39–43`). Admin cabang belum punya akses WhatsApp (`routes/admin.php:48–49`, `can:whatsapp.manage` hanya Superadmin menurut `RoleAndPermissionSeeder.php`).

## 5. Status & transisi

Tidak ada.

## 6. Istilah & enum

### 6.1 Kelompok audit (`log_name`)

Satu katalog, domain pemilik aksi menautkan. Label dari `lang/id/audit-log.php:32–47`. Penampil: kelompok mana yang tampil bagi Admin cabang (A), dokter (D), asisten (S); Superadmin melihat semua.

| `log_name` | Label | Aksi (ringkas, lihat §4.3) | A | D | S | Masa simpan sekarang | Masa simpan disetujui |
|---|---|---|---|---|---|---|---|
| `medical-records` | Rekam medis | `save_medical_record`, `save_follow_up`, `save_odontogram`, `save_periodontal`, `update_medical_record_visibility`, `reject_medical_change_request`, `conflict_medical_change_request`, `view_cross_doctor_history`, `print_visit_summary` | tidak | kunjungan sendiri | tidak | Selamanya | Selamanya, terkunci |
| `medical-files` | Berkas medis | `upload_medical_file`, `download_medical_file`, `update_medical_file_visibility` | tidak | kunjungan sendiri | tidak | Selamanya | Selamanya, terkunci |
| (baru) | Hak ubah rekam medis | Lima aksi delegasi edit medis (§4.4); nama teknis ditetapkan saat implementasi | sama seperti aksi delegasi di `access` sekarang | sama | sama | tidak ada kelompok ini | Selamanya, terkunci |
| `system-settings` | Pengaturan sistem | `update_system_setting` | tidak | tidak | tidak | 365 hari | Selamanya, terkunci |
| `auth` | Akun & login | §4.3 | dua aksi petugas | tidak | tidak | 365 hari | 365 hari bawaan, bisa diatur |
| `access` | Hak akses | §4.3 (tanpa lima aksi delegasi setelah pemindahan) | ya | 12 aksi praktik | 12 aksi praktik | 365 hari | 365 hari bawaan, bisa diatur |
| `schedules` | Jadwal & sesi | §4.3 | ya | ya | ya | 365 hari | 365 hari bawaan, bisa diatur |
| `doctor-settings` | Pengaturan dokter | `update_late_tolerance` (menunggu hasil sesi keterlambatan) | ya | ya | ya | 365 hari | 365 hari bawaan, bisa diatur |
| `appointments` | Pendaftaran | `cancel_appointment`, `reschedule_appointment` | ya | ya | ya | 365 hari | 365 hari bawaan, bisa diatur |
| `patients` | Data pasien | `update_patient_identity`, `move_patient_to_account`, `link_patient_to_account`, `update_patient_dentition` | tidak | tidak | tidak | 365 hari | 365 hari bawaan, bisa diatur (jenis gigi: lihat §4.4) |
| `branches` | Cabang | `create_branch`, `update_branch` | ya | tidak | tidak | 365 hari | 365 hari bawaan, bisa diatur |
| `tooth-conditions` | Kondisi gigi | `create_tooth_condition`, `update_tooth_condition` | tidak | tidak | tidak | 365 hari | 365 hari bawaan, bisa diatur |
| `consents` | Teks persetujuan | `create_consent_text`, `publish_consent_text` | tidak | tidak | tidak | 365 hari | 365 hari bawaan, bisa diatur |
| `whatsapp` | WhatsApp | `reset_whatsapp_pairing`; aksi baru §4.6 | tidak | tidak | tidak | 365 hari | 365 hari bawaan, bisa diatur |
| `reports` | Laporan | `export_operational_report` | tidak | tidak | tidak | 365 hari | 365 hari bawaan, bisa diatur |

Kelompok yang sudah ada di kode: 14 (`lang/id/audit-log.php:32–47`). Dengan kelompok baru menjadi 15: empat terkunci, sebelas bisa diatur. "Pengiriman WhatsApp" (§4.4) adalah baris masa simpan tambahan, bukan kelompok audit log.

Kolom A/D/S sumber: `BranchAuditScope.php:17–25`, `PracticeAuditScope.php:16–26,79–82`. Akun `auth` bagi Admin hanya `issue_manual_password_reset` dan `create_temporary_account`.

### 6.2 Istilah

| Istilah | Arti |
|---|---|
| Kelompok audit | Satu nilai `log_name`; sama dengan saringan "Jenis log". Satuan pengaturan masa simpan |
| Masa simpan | Lamanya catatan satu kelompok disimpan sebelum dihapus oleh pembersihan harian |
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

- D-451 — Masa simpan diatur per kelompok oleh Superadmin dan empat kelompok dikunci selamanya, supaya jejak medis dan jejak siapa yang mengatur penghapusan tidak pernah hilang sementara catatan operasional tetap bisa dibersihkan.
- D-418 — 365 hari untuk audit nonmedis dikonfirmasi sebagai nilai bawaan (bukan lagi batas tunggal); kebijakan penghapusan data nyata (OQ-10) tetap terbuka.
- D-482 — Catatan pengiriman WhatsApp diberi baris masa simpan sendiri, bawaan 1 tahun, bukan kelompok terkunci karena bukan data medis.
- D-481 — Aksi WhatsApp baru (scan QR, sambung ulang, hapus sesi cabang, kirim sekarang atau ulang) diaudit di kelompok `whatsapp`; Admin cabang mengelola WhatsApp cabangnya.
- D-476 — Angka tindakan hanya sah bila ada katalog tindakan; sampai itu laporan menandai angkanya "dari teks bebas, belum sah" dan rancangan katalog menunggu persetujuan user.
- D-463 — Target performa rekap (≤ 5 detik, ≤ 30 menit) dicatat "belum terbukti" agar tidak dianggap terpenuhi; target dan jadwal ukur diputuskan user kemudian.
- D-464 — Pemetaan REPORT-01 per peran ditulis, dan produk memuat kalimat "halaman pertama berbeda per peran", karena asisten memakai kalender tanpa kartu angka.
- D-473 (12.22) — Hapus permanen sengaja hanya untuk data bukan medis; kelompok rekam medis tetap selamanya.
- D-473 (12.20) — Kepala tabel laporan mengikuti aplikasi (tidak menempel saat digulir); gagasan kepala tabel menempel dicatat sebagai hal terbuka.
- D-444 — Tanpa izin atau peran 403, di luar lingkup 404, supaya keberadaan data yang tidak berhak diketahui tidak bocor.
- D-439 — Hak hanya dari role dan lingkup, izin langsung dihapus, Superadmin tanpa akses rekam medis.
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
- D-202 (g) — QR pairing diberi `Cache-Control: no-store` karena QR adalah kredensial pairing; reset pairing diaudit tanpa merekam kunjungan halaman.
- D-216 — Teks persetujuan berversi dibuat dan diterbitkan lewat Action dan diaudit di kelompok `consents`; alasan tidak tertulis di sumber.
- D-477 — Lampiran pasien tetap di disk privat server; pemakaiannya diaudit per berkas.

## 8. Hal terbuka

| Hal | Keadaan | Rujukan |
|---|---|---|
| Kebijakan retensi dan penghapusan data nyata | Terbuka, wajib diputuskan sebelum data nyata; tidak terjawab oleh pilihan 10 tahun atau Selamanya | [09-open-items.md](../../09-open-items.md) §OQ (OQ-10) |
| Infrastruktur publik dan biaya | Sisa OQ-14 setelah masa simpan tercatat | 09-open-items.md §OQ (OQ-14) |
| Katalog tindakan dan analitik frekuensi tindakan | Terbuka; rancangan (pengelola, wajib atau boleh teks bebas tambahan, data lama) perlu dirancang dan disetujui user | 09-open-items.md §OQ (OQ-13) |
| Target performa REPORT-09, TC-31 bagian performa, TC-38 | Belum terbukti; target dan jadwal ukur ditunda, sebaiknya sebelum data nyata | 09-open-items.md §OQ (belum bernomor; diusulkan di laporan penulis) |
| Penggantian nama segmen Periode | Terbuka | 09-open-items.md §OQ (OQ-61) |
| Kepala tabel laporan menempel saat digulir | Gagasan terbuka | 09-open-items.md §OQ (belum bernomor; diusulkan di laporan penulis) |
| Aturan keterlambatan: tanda Terlambat, pemberitahuan jadwal molor, laporan keterlambatan, toleransi terlambat dokter | Ditulis menurut kode sekarang; menunggu hasil sesi diskusi keterlambatan dan efek domino | [03-schedule-sessions/spec.md](../03-schedule-sessions/spec.md), [05-queue/spec.md](../05-queue/spec.md) |
| Admin cabang "boleh apa pun di cabangnya" | Arah, belum rinci; tidak dieksekusi | 09-open-items.md; [02-access-organization/spec.md](../02-access-organization/spec.md) |
| Pekerjaan kode masa simpan per kelompok (kelompok baru, pemindahan catatan lama, penyimpanan masa simpan, pembersihan per kelompok) | Belum dikerjakan; nama teknis ditetapkan saat implementasi | 09-open-items.md |
| Pekerjaan kode hak hanya dari role untuk audit (lingkup `all` bagi akun tanpa role) | Belum dikerjakan | 09-open-items.md |
| Pekerjaan kode tanda "belum sah" pada angka tindakan dan katalog tindakan | Belum dikerjakan | 09-open-items.md |
| Pekerjaan kode audit aksi WhatsApp baru dan baris masa simpan "Pengiriman WhatsApp" | Belum dikerjakan | 09-open-items.md; [12-whatsapp-service/spec.md](../12-whatsapp-service/spec.md) |
| Dampak tempat Tidak Hadir yang kembali ke kuota pada metrik `registered` | **Disetujui, belum di kode:** tempat Tidak Hadir kembali ke kuota. Keadaan kode: `registered` memakai status pemakan kuota selain Menunggu persetujuan (`BuildOperationalReport.php:74`), dan `consumesCapacity()` hanya mengecualikan Ditolak dan Dibatalkan (`app/Enums/AppointmentStatus.php:37–40`), sehingga Tidak Hadir masih terhitung di `registered`. Bila status itu berhenti memakan kuota, angka `registered` berubah; definisi akhirnya diputuskan bersama domain booking | [04-booking/spec.md](../04-booking/spec.md), 09-open-items.md |
| Uji beban dan uji keamanan resmi | Ditunda; sebaiknya sebelum data nyata | 09-open-items.md |
