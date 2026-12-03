# 11 — Glossary (Kamus Istilah & Penamaan)

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; 24 Nov 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276]; 30 Nov 2026 — istilah Data Table, bar atas, paginasi, dan pemilih tanggal [D-285..D-295]; baris bawah paginasi, bar info dihapus [D-304]; 2 Des 2026 — bar atas dua baris, `DataTablePerPage` [D-331]; 30 Nov 2026 — istilah kalender sesi asisten, blok sesi, panel bertumpuk, wizard pemeriksaan [D-306..D-311]; 1 Des 2026 — istilah kalender asisten v2: pita sesi, kotak janji temu, kotak menunggu, chip "+N pasien", panel daftar pasien sesi, Pindahkan [D-313..D-318]; 3 Des 2026 — istilah kode integrasi `pre-staging`: pengganti menunggu persetujuan, status boleh dipindah petugas, syarat setujui sesi, scope sesi hari ini, `SELECT_TRIGGER_WRAP`; `LabelCell` menjadi `SessionLabelCell` [D-383, D-384, D-387, D-389] |
| Sumber utama | `01-prd.md` v1.5 [D-276, D-280], `10-decision-log.md` |
| Aturan | **Satu-satunya sumber nama** untuk enum, role, permission, dan label UI. Bila kode/dokumen lain berbeda, dokumen ini yang benar; perubahan nama wajib lewat decision log. |

Label sumber: `[PRD §x]` = dari PRD; `[D-xx]` = keputusan user; `[DL-xx]` = usulan tim (lihat `10-decision-log.md`, status bisa *Diusulkan*).

## 1. Aturan bahasa [D-01]

| Lapisan | Bahasa | Contoh |
|---|---|---|
| Dokumen proyek | Indonesia | dokumen ini |
| Nama di kode (class, function, variabel, tabel, kolom, enum, route name, permission) | **Inggris** | `ApproveAppointment`, `pending_approval`, `appointments.approve` |
| Teks yang tampil di layar (label, pesan error, notifikasi) | Indonesia | "Menunggu Persetujuan" |
| Komentar kode | Indonesia atau Inggris, konsisten per file; hanya untuk menjelaskan **mengapa** | — |

## 2. Istilah domain

