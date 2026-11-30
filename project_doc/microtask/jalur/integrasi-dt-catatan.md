# Catatan jalur integrasi Data Table (penyelarasan test) — [D-285..D-299]

Diisi oleh worker test integrasi: **T1** (Pest Unit/Feature), **T2** (Vitest + `tsc`), **T3** (Pest Browser). Tiap worker hanya mengisi bagiannya. Pola isi mengikuti catatan jalur M13 (mis. [`m13-l-catatan.md`](m13-l-catatan.md)): harapan lama → harapan baru + D-xx.

## Kepala

- **Tujuan:** menggabungkan `ready-to-staging` dan `experimental/datatable-shadcn` ke `staging` tanpa kode rusak. Test lama yang harapannya sudah diganti keputusan D-285..D-299 diselaraskan **berdasarkan keputusan itu saja** (`08-testing.md` §0 dan §3b); dokumen diperbarui lebih dulu, test sesudahnya.
- **Branch:** `chore/integrasi-staging-datatable` (dari `staging` `d37ed82`; isi: `staging` + `ready-to-staging` + `experimental/datatable-shadcn`, dua commit merge, tanpa konflik).
- **Keputusan dasar:** D-285 (semua tabel daftar menjadi Data Table), D-286 (paginasi bawaan 10 + `per_page`), D-287 (cari otomatis 300 ms, tanpa tombol "Cari"), D-288 (teks jumlah daftar dihapus), D-289 (daftar `<ul>` menjadi tabel), D-290 (paginasi selalu tampil, pesan kosong rata tengah di ponsel), D-291 (satu bar atas untuk semua daftar), D-292 (pemilih tanggal dengan pilihan cepat), D-293 (paket `react-day-picker` + `@radix-ui/react-popover`), D-294 (paginasi bernomor), D-295 (Laporan memakai bar atas tanpa cari), D-296 (hapus `approvalsCountText`, `sessionsCountText`, `isCompleteDate` bersama test-nya), D-297 (tombol baris 44px ponsel / 32px mulai 768px), D-298 (tinggi baris `patient/visits` diukur di `tr`), D-299 (item terbuka memakai default kode).
- **Aturan:**
  - Setiap baris tabel di bawah menyebut D-xx pendukungnya. Harapan yang tidak punya D-xx pendukung tidak diubah; bila merah, laporkan dan tanya.
  - Titipan yang harus utuh: `formatPhone` (D-282), `ListUsers::matchKeyword` (OQ-58), `Appointment::rescheduledAppointment()` (D-279).
  - Worker menulis nomor baris dari berkas **setelah** perubahannya.

## T1 — Pest Unit/Feature

| Berkas:baris | Harapan lama | Harapan baru | Dasar (D-xx) |
|---|---|---|---|
| | | | |

## T2 — Vitest + tsc

| Berkas:baris | Harapan lama | Harapan baru | Dasar (D-xx) |
|---|---|---|---|
| | | | |

## T3 — Pest Browser