| Istilah (UI / dokumen) | Nama di kode | Arti |
|---|---|---|
| Akun | `User` / tabel `users` | Identitas login: nomor HP + password. Satu nomor HP = satu akun [PRD §5.1A] |
| Pasien | `Patient` / `patients` | Orang yang diperiksa. Satu akun boleh punya banyak pasien (akun keluarga) |
| Pemilik akun | `accountUser` (relasi `Patient::accountUser()`) | Akun yang mengelola pasien tersebut |
| Akun keluarga | — (konsep) | Satu akun dengan lebih dari satu pasien [PRD Q48] |
| Pasien offline | `Patient` dengan `account_user_id = null` | Pasien yang didaftarkan petugas tanpa akun [PRD §5.2] |
| Nomor Rekam Medis (No. RM) | `medical_record_number` | Format `RM-YYYY-NNNNN` [PRD §6.6B] |
| Klinik | `Clinic` / `clinics` | Satu organisasi (pilot satu baris) |
| Cabang | `Branch` / `branches` | Lokasi praktik |
| Dokter | `Doctor` / `doctors` | Profil dokter, terhubung ke satu `User` |
| Asisten (asisten dokter) | `User` ber-role `assistant` | Terhubung ke dokter lewat assignment |
| Petugas | — (konsep) | Asisten **atau** dokter yang menjalankan tugas operasional [PRD Q60] |
| Undangan / kode join | `DoctorAssistantInvite` | Dibuat dokter untuk mengajak asisten; masa berlaku dipilih dokter 1–30 hari (bawaan 7), sekali pakai [D-23] |
| Assignment | `DoctorAssistantAssignment` | Relasi aktif dokter–asisten per cabang (many-to-many) |
| Toleransi keterlambatan | `doctors.late_after_minutes` | Satu nilai per dokter, dalam menit [PRD Q42] |
| Jadwal praktik (rutin) | `PracticeSchedule` | Pola mingguan: hari, jam, durasi sesi, kapasitas default |
| Pengecualian jadwal / libur | `ScheduleException` | Tanggal ketika sesi tidak diterbitkan |
| Jadwal khusus | `AppointmentSession` dengan `practice_schedule_id = null` | Sesi yang dibuat manual [DL-12] |
| Sesi | `AppointmentSession` / `appointment_sessions` | Unit waktu yang dapat dipesan, punya kapasitas |
| Kuota / kapasitas | `appointment_sessions.capacity` | Jumlah maksimum pendaftaran yang memakai kuota |
| Sisa kuota | `remaining_capacity` (kunci Resource/props, dihitung dari capacity − filled_capacity; tidak disimpan; PHP tidak punya atribut `remainingCapacity`) | `capacity − jumlah appointment yang memakai kuota` [PRD §7.2] |
| Pendaftaran / booking | `Appointment` / `appointments` | Pendaftaran satu pasien ke satu sesi |
| Nomor referensi pendaftaran | `reference_number` | Format `BK-YYYYMMDD-NNNN` [PRD §6.6B] |
| Nomor antrean | `queue_number` | Angka 1, 2, 3… per sesi, diberikan saat disetujui [PRD Q61] |
| Urutan antrean | `sort_order` | Posisi panggil; dapat diubah petugas tanpa mengubah `queue_number` |
| Nomor sedang dilayani | `appointment_sessions.current_appointment_id` | Appointment yang sedang `in_service` [DL-10] |
| Kunjungan | `Visit` / `visits` | Pelayanan nyata, dibuat saat pasien mulai diperiksa |
| Catatan medis | `MedicalRecord` / `medical_records` | Isi klinis satu kunjungan |
| Catatan internal | `medical_records.internal_note` | **Tidak pernah** dikirim ke pasien [PRD MED-09] |
| Odontogram | `OdontogramEntry` / `odontogram_entries` | Kondisi gigi per kunjungan, penomoran FDI |
| Kondisi gigi | `ToothCondition` / `tooth_conditions` | Daftar baku yang dapat diatur [PRD ODONTO-02] |
| Ukuran periodontal | `PeriodontalMeasurement` / `periodontal_measurements` | Hasil pemeriksaan periodontal satu situs probing pada satu gigi di satu kunjungan: kedalaman poket, resesi, dan penanda perdarahan/plak/pus/karang gigi (§6.4) [D-253] |
| Jenis gigi (pilihan) | `Dentition` / `patient_dentition_preferences` | Pilihan dokter untuk pasien: Permanen, Susu, atau Campuran; bagian rekam medis, hanya dokter kunjungan (atau asisten berdelegasi `odontogram`) yang boleh memilihnya [D-253, D-258] (§6.5) |
| Riwayat (baris diganti) | kolom `superseded_at` pada `odontogram_entries` dan `periodontal_measurements` | `null` = aktif; terisi = baris sudah diganti penyimpanan berikutnya, tetap tersimpan sebagai riwayat dan tidak dihapus [D-179, D-253] |
| Kunjungan terakhir | prop `last_visit: {started_at, timezone}` pada baris `staff/patients/index` (`StaffPatientListResource`) | Tanggal kunjungan terbaru pasien **dalam lingkup baca klinis petugas** (`Visit::clinicallyViewableBy`); "—" bila belum ada atau di luar lingkup; kolom tidak ada bagi pengguna tanpa hak baca klinis [D-255, D-128, D-191 (e)] |
| Kolom cari / `q` (cari otomatis) | parameter query `q`; `App\Support\ListSearch`, `App\Http\Requests\SearchListRequest`; frontend `SearchField` (`components/search-field.tsx`), `useDebouncedSearch` (`hooks/use-debounced-search.ts`), `LIST_SEARCH_DEBOUNCE_MS` | Kata kunci daftar; kosong = daftar penuh; dicocokkan hanya ke kolom yang tampil di tabel, `%`, `_`, dan garis miring terbalik dianggap teks biasa [D-255]. **Cari otomatis [D-287]:** terkirim 300 ms setelah berhenti mengetik atau langsung dengan Enter, **tanpa tombol "Cari"**; kunjungan `replace: true`; halaman pasien, riwayat, dan kontrol tidak mengirim kata kurang dari 2 huruf (`PATIENT_LIST_SEARCH_MIN_LENGTH`); label kolom hanya untuk pembaca layar (`sr-only`), tampilan = ikon cari + placeholder [D-291]. Kunci query bisa bukan `q` (audit log: `causer`) |
| Tabel data (Data Table) | `components/data-table` (`useDataTable`, `DataTable`, `DataTableToolbar`, `createDataTableColumnHelper`); pembungkus daftar admin `AdminListSection` | Tabel semua halaman daftar [D-285, memperluas D-265 yang menyebut delapan]: urut kolom di server (hanya daftar yang punya whitelist `ListSort` [D-265, D-285 (3)]), bar atas, baris bawah paginasi server (`manualPagination`, [D-286, D-304]), pilih baris (hanya Persetujuan dan Antrean [D-271 (4)]); bergaris, keadaan kosong di dalam tabel [D-273]. Tanpa paginator (antrean, Kondisi gigi, tiga panel `staff/visits/show`) tanpa baris bawah paginasi. Pengecualian: tabel Laporan (`staff/reports`) dan kartu anggota keluarga [D-285 (4)]. Berbasis `@tanstack/react-table` v9 (`design/04` §7.1a) |
| Bar atas | `DataTableToolbar` (`components/data-table/data-table-toolbar.tsx`), `DataTableFilterItem` | Dua baris di atas tabel [D-331; ~~satu baris: cari, filter, Reset, D-291~~]: baris 1 filter halaman + "Reset"; baris 2 (baris atas tabel) "Baris per halaman" kiri dan kolom cari kanan; ponsel: filter, cari selebar layar, lalu "Urutkan menurut" + "Baris per halaman" (tidak ada kontrol disembunyikan). Laporan memakainya tanpa kolom cari [D-295] |
| Baris per halaman (komponen) | `DataTablePerPage` (`components/data-table/data-table-per-page.tsx`), `PAGE_SIZE_OPTIONS`; `SearchSlotProvider`/`useSearchSlot` (`data-table-search-slot.tsx`) | Pemilih jumlah baris milik tabel di baris atas tabel (kiri; ponsel kanan, sebaris "Urutkan menurut") [D-331]. Kolom cari milik halaman "dipinjamkan" ke baris atas yang sama lewat context oleh `DataTableToolbar` yang membungkus tabel; toolbar tanpa children (halaman multi-tabel, Laporan) merender baris cari sendiri rata kanan |
| ~~Bar info~~ | ~~`DataTableInfoBar` (`components/data-table/data-table-info-bar.tsx`)~~ | **Dihapus, diganti D-304.** Dulu baris di atas tabel berpaginasi ("1–10 dari N · Baris per halaman [10]"); kini rentang ada di baris bawah (lihat "Paginasi"), "Baris per halaman" di baris atas (D-331), dan ringkasan pilihan baris + "Urutkan menurut" (ponsel) di baris atas `DataTableTopRow` (`components/data-table/data-table.tsx`) |
| Baris per halaman (`per_page`) | query `per_page` (halaman multi-daftar: `<daftar>_per_page`); `ListPagination::PER_PAGE` (10), `PER_PAGE_OPTIONS` (10/20/25/30/40/50), `MAX_PER_PAGE` (50); frontend `PAGE_SIZE_OPTIONS` | Jumlah baris satu halaman daftar, dipilih lewat pemilih di baris atas tabel (`DataTablePerPage`, D-331; ~~baris bawah, D-304~~); nilai bilangan bulat di luar pilihan = bawaan 10 tanpa galat, bukan bilangan bulat = ditolak validasi [D-286] |
| Paginasi (baris bawah) | `DataTablePagination` (`components/data-table/data-table-pagination.tsx`); primitif `components/ui/pagination.tsx` | Di bawah tabel, pola bawaan Data Table shadcn [D-304]: kiri rentang "1–10 dari N"; kanan "Halaman 2 dari 5" dan tombol ikon `« ‹ › »` (tanpa nomor halaman, tanpa elipsis, tanpa "Sebelumnya"/"Berikutnya"); ponsel dua baris, « » mulai 768px; tombol 44px ponsel / 32px mulai 768px; selalu tampil bila tabel punya paginator, termasuk satu halaman dan nol baris [D-290]. ~~Bernomor `« ‹ Sebelumnya 1 … 5 … Berikutnya › »` (D-294 (1)–(3))~~ diganti D-304. `ui/pagination` = primitif shadcn yang hanya dipakai `DataTablePagination` (elemen `<nav>`) |
| Segmen daftar | `ListViewSwitch` (`components/data-table/list-view-switch.tsx`), `AssistantsViewSwitch`, `ToggleGroup` kit (`DelegationsViewSwitch` dihapus D-333, diganti tab) | Kontrol "Asisten (n) \| Undangan (n)" / "Delegasi (n) \| Permintaan (n)" di ponsel (<768px) yang memilih satu daftar di `staff/assistants` / `staff/delegations`; pilihan di URL `?tab=undangan` / `?tab=permintaan` [D-330, D-332]. Istilah kerja: di layar tidak ada kata "segmen" |
| Tab (bergaris) | `Tabs`, `TabsList`, `TabsTrigger`, `TabsContent` (`components/ui/tabs.tsx`, Radix) | Tab bergaris bawah gaya shadcn dengan satu tab aktif (teks foreground + garis bawah tebal), bukan kotak atau segmen; dipakai `staff/delegations` (D-333). Pemicunya ber-`data-test` `delegations-tab-delegasi` / `delegations-tab-permintaan`. |
| Pil perhatian | `TabCountPill` (`components/delegations/delegations-layout.tsx`), prop Inertia `attention` | Pil bulat merah (`destructive`) berangka di sudut kanan atas label tab: Delegasi = delegasi Aktif berakhir dalam 24 jam, Permintaan = permintaan Menunggu; tidak ikut hasil cari; tidak tampil bila 0 (D-333). Berbeda dari badge abu-abu hitungan di menu samping (D-122). |
| ~~Dialog detail~~ (dihapus D-333) | ~~`DelegationDetailDialog`~~ | Dihapus bersama tombol "Detail" (D-333); jangan dipakai lagi. |
| Layout container | `DataTable layout="container"`, `TableLayoutProvider` (`components/ui/table-layout.tsx`), token `--container-table` (35rem) | Opsi Data Table: bentuk tabel/daftar mengikuti lebar kolom (varian `@table:`), bukan lebar layar; dipakai dua tabel berdampingan di `staff/assistants` [D-330] |
| Filter pilihan | `DataTableFilterSelect` (`components/data-table/data-table-filter-select.tsx`) | Filter bar atas dengan label di dalam pemicu: "Dokter: Semua", "Role: Semua"; daftar pilihan tetap "Semua dokter", "Semua role"; berlaku langsung saat dipilih [D-291] |
| Pemicu Select membungkus | `SELECT_TRIGGER_WRAP` (`components/schedules/practice-fields.tsx:27`, di samping `SELECT_TRIGGER`) | Satu konstanta rangkaian kelas pemicu `Select` yang **membungkus** teks panjang (tinggi bebas, minimal 44px di ponsel dan 40px mulai 768px, teks nilai tidak dipotong "…") sebagai pengecualian terhadap perilaku kit `ui/select` yang memotong [D-334 (5)]. Tiga pemakai: pemilih "Sesi" di `staff/queue/show`, "Posisi di antrean" di dialog Pulihkan, dan "Posisi" di dialog Pindahkan kalender; dua dialog menambah `md:py-1.5` sendiri [D-387] |
| Pemilih rentang tanggal | `DateRangeFilter` (`components/date-range-filter.tsx`) | Satu tombol "Tanggal: …" membuka popover berisi Pilihan cepat dan kalender rentang; dipakai Audit log (boleh kosong, "Hapus tanggal") dan Laporan (`required`, `maxDays` 366). Klik tanggal yang sama dua kali = satu hari. "Hari ini" menurut zona klinik [D-292, D-295] |
| Pemilih tanggal | `DatePickerFilter` (`components/date-picker-filter.tsx`) | Satu tanggal dengan Pilihan cepat Hari ini dan Besok dan kalender satu tanggal; Persetujuan tidak wajib ("Semua tanggal", "Hapus tanggal"), Sesi wajib (`required`, tanpa "Hapus tanggal") [D-292]. Isian tanggal di form/sheet tetap `type="date"` |
| Pilihan cepat | grup berlabel "Pilihan cepat" di popover `DateRangeFilter` dan `DatePickerFilter` | Rentang: Hari ini, 7, 14, 30, 90 hari terakhir (= hari ini − (N−1) sampai hari ini), Kustom; satu tanggal: Hari ini, Besok. Langsung berlaku dan menutup popover [D-292] |
| Reset | `RESET_FILTERS_LABEL` ("Reset"), `resetQuery` (`data-table-query.ts`), `data-test` `{data-test bar atas}-reset` | Tombol ghost berikon X di bar atas, tampil hanya bila kata cari atau filter aktif; mengosongkan kata cari, filter, dan kunci halaman semua daftar, mempertahankan urut dan `per_page`, lalu fokus ke kolom cari [D-291] |
| Urut kolom | query `sort` (id kolom) dan `direction` (`asc`/`desc`); `App\Support\ListSort` | Pengguna mengurutkan daftar lewat judul kolom (ponsel: pilihan "Urutkan menurut"); kolom di luar whitelist halaman ditolak sebagai galat validasi (302 + `errors.sort` untuk GET biasa, 422 untuk JSON); halaman multi-daftar memakai `<daftar>_sort`/`<daftar>_direction`; urutan bawaan halaman tetap kunci terakhir [D-265, D-268] |
| Pilih baris | `rowSelection` (keadaan tampilan `useDataTable`) | Kotak centang per baris dan "pilih semua baris di halaman ini"; hanya di Persetujuan dan Antrean (halaman lain `selectable: false` [D-271 (4)]); terikat id baris dan di-reset saat pindah halaman/urut/cari [D-265] |
| Aksi massal | `ApplyToSelectedAppointments` (`App\Actions\Appointments`), `SelectedAppointmentsResult` (`App\Support`), enum `SelectedAppointmentOutcome` (`processed`, `skipped`); route `staff.appointments.approve-selected` dan `staff.appointments.no-show-selected` | Dua aksi untuk baris terpilih: "Setujui yang dipilih" (Persetujuan) dan "Tandai tidak hadir" (Antrean). Baris yang bisa diproses dikerjakan, sisanya dilewati dan dilaporkan di toast; dialog konfirmasi dengan "Kembali" (fokus awal) dan tombol aksi; urutan menurut `created_at`, lalu `id` [D-271, D-272] |
| Bilah aksi pilihan | `SelectedAppointmentsBar` (`components/appointments/selected-appointments-bar.tsx`), `ApprovalSelectedActions`, `QueueSelectedActions`, `SelectedAppointmentsDialog` | Bilah di atas tabel, tampil hanya bila ada baris terpilih ("{n} dipilih", region "Aksi untuk baris yang dipilih") [D-271] |
| Nama baris | `getRowLabel` (opsi `useDataTable`) | Teks yang menamai kotak pilih satu baris: "Pilih {nama baris}" (nama pasien di Persetujuan dan Antrean); wajib hanya bila ada kotak pilih (`design/07` §2b) [D-265, D-271] |
| Baris kosong tabel | `TableEmpty` (`components/ui/table.tsx`, props `columnCount`, varian baris `empty`) | Satu baris isi berisi pesan halaman bila tabel tidak punya data; judul kolom tetap tampil; dipakai `DataTable` lewat slot `emptyState` dan tabel `ui/table` lain [D-273] |
| Bingkai tabel | `data-slot="table-frame"` di `Table`; token `--table-border` (`border-table-border`) | Kotak bersudut membulat di sekeliling tabel, sekaligus kontainer gulir; garis antar baris memakai token yang sama, tanpa garis tegak [D-273] |
| Ruang tetap (antrean) | `CALL_NEXT_REASON_SLOT`, `REORDER_START_SLOT` di `pages/staff/queue/show.tsx` | Wadah dengan tinggi minimum untuk blok alasan "Panggil berikutnya" dan tombol "Atur urutan", supaya tabel antrean tidak bergeser saat polling [D-270] |
| Lampiran medis | Spatie `Media`, collection `medical_files` | File JPG/JPEG/PNG/PDF ≤ 10 MB, privat |
| Tindak lanjut / kontrol | `FollowUp` / `follow_ups` | Saran dan tanggal kontrol berikutnya |
| Permintaan perubahan medis | `MedicalChangeRequest` | Usulan edit dari asisten, menunggu keputusan dokter |
| Permintaan delegasi | `MedicalEditDelegationRequest` / `medical_edit_delegation_requests` | Permintaan izin edit dari asisten ke dokter; disetujui apa adanya atau ditolak [D-32] |
| Delegasi | `MedicalEditDelegation` | Izin dokter untuk asisten mengedit field klinis tertentu, dan (bila `can_manage_visibility`) mengatur field yang terlihat pasien [D-25] |
| Persetujuan data | `Consent` / `consents` | Bukti pengguna menyetujui teks versi tertentu |
| Teks persetujuan | `ConsentText` / `consent_texts` | Teks berversi, dikelola Superadmin [PRD Q64] |
| OTP | `OtpChallenge` | Kode pemulihan password via WhatsApp |
| Kode reset (dari klinik) | `ManualPasswordReset` / `manual_password_resets` | Kode 8 karakter sekali pakai, 15 menit, dibuat petugas/Superadmin saat reset password manual dan diserahkan langsung ke pemilik akun [D-24, D-36] |
| Password sementara | `App\Support\TemporaryPassword::VALUE` | `12345678` untuk semua akun yang dibuat petugas/Superadmin; wajib diganti saat login pertama [PRD AUTH-06, D-35, D-36] |
| Permintaan izin tampilan | permintaan delegasi dengan `can_manage_visibility = true` | Asisten meminta izin dokter untuk mengatur apa yang dilihat pasien (termasuk odontogram); tombol "Minta izin ke dokter" di tab Visibilitas [D-36] |
| Superadmin utama | `users.is_primary_superadmin` (boolean) | Akun Superadmin pertama (`app:create-superadmin`) atau Superadmin demo (`DemoDataSeeder`); tidak dapat diubah dari aplikasi dan tidak dapat disentuh akun lain (reset password, ubah role/izin, nonaktif) [D-220 (1), D-221] |
| Admin cabang | role `admin` + baris `admin_branches` | Akun Admin yang memegang satu atau lebih cabang (ditetapkan Superadmin lewat sheet akses `admin/users`); paket izin operasional, halaman cabang/dokter/pengguna/audit log terbatas cabangnya; tanpa akses klinis [D-242, D-244 butir 1–2] |
| Admin tanpa cabang | role `admin` tanpa baris `admin_branches` (bukan `superadmin`/`doctor`/`assistant`) | Ditolak semua kemampuan oleh `Gate::before` (403); hanya halaman profil/ganti password dan halaman keterangan akun [D-244 butir 3, D-247] |
| Dokter murni | `User::isClinicalOnlyDoctor()` | Akun ber-role `doctor` tanpa `assistant`/`admin`/`superadmin`: hanya mengurus tindakan dan RME; tidak mendaftarkan walk-in dan tidak mengubah jadwal janji pasien (403); akun ganda tetap memegang tugas peran lainnya [D-266, D-268] |
| Kemampuan walk-in | `auth.user.can_walk_in` (UserResource), `PatientPolicy::viewWalkIn` | Boolean dari server: dua izin walk-in dan bukan dokter murni; dipakai tombol/tautan walk-in di halaman Pasien (hanya `can_walk_in`); menu "Daftar walk-in" tampil bila `can_walk_in` dan menu kerja harian (peran doctor/assistant/admin + `appointments.manage`, `canDailyWork` di `nav-groups.ts`). Pengecualian dokter murni hanya diputuskan server; React tidak memeriksanya sendiri [D-266, D-268] |
| Lingkup cabang | `User::administersBranch`, `canOperatePractice`, `DoctorBranch::scopeOperableBy` | Batas data/aksi Admin cabang: praktik (dokter × cabang) di cabang miliknya; objek di luar lingkup 404 [D-244 butir 4] |
| Akun di cabangnya | `UserPolicy::inBranchScope`, `ListUsers` | Bagi Admin cabang: dokter dengan pasangan `doctor_branches` aktif atau asisten dengan assignment `Active` di cabang Admin; bukan Admin/Superadmin/pasien/akun sendiri [D-242 butir 3c, MT-T10.4-03] |
| Riwayat perubahan per cabang | tabel `activity_log_branches` | Audit log yang dibatasi catatan berkaitan dengan cabang Admin, hanya jenis operasional P7, tanpa `medical-*` [D-242 butir 3d, D-244 butir 5 + P7]; reset password manual dan akun sementara berobjek pasien kini dipetakan ke cabang pelaku [D-251 butir 6, MT-T11.10-04] |
| Lingkup praktik | `App\Support\Audit\AuditLogViewerScope`, tabel `activity_log_practices` | Batas riwayat perubahan dokter dan asisten: pasangan (dokter, cabang) praktiknya; asisten hanya dokter yang ia bantu dengan assignment Active saat halaman dibuka; ditentukan role, bukan izin langsung; tanpa klausul = nol baris (gagal-tertutup) [D-250, MT-T11.8-01] |
| Riwayat perubahan praktik | halaman `admin/audit-log` untuk dokter/asisten | Audit log yang dibatasi lingkup praktik: dokter melihat catatan operasional praktiknya dan `medical-*` kunjungan yang ia tangani tanpa isi klinis (D-218), asisten hanya operasional dan tidak pernah `medical-*`; akun ganda = gabungan [D-250 butir 1–3] |
| Kalender sesi (asisten) | halaman `staff/assistant-dashboard`, `components/assistant-calendar/*`, `App\Support\AssistantCalendarData`, `User::usesAssistantCalendar()` | Dashboard khusus peran asisten: kolom per dokter, sumbu jam, sesi sebagai blok [D-306, D-307]. Dokter, admin, superadmin, dan akun ganda tetap `staff/dashboard` (`User::usesAssistantCalendar()`: `app/Models/User.php:116`; himpunan status baris kalender = `StaffQueueData::ROW_STATUSES`, kini `public const`, `app/Support/StaffQueueData.php:25`). Bukan "jadwal" (`practice_schedules`) dan bukan "sesi" di halaman `staff/sessions` |
| Blok sesi | `CalendarSession` (`resources/js/types/assistant-calendar.ts`), `--slot-top`/`--slot-height` | Satu `appointment_sessions` yang digambar setinggi `starts_at`–`ends_at` di sumbu jam; berisi kartu pasien menurut `queue_number` [D-306] **[Tampilan v2: "pita sesi", D-318]** |
| Kartu pasien (kalender) | `CalendarAppointment` | Satu pendaftaran berstatus baris antrean di dalam blok sesi; ikon dan warna menurut status, badge teks, chip sumber [D-310 butir 1]. Bukan "kartu sesi" booking (`session-card`) **[v2: "kotak janji temu" satu baris tanpa chip sumber dan No. RM, D-313, D-318]** |
| Pita sesi | `CalendarSession`, komponen pita di `components/assistant-calendar/` | Tampilan v2 blok sesi: **rentang jam sesi di kolom, tanpa permukaan** (tanpa latar/garis/radius sejak D-360; dulu latar `--muted`), satu label kecil "09.30–10.00 · 5/5" di atas kotak pertama; berisi kotak janji temu tanpa gulir [D-313, D-318, D-360, D-362]. Bukan "kartu sesi" booking |
| Kotak janji temu | `CalendarAppointment` (`is_pending: false`) | Satu pendaftaran berantrean sebagai kotak satu baris di pita sesi: ikon status, nomor antrean, nama, titik + teks status; urut `sort_order` [D-313, D-317, D-318]. Menggantikan istilah "kartu pasien (kalender)" |
| Kotak menunggu | `CalendarPendingAppointment` (`is_pending: true`), `CalendarSession.pending_appointments` | Pendaftaran `pending_approval` di pita sesi: kotak putih berbingkai putus-putus, badge "Belum disetujui", tanpa nomor antrean, aksi Setujui/Tolak; tidak bisa di-drag [D-315]. Kode memakai `pending`, UI "menunggu persetujuan". Yang berasal dari permintaan ubah jadwal pasien (`is_reschedule_request`) diberi label "Pindah jadwal" dan panel detailnya menampilkan "Jadwal lama" (`reschedule_from`) [D-323] |
| Tombol teks "+N lainnya" (dulu chip "+N pasien") | `Button` ghost di sesi (`calendar-session-chip-{id}`) | Ringkasan kotak yang tidak muat di sesi ("+3 lainnya"; kolom sempit "+3"; sesi terlalu pendek: "5 pasien"); membuka panel daftar pasien sesi [D-313, D-366] |
| Label kiri sesi | `calendar-session-label-{id}` di sel label (`SessionLabelCell`, `session-label-cell.tsx`; dulu `LabelCell` di `session-block.tsx`, dipecah D-383) | Label "16.00 · 5/5" (jam mulai + kuota) di kiri kotak pertama bila kepala di atas tidak muat, mis. sesi 30 menit (D-372). Sesi di kolom sempit yang kepalanya tidak muat = label di atas + tombol "N pasien" tanpa kotak (`SessionFit.summaryOnly`). |
| Panel daftar pasien sesi | `SessionListPanel` (`panels/session-list-panel.tsx`), entri tumpukan `session-list` (`CalendarSessionListEntry`) | Panel bertumpuk berisi semua kotak satu sesi, walk-in, dan mode "Atur urutan" (drag + naik/turun + alasan) [D-313, D-317 (iv)] |
| Pindahkan (kalender) | `MoveAppointmentDialog` (`panels/move-appointment-dialog.tsx`), `MoveIntent` (`reorder` / `reschedule`) | Memindah kotak: dalam sesi = urut ulang antrean (`queue.reorder`), ke sesi lain = pindah jadwal (`appointments.reschedule`, membuat pendaftaran pengganti); lewat drag atau tombol "Pindahkan…", selalu dengan dialog konfirmasi + alasan [D-316]. Kode: `move`; UI: "Pindahkan" |
| Pengganti menunggu persetujuan | `Appointment::pendingReplacement()` (relasi `HasOne`, `app/Models/Appointment.php:75`) | "Pengganti `pending_approval`": pendaftaran berstatus Menunggu Persetujuan yang dibuat dari permintaan ubah jadwal dan menunjuk pendaftaran asal lewat `rescheduled_from_appointment_id` (= `rescheduledAppointment()` yang berstatus `pending_approval`). Selama ada, pendaftaran asal tidak bisa dipindah lagi (422 pada `status`, teks `appointments.reschedule_pending`, D-131). Satu relasi untuk `RescheduleAppointment`, penanda kalender, dan `actions.reschedule` JSON detail [D-389 RB-W1] |
| Penanda pengganti menunggu | atribut `has_pending_replacement` pada model `Appointment` (`withExists('pendingReplacement as has_pending_replacement')`, `AssistantCalendarData`) | Boolean hasil query pendaftaran kalender yang sama, dibaca `AssistantCalendarResource` untuk `can_reschedule` kotak. **Bukan** key JSON: tidak dikirim ke frontend dan tidak ada di `types/assistant-calendar.ts` [D-316 (3), D-389 RB-W1] |
| Status boleh dipindah petugas | `RescheduleAppointment::STAFF_MOVABLE_STATUSES` (`app/Actions/Appointments/RescheduleAppointment.php:18`) | Konstanta status pendaftaran yang boleh dipindah petugas: Terdaftar (`registered`) dan Terlambat (`late`). Satu sumber untuk `ensureStaffMayMove` (422 bila status lain), `can_reschedule` kotak kalender, dan `actions.reschedule` JSON detail; pola sama `ReorderQueue::REORDERABLE_STATUSES` [D-316 (3), D-389 RB-W1] |
| Syarat menyetujui sesi | `AppointmentSession::isOpenForApproval()` (`app/Models/AppointmentSession.php:56`) | Sesi berstatus Dibuka (`open`) **dan** belum lewat `ends_at` (`ClinicClock::isSessionFinished`). Satu method untuk `ApproveAppointment` (422 pada `appointment_session_id`, teks `appointments.session_closed`, bila tidak terpenuhi), `can_approve` kotak menunggu, dan `actions.approve` JSON detail [D-315, D-389 RB-W1] |
| Sumbu jam / zona sumbu | `calendar.timezone`, `calendar.axis` | Garis waktu vertikal kalender dalam satu zona (zona cabang pertama dalam scope); jam di kartu tetap zona cabangnya [D-311] |
| Tidak tersedia / Cuti | `bg-unavailable` (`--unavailable-pattern`), `CalendarException` | Ruang di luar sesi (bergaris) dan hari dengan `schedule_exceptions` (beserta alasan) [D-310 butir 3]; "istirahat" tidak ada (OQ-66) |
| Garis waktu sekarang | `--now-line` | Garis dan bubble jam di kalender untuk hari ini [D-310 butir 3] |
| Panel bertumpuk | `components/assistant-calendar/panels/*`, `CalendarPanels` (ekspor bernama dari `panels/calendar-panels.tsx`; stub K sudah dihapus 1 Des 2026) | Panel melayang dari kanan yang dapat bertumpuk: detail → wizard → riwayat, atau walk-in; hanya satu panel lama terlihat sebagai "intip" [D-310 butir 8–9] |
| Panel detail | `AppointmentDetailPanel`, `GET staff/calendar/appointments/{appointment}` | Ringkasan pendaftaran, aksi status (dropdown), tombol catatan pemeriksaan (hijau "Edit catatan pemeriksaan ✓" bila sudah ada isi), tombol besar "Selesai" dengan keterangan server `actions.complete_reason`, dan pintu ke kunjungan [D-310 butir 2, 5, 6; D-312 U3] |
| Wizard pemeriksaan | `ExamWizard`, `ExamStepper`, `wizard.mode`, `wizard.direct_fields`, `wizard.request_fields` | Pengisian catatan pemeriksaan 4 langkah di panel; mode `direct` (delegasi: field tercakup disimpan langsung, field lain dikirim sebagai permintaan perubahan sesudahnya [D-312 U2]), `request_change` (tanpa delegasi, catatan ada), `unavailable` (tanpa delegasi dan catatan belum ada) [D-308] |
| Panel riwayat kunjungan | `VisitHistoryPanel`, `GET staff/calendar/appointments/{appointment}/visit-history` | Timeline hingga 10 kunjungan sebelumnya pasien (tanpa `internal_note`) [D-311 (3)] |
| Panel walk-in | `WalkInPanel`; hook pengirim `useWalkInSubmit` (`panels/use-walk-in-submit.ts`) | Pendaftaran walk-in dari ruang kosong blok sesi, memakai form walk-in yang ada [D-309]. Hook menangani `POST staff/walk-in` lewat `postJson`: 201 → `onBooked(booking)`, 422 → galat per field atau `problem` (+ sesi alternatif), 419 → `sessionExpired()`, galat lain → toast `error` tetap; galat dan `problem` direset saat `session` entri berganti |
| Service WhatsApp | folder `whatsapp-service/` | Node.js + Baileys, hanya kirim OTP [D-05] |

## 3. Role (Spatie) [PRD §4.1]

| Label UI | Nama role di kode | Catatan |
|---|---|---|
| Pasien | `patient` | Diberikan otomatis saat registrasi / akun dibuat petugas |
| Asisten | `assistant` | |
| Dokter | `doctor` | |
| Admin | `admin` | Opsional; role dibuat oleh seeder. **[diubah D-242, D-244]:** Admin berbasis cabang — memegang paket 10 izin (§4) yang berlaku hanya untuk cabang yang ditetapkan Superadmin (`admin_branches`); tanpa cabang = ditolak semua; tanpa akses klinis [PRD ACCESS-02, ACCESS-09] |
| Superadmin | `superadmin` | Wajib di-seed |

## 4. Permission (Spatie) [DL-05]

Format: `resource.action`, huruf kecil, kebab-case untuk kata majemuk. Permission **hanya menjawab "boleh melakukan jenis aksi ini?"**; batas dokter/cabang/pasien tetap diperiksa di Policy [PRD §4.2 aturan penerapan].

| Permission | Arti | patient | assistant | doctor | admin | superadmin |
|---|---|:-:|:-:|:-:|:-:|:-:|
| `appointments.book-own` | Mendaftar untuk pasien dalam akun sendiri | ✓ | | | | |
| `appointments.manage` | Membuat pendaftaran untuk pasien lain, menyetujui/menolak, override batal/reschedule | | ✓ | ✓ | ✓ | ✓ |
| `patients.manage` | Cari/buat pasien, akun sementara, anggota keluarga, data identitas, tautkan akun, reset password manual akun pasien [D-24] | | ✓ | ✓ | ✓ | ✓ |
| `patients.move-account` | Pindahkan pasien ke akun lain [PRD Q62] | | ✓ | ✓ | ✓ | ✓ |
| `schedules.manage` | Jadwal rutin, pengecualian, sesi, kuota, durasi, toleransi | | ✓ | ✓ | ✓ | ✓ |
| `queue.manage` | Check-in, panggil, status, reorder, tidak hadir, restore | | ✓ | ✓ | ✓ | ✓ |
| `medical-records.view` | Membaca catatan medis (dalam scope) | | ✓ | ✓ | | |
| `medical-records.edit` | Edit langsung catatan medis & odontogram | | | ✓ | | |
| `medical-records.request-change` | Mengajukan perubahan medis dan permintaan delegasi [D-32] | | ✓ | | | |
| `medical-files.manage` | Upload, atur visibilitas, unduh lampiran | | ✓ | ✓ | | |
| `assistants.manage` | Undang asisten, cabut assignment, kelola delegasi, setujui/tolak permintaan delegasi [D-32] | | | ✓ | | |
| `reports.view` | Melihat dashboard laporan (dalam scope) | | ✓ | ✓ | ✓ | ✓ |
| `reports.export` | Ekspor PDF/CSV/XLSX | | ✓ | ✓ | ✓ | ✓ |
| `users.manage` | [diubah D-242 butir 3c, D-244 butir 2: role `admin` memegangnya, terbatas akun dokter/asisten di cabangnya — reset password dan nonaktif/aktif saja; ubah role/izin, buat akun, dan ganti nomor HP tetap Superadmin] Kelola akun, role, permission, reset password manual, dan nonaktif/aktif akun, sesuai aturan pelaku (Superadmin utama tidak dapat disentuh; pemegang izin langsung non-Superadmin hanya reset dan nonaktif/aktif akun non-Superadmin; ubah role/izin hanya Superadmin) [D-24, D-213, D-220 butir 1, D-221] | | | | ✓ | ✓ |
| `branches.manage` | Kelola klinik & cabang, dokter [diubah D-242 butir 3a–3b: Admin cabang hanya nama/alamat cabangnya dan aktif/nonaktif praktik dokter di cabangnya; buat cabang, zona waktu/status, tambah dokter, status global tetap Superadmin] | | | | ✓ | ✓ |
| `settings.manage` | Pengaturan sistem, kondisi gigi | | | | | ✓ |
| `consent-texts.manage` | Kelola teks persetujuan [PRD OPS-09] | | | | | ✓ |
| `audit-log.view` | Melihat audit log [diubah D-242 butir 3d: Admin cabang hanya catatan cabangnya (jenis P7, tanpa `medical-*`)] [diubah D-250, MT-T11.8-01: role `doctor` dan `assistant` juga memegangnya; lingkup ditentukan **role**, bukan izin: dokter = praktik sendiri + `medical-*` kunjungannya, asisten = operasional praktik dokter yang ia bantu, tanpa `medical-*`] | | ✓ | ✓ | ✓ | ✓ |
| `whatsapp.manage` | Status & re-pairing Baileys [PRD OPS-04] | | | | | ✓ |