| Berkas:baris | Harapan lama | Harapan baru | Dasar (D-xx) |
|---|---|---|---|
| `AppointmentApprovalFlowTest:80` | `label[for=filter-*]` + pemicu "Semua dokter/cabang", `assertValue('#filter-date','')`, `@approval-count` "1 pendaftaran" | pemicu "Dokter: Semua"/"Cabang: Semua" (`aria-label` = label), tombol "Tanggal: Semua tanggal", rentang bar info `approval-info` "1–1 dari 1" | D-288, D-291, D-292 |
| `AppointmentApprovalFlowTest:112` | `@approval-count` "2 pendaftaran" | rentang "1–2 dari 2" | D-288 |
| `AppointmentApprovalFlowTest:133` | "0 pendaftaran", paginasi tidak ada | kalimat kosong di baris tabel, rentang "0 dari 0", paginasi tampil, "Ke halaman berikutnya" nonaktif | D-288, D-290 |
| `AppointmentApprovalFlowTest:145` | `fill('#filter-date', …)`, total "1/2 pendaftaran", kosongkan isian | buka dengan `?date=2036-11-12`, pilih tanggal 10 di popover kalender (`td[data-day]`), "Hapus tanggal"; rentang bar info; dokter/cabang terbawa | D-291, D-292 |
| `AppointmentApprovalFlowTest:181` | 21 baris: "1–20 dari 21", tautan `a` Berikutnya → "21–21" | 10 per halaman: "1–10 dari 21" → "Ke halaman berikutnya" "11–20" → "Ke halaman terakhir" "21–21"; `aria-current=page` | D-286, D-294 |
| `SelectedAppointmentsActionsTest:55` | fokus ke `approval-count` setelah dialog | fokus ke wadah `approval-list` | D-288 |
| `AdminAuditLogFlowTest:32; AuditLogPracticeFlowTest:42, 56` | `audit-log-count` "2/1 catatan" | rentang `audit-log-table-info` "1–2 dari 2"/"1–1 dari 1" | D-288 |
| `AuditLogFlowTest:115` | "9 catatan" | rentang "1–9 dari 9" | D-288 |
| `AuditLogFlowTest:143` | label terlihat Jenis log/Pengguna/Tanggal mulai/akhir, tombol "Cari", `type=date` | label `sr-only` "Pengguna", tanpa tombol di form cari, "Jenis log: Semua", "Tanggal: Semua tanggal", tanpa teks Tanggal mulai/akhir, tanpa "Hapus filter" | D-287, D-291, D-292 |
| `AuditLogFlowTest:160` | pemicu "Akun & login", "2/9 catatan" | "Jenis log: Akun & login"/"Jenis log: Semua", rentang "1–2 dari 2"/"1–9 dari 9" | D-288, D-291 |
| `AuditLogFlowTest:179` | isi + tombol "Cari" / Enter, "1/0 catatan" | isi lalu tunggu kiriman otomatis / Enter, rentang "1–1 dari 1"/"0 dari 0" | D-287, D-288 |
| `AuditLogFlowTest:201` | dua `input type=date`, bantuan "Isi kedua tanggal…", galat di bawah "Tanggal akhir" | popover kalender: tanggal pertama → bantuan "Pilih tanggal akhir…" tanpa kiriman; dua tanggal dibalik otomatis; tanggal sama dua kali = satu hari; "Hapus tanggal"; galat server (lewat URL) di bawah tombol `#audit-log-date` | D-292 |
| `AuditLogFlowTest:245` | 20 per halaman, `div > :first/:last-child` | 10 per halaman, tombol "Ke halaman sebelumnya/berikutnya/terakhir/pertama" | D-286, D-294 |
| `AuditLogDataTableFlowTest:77` | klik `[audit-log-pagination] div > :last-child` → page 2 | "Ke halaman terakhir" → page 3 (22 log, 10 per halaman); isi baris sama | D-286, D-294 |
| `UserAccessManagementFlowTest:70` | label terlihat + tombol "Cari", "Semua role", `@user-count` | label `sr-only`, tanpa tombol di form cari, "Role: Semua", rentang "1–2 dari 2" | D-287, D-288, D-291 |
| `UserAccessManagementFlowTest:87, 117` | tombol "Cari", `@user-count`, pemicu "Asisten" | cari otomatis/Enter, rentang bar info, "Role: Asisten"; kata kosong otomatis membuang `q` | D-287, D-288, D-291 |
| `UserAccessManagementFlowTest:144` | 20 per halaman, 26 → "1–20"/"21–26" | 10 per halaman: "1–10" → "11–20" → "21–26" (6 baris) → pertama | D-286, D-294 |
| `UserAccessManagementFlowTest:394` | tinggi `[user-pagination] div > :last-child`, halaman bawaan | tinggi tombol "Ke halaman berikutnya"; dibuka `?per_page=50` agar baris nama panjang di halaman yang dibuka | D-286, D-294 |
| `StaffPatientIndexTest:54` | `@patient-count`; "S" + tombol Cari → galat server | rentang "1–2 dari 2"; "S" + Enter tidak dikirim (tanpa `q`, tanpa galat); galat server dibuktikan lewat URL `?q=S` | D-287, D-288 |
| `StaffPatientIndexTest:87, 98` | tombol "Cari", `@patient-count` | cari otomatis, `assertQueryStringHas('q')`, rentang bar info | D-287, D-288 |
| `StaffPatientIndexTest:128` | Tab: kolom cari → "Cari" → urut Pasien → nama → Lihat | Tab: kolom cari → "Reset" → "Baris per halaman" → urut Pasien → nama → Lihat (semua bercincin fokus) | D-287, D-291 |
| `StaffPatientIndexTest:161` | tinggi tombol "Cari" 44/40 | tinggi kolom cari 44/40; tombol baris tetap 44/32 | D-287, D-297 |
| `StaffPatientIndexTest:181` | 22 hasil "1–20 dari 22" di nav, tautan `a` | "1–10 dari 22" di bar info, "Ke halaman berikutnya" → "11–20", `q` terbawa | D-286, D-291, D-294 |
| `StaffChangeRequestsIndexTest:82, 129` | `change-request-count`; fokus ke total | rentang "1–2 dari 2"; fokus ke `change-request-list` | D-288 |
| `StaffChangeRequestsIndexTest:309` | 20 per halaman, tautan `a` | 10 per halaman "1–10" → "11–20" → terakhir "21–21"; `status` terbawa | D-286, D-294 |
| `StaffOperationalListsTest:76–174` | rentang di nav "1–20 dari 21", tombol "Cari", tautan `a`, nama ke-21 | rentang di bar info `{tabel}-info` "1–10 dari 11" (PER_PAGE + 1), cari otomatis, "Ke halaman berikutnya", nama ke-(PER_PAGE + 1) | D-286, D-287, D-291, D-294 |
| `StaffSessionAssistantDelegationTableTest:30–198` | rentang di nav "1–20 dari 21", tombol "Cari", tautan `a`, `fill('#filter-date')`, "Asisten 21" | rentang bar info "1–10 dari 11", cari otomatis, "Ke halaman berikutnya", tanggal lewat popover, nama ke-(PER_PAGE + 1) | D-286, D-287, D-291, D-292, D-294 |
| `SessionManagementFlowTest:91, 123, 194` | label terlihat, `assertValue('#filter-date')`, "Semua dokter", `@session-count` | "Tanggal: 10 Nov 2036", "Dokter: Semua"/"Cabang: Semua", rentang "1–1/1–3/0 dari …" | D-288, D-291, D-292 |
| `SessionManagementFlowTest:145` | `assertValue('#filter-date', hari ini)` | "Tanggal: Hari ini", pilihan cepat "Hari ini" `aria-pressed`, sel hari ini terpilih | D-292 |
| `SessionManagementFlowTest:156, 229` | `fill('#filter-date')`, "Cabang Melati", `assertValue` | pilih tanggal di popover, "Cabang: Cabang Melati", "Tanggal: 10/11 Nov 2036" | D-291, D-292 |
| `StaffReportsIndexTest:134` | label + nilai Tanggal mulai/akhir, "Semua cabang" dst. | "Tanggal: 10 Nov – 16 Nov 2036", tanpa teks Tanggal mulai/akhir, "Cabang/Dokter/Status/Sumber: Semua" (`aria-label`) | D-291, D-295 |
| `StaffReportsIndexTest:203; StaffReportsExportTest:81` | `fill('#report-date-to')`, pemicu "Dibatalkan"/"Cabang Melati", `assertValue` tanggal hari ini | dua klik tanggal di popover, "Status: Dibatalkan"/"Cabang: Cabang Melati", "Tanggal: Hari ini" setelah Periode Hari | D-291, D-292, D-295 |
| `StaffReportsIndexTest:247` | isi tanggal akhir > 366 hari → galat di bawah "Tanggal akhir" | rentang 367 hari lewat URL → galat server di bawah tombol `#report-date` (aria), data lama tetap | D-295 |
| `StaffReportsIndexTest:294, 319` | Tab ke `report-date-from`; ukur dua isian tanggal | Tab ke `report-date`; ukur satu tombol rentang | D-295 |
| `StaffQueueShowTest:232` | `assertMissing(queue-table)` tanpa sesi | tabel tampil, `queue-no-session` di baris isi tabel | D-273, D-285 |
| `TableFrameEmptyStateTest:179` | "0 dari 23" di nav, tautan Sebelumnya `href` page=98 | "0 dari 23" di bar info, paginasi tampil, "Ke halaman sebelumnya" aktif / "berikutnya" nonaktif, "Ke halaman terakhir" → page 3 (lihat butir tanya) | D-290, D-291, D-294 |
| `ScheduleManagementFlowTest:121, 173, 299, 343` | teks satu `<li>` "alasan · cabang · dokter"; urutan `exception-list > li` | sel terpisah (`exceptionCells`), urutan `exception-table tbody tr`; judul kolom Dokter | D-289 |
| `ScheduleManagementFlowTest:149` | `assertMissing(exception-list > li)` | kalimat kosong di satu baris `exception-table` | D-273, D-289 |
| `PatientFollowUpsTest:65, 94` | "drg. Rina Wijaya · Cabang Utama", `li`, `assertMissing(ul)` | sel Dokter/Cabang terpisah, `tbody tr`, kosong = satu baris `table-empty` | D-273, D-289 |
| `PatientHistoryListsTest:41` | "1–20 dari 21" di nav, tautan `a`, tombol "Cari" | bar info "1–10" → "11–20" → terakhir "21–21", cari otomatis (halaman kembali ke 1) | D-286, D-287, D-291, D-294 |
| `PatientVisitsTest:82, 118` | dokter · cabang satu teks, `li`, `assertMissing(ul)`; hitung tombol di `main` | sel terpisah, `tbody tr`, kosong `table-empty`; tombol aksi "Lihat" di `tbody` tidak dihitung | D-273, D-289 |
| `PatientVisitsTest:185` | Tab: kolom cari → "Cari" → `closest('li')` | kolom cari → "Baris per halaman" → `closest('tr')` | D-287, D-289, D-291 |
| `PatientVisitsTest:223` | tinggi tautan `a` ≥ 64 di semua lebar | tinggi `tr[patient-visit-{id}]` ≥ 64 di bawah 768px, ≥ 48 mulai 768px (390px lulus 64, tanpa perbaikan kode) | D-298 |
| `StaffPatientShowTest:659, 760, 807` | "2 lampiran/jadwal kontrol/kunjungan"; "drg. Rina · Cabang Utama"; `li` | rentang bar info "1–2 dari 2"; sel Dokter/Cabang terpisah; `tbody tr` | D-288, D-289 |
| `StaffPatientShowTest:702` | Tab: kolom cari → "Cari" → Unduh | kolom cari → "Baris per halaman" → Unduh → Lihat kunjungan | D-287, D-291 |
| `StaffPatientShowTest:738` | Unduh/Lihat kunjungan ≥ 40 di 768 | ≥ 44 di bawah 768px, ≥ 32 mulai 768px | D-297 |
| `StaffPatientShowTest:796, 833` | `assertMissing(… ul)` | kalimat kosong di satu baris tabel (`table-empty`) | D-273, D-289 |
| `StaffPatientShowTest:844` | "21 kunjungan", "1–20 dari 21" di nav, tombol "Cari" | bar info "1–10" → "11–20", cari otomatis | D-286, D-287, D-288, D-291, D-294 |
| `StaffVisitFilesTest:238` | Unduh ≥ 40 di 768 | Unduh ≥ 32 mulai 768px (unggah tetap 44/40) | D-297 |
| `StaffVisitFollowUpsTest:59` | "1 jadwal kontrol" | satu baris di `staff-follow-up-table` (panel tanpa paginator) | D-288, D-289 |
| `StaffVisitShowTest:424` | "drg. Budi · Cabang Timur" satu teks | sel Dokter "drg. Budi" dan Cabang "Cabang Timur" | D-289 |
| `ControlSizeCleanupTest:79, 100 (d7)` | tidak mengukur tombol paginasi | ikut mengukur `[data-slot=pagination-link]` 44/40 (filter berlabel, "Baris per halaman", tombol tanggal sudah terukur lewat `select-trigger`/`button`) | D-291, D-292, D-294 |

## Garis awal (sebelum penyelarasan test)

Diukur worker I0 pada `4982504` (30 Nov 2026), tanpa perbaikan apa pun; laporan lengkap di luar repo (`storage/logs/orca/integrasi-dt/I0-LAPORAN.md`, di-ignore git). Ringkasan sebagai titik awal:

| Pemeriksaan | Hasil garis awal |
|---|---|
| `vendor/bin/pint --test` | lulus, 0 pelanggaran |
| `vendor/bin/phpstan analyse --memory-limit=1G` | lulus, 0 galat |
| `npm run check` | lulus setelah `npm --prefix whatsapp-service ci` (0 galat/format di aplikasi; sebelumnya merah hanya karena `whatsapp-service/node_modules` belum ada di worktree baru) |
| `npm run types:check` | **54 galat** di 17 berkas, semuanya berkas test |
| `npm run test` (Vitest) | 214 berkas: 177 lulus, **37 gagal** (36 dengan test gagal + 1 gagal dimuat); 1.635 test: 1.514 lulus, **121 gagal** |
| `npm run build` | lulus |
| Pest paralel `--testsuite=Unit,Feature,Browser` | 6.130 test: 5.995 lulus, **135 merah** (130 gagal + 5 galat "Undefined array key") |
| Pest Concurrency (serial) | lulus, 9/9 |