Catatan:
- Superadmin **tidak** diberi permission `medical-records.*` secara default [PRD §4.2 "default tidak tanpa dasar akses klinis"].
- Asisten yang punya delegasi aktif boleh edit field tertentu tanpa permission `medical-records.edit`; pemeriksaannya di Policy lewat tabel `medical_edit_delegations` [PRD ACCESS-10].
- Asisten dengan delegasi aktif `can_manage_visibility = true` boleh mengatur field yang terlihat pasien (kecuali `internal_note`) untuk kunjungan dokter pemberi di cabang delegasi; dicek di Policy, bukan permission baru [D-25]. Asisten tanpa izin ini dapat mengajukan permintaan izin ke dokter (permintaan delegasi) [D-36]. Visibilitas lampiran tetap lewat `medical-files.manage`.
- `internal_note` tidak pernah bisa didelegasikan atau diminta dalam **permintaan delegasi** (`allowed_fields`/`requested_fields`) [D-36]. **Keputusan user D-175 (12 Nov 2026):** asisten boleh mengusulkan perubahan `internal_note` **per kunjungan** lewat `MedicalChangeRequest.proposed_values`; baru diterapkan setelah dokter menyetujui. Ini tidak memberi delegasi edit langsung.
- ~~Role `admin` tidak diberi permission bawaan; Superadmin memberinya lewat UI bila diaktifkan [PRD ACCESS-09].~~ **[diganti D-242 butir 2, D-244 butir 2]:** role `admin` mendapat **paket 10 izin** bawaan (kolom `admin` di atas; dipasang bertahap bersama lingkupnya: 7 operasional MT-T10.1-02, `branches.manage` MT-T10.4-01, `audit-log.view` MT-T10.4-04, `users.manage` MT-T10.4-03) yang berlaku hanya untuk cabang Admin; Superadmin tidak lagi memberi izin tambahan satu per satu kepada Admin (izin langsung pada akun `admin` ditolak dan dibersihkan, P8). Izin klinis tidak pernah dipasang ke Admin.

## 5. Enum (PHP backed enum, nilai `string`) [DL-04]

Semua enum ada di `app/Enums/`. Nilai di database = kolom `kolom` pada tabel. Label UI berasal dari method `label()` pada enum agar tidak tersebar di banyak tempat (DRY).

### 5.1 `AppointmentStatus` — `appointments.status` [PRD §7.3, §11.5, DL-30]

Sembilan status, **sama persis** dengan daftar label UI PRD §11.5.

| Nilai | Label UI | Memakai kuota? | Terminal? |
|---|---|:-:|:-:|
| `pending_approval` | Menunggu Persetujuan | ya | tidak |
| `rejected` | Ditolak | tidak | ya |
| `registered` | Terdaftar | ya | tidak |
| `waiting` | Menunggu | ya | tidak |
| `in_service` | Sedang Diperiksa | ya | tidak |
| `completed` | Selesai | ya | ya |
| `late` | Terlambat | ya | tidak |
| `no_show` | Tidak Hadir | ya | tidak (bisa dipulihkan manual) |
| `cancelled` | Dibatalkan | tidak | ya |

- `waiting` = pasien **sudah check-in** dan menunggu dipanggil (waktu check-in di `checked_in_at`). Status `checked_in` terpisah dari PRD §7.3 digabung ke sini, sesuai catatan PRD §7.3 yang menyebut kondisi UI "Check-in/Menunggu" sebagai satu [DL-30].
- Reschedule bukan status: booking lama menjadi `cancelled` dengan `cancellation_reason` "Dipindahkan ke BK-…", booking baru menyimpan `rescheduled_from_appointment_id` — opsi yang diizinkan PRD §7.3 ("`rescheduled` boleh menjadi event historis") [DL-30].
- "Memakai kuota" juga dipakai sebagai definisi **pendaftaran aktif** untuk aturan satu pasien satu sesi [PRD BOOK-03, BR-01]. Satu method: `AppointmentStatus::consumesCapacity(): bool`.
- `no_show` tetap memakai kuota karena aturan pelepasan setelah sesi berjalan belum disepakati [PRD §7.2]. **Jangan** membuka kuota otomatis.
- Transisi yang sah: lihat `03-system-design.md` §5.3 [D-30].
- Bentuk method [D-48]: `allowedTransitions()` (instance) mengembalikan `list<self>` tujuan sah, status akhir `[]`; `ensureCanTransitionTo(self $target)` melempar `ValidationException` key `status` dengan pesan `Status pendaftaran tidak dapat diubah dari "<label asal>" ke "<label tujuan>".`