Rincian merah Pest (135):

| Kelompok | Merah | Sudah diperkirakan sebelum integrasi | **Tidak** diperkirakan |
|---|---|---|---|
| Pest Unit | 1 | 1 | 0 |
| Pest Feature | 58 | 48 | 10 |
| Pest Browser | 76 | 69 | 7 |
| **Pest total** | **135** | **118** | **17** |
| Vitest (per berkas) | 37 | 31 | 6 berkas (13 test) |
| `tsc` | 54 galat / 17 berkas | 54 | 0 |

Catatan dari I0 untuk T1–T3:

- Dari 17 Pest yang tidak diperkirakan, 13 efek perubahan kontrak/teks yang sama dengan yang diperkirakan (bawaan 10 baris, props `users` berbentuk `{data, meta, links}`, teks jumlah `audit-log-count` dihapus). Empat test di empat berkas sempat **tidak pasti**:
  - `StaffVisitFilesTest` dan `StaffPatientShowTest` (tinggi tombol baris 32px di 768px): diputuskan **D-297**;
  - `PatientVisitsTest` (tinggi diukur pada tautan, bukan baris): diputuskan **D-298**;
  - `AuditLogDataTableFlowTest:81` (Timeout; klik `[data-test="audit-log-pagination"] div > :last-child`): kemungkinan hanya selektor usang karena paginasi bernomor [D-294], belum diperiksa di DOM. T3 memeriksa dulu; bila ternyata kode yang salah, tanya.