### 5.2 `AppointmentSource` — `appointments.source`

| Nilai | Label UI | Arti |
|---|---|---|
| `online` | Online | Dibuat pemilik akun lewat portal pasien → status awal `pending_approval` |
| `offline` | Langsung (petugas) | Dibuat petugas → langsung `registered` [PRD Q61] |

**Label pendek [D-312 U3 (4)]:** `AppointmentSource::shortLabel()` (method baru, di samping `label()`, `app/Enums/AppointmentSource.php:19`): `online` → "Online", `offline` → "Langsung". Dipakai hanya chip kartu pasien di kalender asisten (`source_short_label`); label lengkap tetap di panel detail dan layar lain. **[Sejak D-318 label pendek tidak tampil di kotak kalender; tetap dikirim untuk `aria-label` dan panel daftar sesi.]**

### 5.3 `SessionState` — `appointment_sessions.state` [DL-11]

| Nilai | Label UI | Arti |
|---|---|---|
| `open` | Dibuka | Bisa menerima pendaftaran selama kuota ada dan `ends_at` belum lewat |
| `closed` | Ditutup | Ditutup manual petugas; tidak menerima pendaftaran baru |
| `cancelled` | Dibatalkan | Sesi dibatalkan; booking terdampak ditangani eksplisit [PRD SCHED-12] |

"Sesi berjalan" dan "sesi selesai" **tidak** disimpan sebagai state; dihitung dari waktu: berjalan = `starts_at ≤ now < ends_at`, selesai = `now ≥ ends_at`.

### 5.4 Enum lain

| Enum | Kolom | Nilai → Label UI |
|---|---|---|
| `AccountStatus` | `users.account_status` | `active` → Aktif, `inactive` → Nonaktif |
| `Gender` | `patients.gender` | `male` → Laki-laki, `female` → Perempuan |
| `FamilyRelationship` | `patients.relationship_to_account` | `self` → Diri sendiri, `child` → Anak, `spouse` → Pasangan, `parent` → Orang tua, `other` → Lainnya |
| `InviteStatus` | `doctor_assistant_invites.status` | `pending` → Menunggu, `accepted` → Diterima, `expired` → Kedaluwarsa, `revoked` → Dicabut |
| `AssignmentStatus` | `doctor_assistant_assignments.status` | `pending_configuration` → Perlu Konfigurasi, `active` → Aktif, `revoked` → Dicabut |
| `DelegationStatus` | `medical_edit_delegations.status` | `active` → Aktif, `revoked` → Dicabut (kedaluwarsa dihitung dari `valid_until`; label tampilan **Kedaluwarsa** — bukan nilai enum/kolom, hanya status efektif di Resource halaman delegasi [D-170]) |
| `DelegationRequestStatus` | `medical_edit_delegation_requests.status` | `pending` → Menunggu, `approved` → Disetujui, `rejected` → Ditolak [D-32] |
| `ChangeRequestStatus` | `medical_change_requests.status` | `pending` → Menunggu, `approved` → Disetujui, `rejected` → Ditolak, `conflict` → Konflik [PRD §7.4] |
| `FollowUpStatus` | `follow_ups.status` | `scheduled` → Terjadwal, `completed` → Selesai, `cancelled` → Dibatalkan [DL-13] |
| `OtpStatus` | `otp_challenges.status` | `pending` → Menunggu, `verified` → Terverifikasi, `used` → Terpakai, `expired` → Kedaluwarsa, `locked` → Terkunci |
| `WhatsappConnectionState` | respons `GET /internal/health` (tidak disimpan di database) | `connected` → Terhubung, `disconnected` → Terputus, `needs_pairing` → Perlu pairing [D-36] |
| Ringkasan status WhatsApp (`summary.status` di props `admin/whatsapp`; bukan enum database) | dihitung server dari `WhatsappConnectionState` + keterjangkauan layanan | `healthy` → Sehat (layanan terjangkau **dan** Terhubung); `problem` → Bermasalah dengan alasan `disconnected` → Terputus, `needs_pairing` → Perlu pairing, `unreachable` → Layanan tidak dapat dihubungi. Nomor pengirim tidak diketahui dan kegagalan OTP **tidak** mengubah status [D-241 butir 2–3, D-246 butir 2, MT-T11.2-02] |
| `WhatsappDeliveryState` | `whatsapp_delivery_attempts.delivery_state` | `queued` → Dalam antrean, `attempted` → Sedang dikirim, `accepted_by_client` → Diterima layanan WhatsApp, `failed` → Gagal, `connection_disconnected` → WhatsApp terputus [PRD §8.4, D-20]. **Jangan** memakai label "Terkirim"/"Sampai": sistem tidak punya bukti pesan sampai ke penerima [07-security §3] |
| `AppointmentEventType` | `appointment_events.event_type` | `status_changed` → Status berubah, `reordered` → Urutan diubah [DL-09] |
| `ConsentType` | `consent_texts.consent_type` (tabel `consents` tidak punya kolom ini; versi & jenis diikat lewat FK `consent_text_id`, `05-backend-schema.md` §4.9) [D-30] | `privacy_notice` → Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi |
| `ToothSurface` | `odontogram_entries.surface` | lihat §6.1 |
| `AdditionalToothSurface` | `odontogram_entries.surface` (kolom yang sama, cast `ToothSurfaceCast`) | lihat §6.1a [D-253] |
| `PeriodontalSite` | `periodontal_measurements.site` | lihat §6.4 [D-253] |
| `Dentition` | `patient_dentition_preferences.dentition` | `permanent` → Permanen, `primary` → Susu, `mixed` → Campuran (§6.5) [D-253] |
| `SelectedAppointmentOutcome` | hasil per baris aksi massal (tidak disimpan di database) | `processed`, `skipped`; enum ini tidak punya `label()` [D-271] |
| `SystemSettingKey` | `system_settings.key` | `default_session_capacity`; enum ini tidak punya `label()` |
| `MedicalRecordField` | `medical_record_visibilities.field_key`, `medical_edit_delegations.allowed_fields`, `medical_edit_delegation_requests.requested_fields` (dua kolom terakhir tanpa `internal_note` [D-36]) | lihat §7 |

## 6. Odontogram [PRD §6.6A]

### 6.1 Permukaan gigi — enum `ToothSurface`

| Nilai | Label UI |
|---|---|
| `mesial` | Mesial |
| `distal` | Distal |
| `occlusal` | Oklusal/Insisal |
| `buccal` | Bukal/Labial |
| `lingual` | Lingual/Palatal |

`surface = null` berarti kondisi berlaku untuk **seluruh gigi** (mis. Gigi hilang).

### 6.1a Permukaan tambahan — enum `AdditionalToothSurface` [D-253]

`ToothSurface` tidak berubah. Lima nilai berikut disimpan di kolom `odontogram_entries.surface` yang sama dan diterima oleh validasi simpan odontogram dan pengajuan perubahan (`App\Support\OdontogramEntries`); label dari method `label()`.

| Nilai | Label UI | Berlaku untuk |
|---|---|---|
| `root` | Akar | semua gigi |
| `cervical_buccal` | Servikal bukal/labial | semua gigi |
| `cervical_lingual` | Servikal lingual/palatal | semua gigi |
| `class_four_mesial` | Kelas 4 mesial | gigi depan saja (`FdiTooth::isAnterior`) |
| `class_four_distal` | Kelas 4 distal | gigi depan saja |

Pada gigi belakang, kelas 4 ditolak 422 (pesan `odontogram_surface_not_applicable`). Props `odontogram_detail.additional_surfaces` memuat nilai, label, dan penanda `anterior_only`.

### 6.2 Kondisi gigi — seed tabel `tooth_conditions` [PRD Q63]

Daftar ini data (bukan enum) karena dapat diubah lewat pengaturan tanpa mengubah kode [PRD ODONTO-02]. Kolom `code` dipakai stabil di kode/test; `label` boleh diubah.

| `code` | `label` | Singkatan [D-180] |
|---|---|---|
| `healthy` | Sehat/normal | SOU |
| `caries` | Karies (berlubang) | CAR |
| `filling` | Tambalan | TMB |
| `temporary_filling` | Tambalan sementara | TMS |
| `root_remnant` | Sisa akar | RRX |
| `missing` | Gigi hilang | MIS |
| `extracted` | Dicabut (pada kunjungan ini) | CBT |
| `crown` | Mahkota/crown | MKT |
| `bridge` | Jembatan/bridge | JBT |
| `root_canal_treatment` | Perawatan saluran akar | PSA |
| `denture` | Gigi tiruan | GTR |
| `implant` | Implan | IMP |
| `unerupted_impacted` | Belum erupsi/impaksi | UNE |
| `mobile` | Goyang | GYG |
| `fracture` | Fraktur | FRK |

Simbol dan warna diisi **klinik lewat halaman pengaturan** [D-12] → kolom `symbol` dan `color` nullable. Selama kosong, UI menampilkan label teks kondisi. Jangan mengarang simbol/warna di kode atau seeder.

**Singkatan [keputusan user D-180, 12 Nov 2026]:** dipakai di grafik odontogram selama `symbol` klinik kosong (`symbol` terisi menang). Saat kursor diarahkan (hover) **atau** fokus keyboard pada gigi, tampil label lengkap tanpa singkatan; `aria-label` tombol gigi selalu memuat label lengkap; legenda "Keterangan" di bawah grafik memuat singkatan + label. Singkatan bukan data (tidak disimpan di tabel), satu sumber di `resources/js/components/odontogram/odontogram-options.ts`. `code` baru tanpa singkatan, atau kondisi tidak tersedia, memakai tiga huruf awal label (kapital). **Warna (`color`) [D-220 (7), D-228, D-263]:** dipakai sebagai satu titik warna di dalam chip singkatan pada tombol gigi di grafik (warna kondisi yang singkatannya tampil pertama; menggantikan garis 4px di tepi bawah tombol, bentuk lama D-220 (7)) dan kotak warna di legenda; hanya `#RRGGBB` yang sah; `color` kosong/tidak sah atau kondisi tidak tersedia → tanpa penanda; penanda `aria-hidden`, singkatan tetap penanda utama. D-263 adalah keputusan orchestrator berdasar D-252 (user dapat mengubah).

### 6.3 Nomor gigi FDI [PRD ODONTO-01]

- Permanen (32): 11–18, 21–28, 31–38, 41–48.
- Susu (20): 51–55, 61–65, 71–75, 81–85.
- Disimpan di `odontogram_entries.tooth_number` sebagai `unsigned tinyint`. Daftar nomor valid disimpan sebagai konstanta di satu tempat: `App\Support\FdiTooth` (method `permanentNumbers()`, `primaryNumbers()`, `isValid(int $number)`; juga `numbers()` = permanen + susu, dan `isAnterior(int $number)` = gigi depan, posisi 1–3 dalam kuadran).

### 6.4 Data periodontal — enum `PeriodontalSite` [D-253]

Pemeriksaan periodontal mencatat **enam situs probing** per gigi: tiga di sisi bukal dan tiga di sisi dalam (palatal pada rahang atas, lingual pada rahang bawah). Nilai disimpan di `periodontal_measurements.site`; label dari `PeriodontalSite::label(bool $upperJaw)`.

| Nilai | Label UI (rahang atas / rahang bawah) |
|---|---|
| `disto_buccal` | Distobukal |
| `mid_buccal` | Bukal |
| `mesio_buccal` | Mesiobukal |
| `disto_lingual` | Distopalatal / Distolingual |
| `mid_lingual` | Palatal / Lingual |
| `mesio_lingual` | Mesiopalatal / Mesiolingual |

| Istilah | Nama di kode | Arti |
|---|---|---|
| Situs (probing) | `PeriodontalSite` | Posisi distal, tengah, atau mesial di sisi bukal atau sisi dalam gigi |
| Kedalaman poket | `probing_depth_mm` | Ukuran sonde per situs dalam mm, 0–12; nilai tersimpan 13 berarti pilihan ">12 mm" (`PeriodontalMeasurements::PROBING_DEPTH_OVER`); `null` = belum diukur |
| Resesi | `recession_mm` | Ukuran bertanda per situs, −5..12 mm; `null` = belum diukur. Positif = tepi gusi bergeser ke arah akar dari batas email–sementum; negatif = tepi gusi di sisi mahkota dari batas itu (definisi dari catatan jalur B) **[VERIFIKASI klinik: kalimat definisi klinis ini belum ditinjau dokter klinik]** |
| Perdarahan, Plak, Pus, Karang gigi | `bleeding`, `plaque`, `pus`, `tartar` | Penanda ya/tidak per situs; label UI "Perdarahan", "Plak", "Pus", "Karang gigi" (`periodontal-data.ts`) |
| Batas gusi (garis merah) | `detailGumPath` | Tepi gusi pada layar detail gigi; bergeser bila ada resesi |
| Dasar poket (garis biru) dan area biru "Kedalaman poket" | `detailBonePath` | Batas gusi ditambah kedalaman poket; baru tampil setelah gigi punya data periodontal |
| Ukuran aktif | `PeriodontalMeasurement::active()` | Baris dengan `superseded_at` kosong; hanya ini yang dibaca dan dikirim ke UI |

### 6.5 Jenis gigi — enum `Dentition` [D-253, D-258]

| Nilai | Label UI | Saran otomatis dari umur saat kunjungan (`DentitionSuggestion`) |
|---|---|---|
| `primary` | Susu | di bawah 6 tahun |
| `mixed` | Campuran | 6 sampai 12 tahun |
| `permanent` | Permanen | 13 tahun ke atas |

- Pilihan manual dokter disimpan per pasien (`patient_dentition_preferences`); `null` = kembali ke otomatis. Tanggal lahir kosong = tidak ada saran.
- UI menentukan jenis awal grafik: pilihan manual menang; selain itu saran umur digabung dengan gigi yang sudah tercatat sehingga tidak ada gigi tercatat yang tersembunyi; tanpa keduanya Permanen (`resolveDentition` di `dentition.ts`). Kepala grafik menulis dasarnya ("dipilih manual", "otomatis dari umur N tahun").
- Nama pilihan di UI: pil "Jenis gigi" dengan Permanen/Susu/Campuran (`ODONTOGRAM_MODES` di `odontogram-options.ts`); tombol "Kembali otomatis" menyimpan `null`.

### 6.6 Istilah tampilan odontogram [D-252, D-253]

| Istilah | Nama di kode | Arti |
|---|---|---|
| Tampak bukal / oklusal / lingual | `ToothView` (`buccal`, `occlusal`, `lingual`) | Tiga sudut pandang gigi pada layar detail; nama tampak mengikuti jenis gigi: gigi depan "Labial", "Insisal"; gigi belakang "Bukal", "Oklusal"; sisi dalam "Palatal" (rahang atas) atau "Lingual" (rahang bawah) (`viewCaption` di `tooth-detail-views.ts`) |
| Layar detail gigi | komponen `ToothDetail` | Layar yang terbuka saat gigi dipilih di grafik: tiga tampak, skala mm, panel kanan bertingkat (kategori → kondisi → permukaan → Terapkan) dan legenda garis; menggantikan dialog kondisi gigi lama |
| Panel probing / Pemeriksaan periodontal | `PeriodontalProbingPanel` | Panel pengisian enam situs: tab "Kedalaman poket" dan "Resesi", grid angka, penanda Perdarahan/Plak/Pus/Karang gigi, tombol gigi sebelumnya/berikutnya |
| Grafik rahang (kolom gigi, slot chip, baris titik) | `OdontogramArch`, `arch-layout.ts` | Kolom gigi = satu gigi beserta bantalannya; slot chip = ruang chip singkatan kondisi di sisi akar (`CHIP_SLOT_PX`); baris titik = tiga baris titik Plak, Perdarahan, Pus × [distal, tengah, mesial] di bawah gigi |
| Penanda warna kondisi | `tooth-condition-marker` | Titik warna di dalam chip singkatan (§6.2) |

## 7. Field catatan medis — enum `MedicalRecordField`

| Nilai (`field_key`) | Label UI | Default terlihat pasien | Sumber default |
|---|---|:-:|---|
| `complaint` | Keluhan | tidak | prinsip "data sensitif tertutup default" [PRD §1.1] — tidak disebut di tabel Q34 |
| `findings` | Hasil pemeriksaan | tidak | idem |
| `diagnosis` | Diagnosis | tidak | [PRD Q34] |
| `treatment` | Tindakan | tidak | prinsip tertutup default [PRD §1.1] |
| `medication` | Obat/resep | tidak | idem |
| `summary` | Ringkasan pemeriksaan | **ya** | [PRD Q34] |
| `recommendation` | Rekomendasi perawatan | **ya** | [PRD Q34] |
| `odontogram` | Odontogram | tidak (dokter atau asisten berizin dapat menampilkannya [PRD ODONTO-07, D-25, D-36]) | [PRD Q61] |
| `internal_note` | Catatan internal | **tidak pernah** (tidak bisa diubah) | [PRD MED-09] |