- Vitest: 6 berkas (13 test) yang tidak diperkirakan: `audit-log-table.test.tsx`, `tooth-condition-table.test.tsx` (butuh `usePage`), `data-table-query.test.tsx` (`DEFAULT_QUERY_KEYS` kini punya `perPage`), `pages/admin/doctors.test.tsx`, `pages/patient/follow-ups/index.test.tsx`, `pages/patient/visits/index.test.tsx` (mock `usePage` tanpa `url`).
- Hijau di garis awal padahal diperkirakan merah (T3/T2 periksa apakah masih menguji perilaku baru, tanpa melemahkan harapan): `DoctorManagementFlowTest`, `BranchManagementFlowTest`, `ConsentTextManagementFlowTest`, `WhatsappConnectionFlowTest`, `ToothConditionManagementFlowTest`, `ToggleSizeTest`, `TouchTargetSizeTest`, `ControlSizeCleanupTest`, Vitest `data-table-source.test.tsx`, `data-table-toolbar.test.tsx`, `kit-adoption-jalur-*`.
- Tidak ada test labil di garis awal; `DoctorStatusBranchFlowTest` hijau (D-284 bertemu tabel Dokter yang baru; tetap diperiksa).
- Lane DB uji worktree integrasi: `toothfairy_poli_gigi_wt_integrasi_testing` lewat `phpunit.lane.xml` (di-ignore git).