Tanggal pemeriksaan, nama dokter, dan jadwal kontrol (`follow_ups`) selalu terlihat [PRD Q34]. Lampiran: per file, default tersembunyi [PRD FILE-05].

`internal_note` tetap tidak pernah dikirim kepada pasien atau didelegasikan [D-36]. Asisten dalam scope boleh membacanya [D-167] dan **mengusulkan perubahan per kunjungan** melalui `MedicalChangeRequest`, dengan persetujuan dokter sebelum berlaku [keputusan user D-175].

## 8. Format nomor

| Nomor | Format | Contoh | Aturan |
|---|---|---|---|
| No. RM | `RM-YYYY-NNNNN` | `RM-2026-00001` | Unik seluruh klinik, tidak berubah; urut bertambah digit bila > 99.999 [PRD §6.6B] |
| Referensi pendaftaran | `BK-YYYYMMDD-NNNN` | `BK-20261120-0003` | `YYYYMMDD` = tanggal sesi (zona cabang); urut per tanggal; bertambah digit bila > 9.999 [PRD §6.6B] |
| Nomor antrean | bilangan bulat | `3` | Per sesi, mulai 1, urutan persetujuan [PRD Q61] |
| Nomor HP tersimpan (database, props, kontrak server) | `62` + digit | `6281234567890` | Hasil normalisasi [DL-14]; apa pun yang diketik pengguna (`08…`, `8…`, `62…`, `+62…`, dengan atau tanpa spasi/tanda hubung) menjadi bentuk ini lewat satu-satunya penormal `App\Support\PhoneNumber::normalize` [D-282 butir 1] |
| Nomor HP tampil (semua layar) | `0` + digit, dikelompokkan 4-4-sisa | `0812 3456 7890` | Hanya lewat `formatPhone` (`resources/js/lib/format-phone.ts`); menggantikan "tampil apa adanya" [D-282 butir 2]. Nomor tersamar OTP (`PhoneNumber::mask`) tidak berubah: `0812••••7890` |
| Nomor pengirim WhatsApp (nomor klinik sendiri, `account.phone` di `/internal/health` dan props `admin/whatsapp`) | tersimpan/props `62` + digit; tampil `0812 3456 7890` | `6281234567890` → `0812 3456 7890` | Kontrak server sama dengan nomor tersimpan, tanpa `+`, sufiks perangkat, atau domain; kartu `admin/whatsapp` menampilkannya lewat `formatPhone` [D-282 butir 2]; `null` ("tidak diketahui") bila WhatsApp hanya memberi LID; tampil **penuh** hanya untuk pemegang `whatsapp.manage` [D-241 butir 2, MT-T11.2-01/02] |

Tahun No. RM mengikuti jam klinik WIB (`config('clinic.timezone') = 'Asia/Jakarta'`); pergantian tahun terjadi pada 31 Desember pukul 17.00 UTC [D-56].

## 9. Label UI status antrean yang wajib konsisten [PRD §11.5]

Menunggu Persetujuan · Ditolak · Terdaftar · Menunggu · Sedang Diperiksa · Selesai · Terlambat · Tidak Hadir · Dibatalkan

Status selalu ditampilkan sebagai **teks** (boleh ditambah warna), bukan warna saja.

## 10. Istilah menu navigasi [D-259, D-262, D-264]

Nama di kode ada di `resources/js/components/{nav-main.tsx,nav-groups.ts,nav-items.ts,ui/sidebar.tsx}` dan `layouts/**`; aturan perilaku: `design/03` §2.1.

| Istilah | Nama di kode | Arti |
|---|---|---|
| Menu bersarang | `NavParent` (`children`), `nest()` di `nav-groups.ts` | Item menu yang memuat anak; anak tampil saat induk terbuka |
| Induk menu | `NavParent`, `NavParentItem` | Item tingkat atas yang punya anak: tautan ke halamannya (tombol pembuka bila halamannya tidak boleh dibuka) + tombol chevron |
| Anak menu | `NavLeaf` di `children`, `NavChildItem`, `SidebarMenuSub*` | Item di bawah induk; izin anak dievaluasi terpisah dari induk |
| Item tingkat atas | `NavEntry` (`NavLeaf` atau `NavParent`) | Item langsung di grup, anak tidak dihitung; dasar aturan judul grup |
| Grup menu / judul grup | `NavGroup` (`label`), `SidebarGroupLabel` | Hari ini, Pasien, Praktik, Dokter, Administrasi; judul tampil hanya bila grup punya ≥ 2 item tingkat atas, selain itu daftar berlabel `aria-label` nama grup |
| Tombol pembuka submenu | `SidebarMenuAction`, `data-test="<testId-induk>-toggle"` | Tombol chevron di kanan baris induk, `aria-expanded` |
| Badge hitungan | `badge` pada `NavLeaf`, `NavBadge`, `SidebarMenuBadge`, `data-test="<testId>-badge"` | Angka antrean pekerjaan di item (Persetujuan, Permintaan perubahan, Delegasi) |
| Badge gabungan | jumlah `badge` anak pada `NavParentItem` | Angka di induk saat induk tertutup = jumlah badge anaknya; saat terbuka angka ada di anak |
| Rail | `collapsible="icon"`, `SIDEBAR_WIDTH_ICON` | Sidebar diciutkan 72px, hanya ikon bulat; anak dan badge tersembunyi |
| Sheet menu | `Sidebar` saat `isMobile` (`Sheet`, judul "Menu") | Sidebar di <1024px: panel dari kiri, dibuka tombol "Buka menu" |
| Menu avatar | `UserMenuContent` (`showSettings`) | Menu pil pengguna di top bar: nama, Pengaturan akun, Keluar; kerangka pasien ponsel dan onboarding menyembunyikan "Pengaturan akun" |
| Bottom nav pasien | `PatientBottomNav` (`data-test="patient-bottom-nav"`) | Lima tujuan di dasar layar pasien <1024px: Beranda, Daftar, Keluarga, Riwayat, Akun |
| Lembar konten | `data-test="content-sheet"`, `rounded-sheet`, `shadow-sheet` | Lembar putih berisi halaman di kerangka aplikasi dan pasien |

## 11. Istilah halaman detail pasien (petugas) [D-340, D-341]

Nama di kode ada di `resources/js/components/patients/`; aturan tampilan: `design/03` §7a, `design/04` §3.1.

| Istilah | Nama di kode | Arti |
|---|---|---|
| Panel profil | `PatientProfilePanel` (`data-test="patient-profile-panel"`) | Kolom kiri `staff/patients/show`: satu `Card` berisi profil, aksi, menu bagian, dan blok identitas |
| Menu bagian | `PatientTabs` (`data-test="patient-tabs"`, `aria-label` "Bagian pasien") | Daftar tegak Ringkasan · Kunjungan · Lampiran · Kontrol di panel profil (baris geser di <1024px); dulu tab pill |
| Daftar label–nilai | `PatientInfoList` (`patient-info-identity`, `patient-info-contact`) | Blok "Identitas" (NIK, Tanggal lahir, Jenis kelamin) dan "Kontak & akun" (Nomor HP, Alamat, Akun keluarga) di panel; tidak bisa dilipat; menggantikan kartu info identitas |
| Ringkasan | `PatientSummary` (`patient-upcoming`, `patient-recent-visits`) | Isi tab Ringkasan: kartu "Pendaftaran mendatang" dan "Kunjungan terakhir" |
| Pendaftaran mendatang | `Appointment::scopeUpcoming`, `AppointmentStatus::upcomingValues()` | Pendaftaran berstatus belum final (Menunggu Persetujuan, Terdaftar, Menunggu, Sedang Diperiksa, Terlambat) dengan sesi hari ini atau sesudahnya menurut zona cabang |
| Sesi sejak awal hari ini (zona cabang) | `AppointmentSession::scopeStartingToday` dan `scopeStartingFromToday`; pembantu privat `whereStartsInBranchToday` (`app/Models/AppointmentSession.php:90-128`) | Satu aturan "awal hari per zona cabang sesi" (tiap sesi memakai zona cabangnya, bukan zona klinik atau UTC). `scopeStartingFromToday`: sesi yang mulai hari ini atau sesudahnya, tanpa batas atas (`Appointment::scopeUpcoming`, profil pasien, D-341). `scopeStartingToday`: pasangannya dengan batas atas, hanya yang mulai hari ini (sebelum awal hari berikutnya); dipakai `Appointment::scopePrioritySessions` dan `StaffQueueData::optionSessions` bersama klausa "sedang berjalan" [D-384] |

