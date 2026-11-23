# M13 — Fase 4: Data Table TanStack untuk delapan daftar + cabut walk-in dari dokter (microtask)

Sumber: perintah user 23 Nov 2026 dan keputusan **D-265** (Data Table TanStack), **D-266** (dokter tidak walk-in/ubah jadwal), **D-267** (izin ubah test). Aturan umum dan format: [`README.md`](README.md). Cara kerja paralel mengikuti **D-243** (branch jalur dari `staging`, branch microtask dari branch jalur, hanya orchestrator menggabungkan ke `staging`). Rencana: `~/.claude/plans/indexed-growing-dusk.md` (tidak ter-track).

## Catatan milestone

- M13 hanya berisi pekerjaan yang diperintahkan user 23 Nov 2026. Tidak ada fitur di luar D-265..D-267. **Tidak dikerjakan (dicatat usulan):** migrasi tabel di luar delapan halaman (OQ-48a), aksi massal untuk pilih baris (OQ-48b), perluasan prinsip "dokter hanya tindakan dan RME" ke tugas operasional lain (OQ-49).
- **Paket baru yang disetujui user: `@tanstack/react-table` (9.x), hanya ditambahkan oleh jalur A.** Tidak ada paket lain.
- API TanStack **v9** berbeda dari v8 yang umum (`tableFeatures`, `useTable`, `table.FlexRender`, `createColumnHelper<Features, Row>`). Worker membaca docs resmi (`https://tanstack.com/table/latest` dan `https://ui.shadcn.com/docs/components/base/data-table`) **dan** tipe di `node_modules/@tanstack/react-table`; dilarang menulis API dari ingatan v8.
- Standar kode (user, 22 Nov 2026) berlaku penuh: KISS, YAGNI, DRY, tanpa hardcode, tanpa kode mati/spageti, komponen ≤ ±80 baris, nama dari glosarium, `06-code-style.md` §F3.
- Walk-in: dokter tidak lagi bisa; asisten dokter, admin klinik, dan pasien (booking mandiri) tidak berubah; Superadmin tidak berubah (aturan lama). Izin `appointments.manage` dan `patients.manage` dokter **tidak dicabut**.

## Eksekusi paralel — jalur M13 [D-243]

Folder jalur memakai ulang worktree M12 yang sudah punya `.env`, database, dan port. **Branch jalur baru dibuat dari `staging`** (`git switch -c <branch jalur> staging`); branch `feature-m12x` lama dibiarkan.

| Jalur | Tiket | Branch jalur (baru) | Folder / DB (`_testing` ikut) | Port app / Vite | Wave |
|---|---|---|---|---|---|
| A Fondasi DataTable | T13.1 | `feature/m13-a` | `feature-m12a` / `toothfairy_poli_gigi_wt_m12a` | 8020 / 5190 | 1 |
| B Cabut walk-in dokter | T13.2 | `feature/m13-b` | `feature-m12b` / `…_wt_m12b` | 8021 / 5191 | 1 |
| C Antrean + persetujuan | T13.3 | `feature/m13-c` | `feature-m12d` / `…_wt_m12d` | 8022 / 5192 | 2 |
| D Pasien + permintaan perubahan | T13.4 | `feature/m13-d` | `feature-m12e1` / `…_wt_m12e1` | 8023 / 5193 | 2 |
| E Sesi + asisten + delegasi | T13.5 | `feature/m13-e` | `feature-m12e2` / `…_wt_m12e2` | 8024 / 5194 | 2 |
| F Audit log | T13.6 | `feature/m13-f` | `feature-m12f1` / `…_wt_m12f1` | 8025 / 5195 | 2 |
| G Integrasi test bersama + dokumen | T13.7 | `feature/m13-g` | `feature-m12g` / `…_wt_m12g` | 8029 / 5199 | 3 |

- **Satu worker aktif per worktree.** Wave 2 dimulai setelah A dan B di `staging`; Wave 3 setelah C–F di `staging`.
- Branch microtask dari branch jalur, nama `06-code-style.md` §F5 (`<tipe>/t13-N-NN-ringkasan`), merge `--no-ff` ke branch jalur. Awal microtask: `git merge --no-ff staging` bila `staging` punya commit baru (tanpa rebase; konflik → tanya).
- Persiapan jalur: `handoff/spec-m13/01-persiapan-jalur.md` (git status bersih, `git switch -c`, `composer install`, `npm ci`, `migrate:fresh --seed`, `npm run build`, `phpunit.lane.xml` dari `phpunit.xml` lewat `sed`, uji konfigurasi).
- Perintah test jalur: `sed 's/toothfairy_poli_gigi_testing"/toothfairy_poli_gigi_wt_<jalur>_testing"/g' phpunit.xml > phpunit.lane.xml` lalu `php artisan test -c phpunit.lane.xml <berkas>`; Vitest `npx vitest run <berkas>`. F2 penuh bergiliran dengan kunci `until mkdir /tmp/toothfairy-f2.lock 2>/dev/null; do sleep 20; done` … `rmdir`; `check` dibatasi `npx vp check resources vite.config.ts whatsapp-service/src`; PHPStan `--memory-limit=1G`; Pest paralel lalu Concurrency serial terpisah [D-110].
- Dokumen: `10-decision-log.md`, `09-implementation-plan.md`, `microtask/README.md` hanya orchestrator. Dokumen lain hanya diubah jalur yang **memilikinya** (tabel di bawah); kebutuhan perubahan lainnya dicatat di `jalur/m13-<jalur>-catatan.md` dan dituangkan jalur G.

## Kepemilikan berkas (satu pemilik per berkas)

Berkas di luar daftar jalurnya: **berhenti dan tanya orchestrator**. Test baru sebaiknya berkas baru.

| Jalur | Memiliki |
|---|---|
| **A** | `package.json`, `package-lock.json`; **berkas baru** `resources/js/components/data-table/**` + test; **berkas baru** `app/Support/ListSort.php`, `app/Http/Requests/Concerns/` (trait aturan `sort`/`direction`) + test Pest; `jalur/m13-a-catatan.md`; dokumen: `02-trd.md` §2, `design/04-components.md` §tabel, `06-code-style.md` (bagian tabel/pengurutan), `08-testing.md` (MT baru), `11-glossary.md`. Tidak mengubah halaman mana pun |
| **B** | `app/Policies/PatientPolicy.php`; kebijakan ubah jadwal (`rescheduleForStaff`, lokasi ditentukan worker setelah membaca kode); `app/Http/Requests/Staff/{WalkInCreateRequest,SearchWalkInPatientsRequest,SearchWalkInAccountsRequest,StoreWalkInAppointmentRequest}.php`; `Staff/{WalkInController,AppointmentRescheduleController}.php`; resource/props kemampuan baru bila perlu; `resources/js/components/{nav-groups.ts,nav-items.ts}` + test sidebar; tombol/tautan walk-in saja: `pages/staff/patients/{index,show}.tsx`, `components/patients/patient-list.tsx`, `components/appointments/staff-appointment-actions.tsx` (+ test sebelahnya); test: `WalkInTest`, `CreateWalkInAppointmentTest` (hanya bila terdampak), `RescheduleAppointmentTest`, `StaffWalkInCreateTest`, `StaffPatientShowTest`, `StaffPatientIndexTest`, `StaffAppointmentShowTest`, `AdminBranchWorkAreasFlowTest` (hanya bila terdampak), `app-sidebar.test.tsx`, `app-sidebar-nested.test.tsx`, `staff/patients/index.test.tsx` (blok walk-in); `jalur/m13-b-catatan.md`; dokumen: `01-prd.md` §5.2 dan Q60 (teks persis ditetapkan D-266), `design/03-layout-navigation.md`, `design/06-screens.md`, `03-system-design.md` (kontrak walk-in), `07-security.md`, `08-testing.md` (MT baru) |
| **C** | `pages/staff/queue/**`, `components/queue/**`; `pages/staff/approvals/**`, `components/appointments/{approval-*,reject-dialog}.*`; `Staff/{QueueController,AppointmentApprovalController}.php`, `Requests/…/{QueueShowRequest,AppointmentApprovalIndexRequest}.php`, `app/Support/StaffQueueData.php`; test halaman/komponen/Feature/Browser milik halaman itu; `jalur/m13-c-catatan.md` |
| **D** | `pages/staff/patients/index.tsx`, `components/patients/{patient-list,patient-table}.*` (bukan `patient-tab-content`); `Staff/PatientController::index`, `SearchStaffPatientsRequest`, `StaffPatientListResource`; `pages/staff/change-requests/**`, `components/change-requests/**`; `Staff/MedicalChangeRequestController`, `MedicalChangeRequestIndexRequest`; test milik halaman itu; `jalur/m13-d-catatan.md` |
| **E** | `pages/staff/sessions/**`, `components/sessions/**`, `Staff/SessionController`, `SessionIndexRequest`; `pages/staff/assistants/**`, `components/assistants/**`, `Staff/AssistantInviteController`; `pages/staff/delegations/**`, `components/delegations/**`, `Staff/DelegationController`; test milik halaman itu; `jalur/m13-e-catatan.md` |
| **F** | `pages/admin/audit-log.tsx`, `components/admin/audit-log-*`; `Admin/AuditLogController`, `Requests/Admin/IndexAuditLogRequest`, `app/Actions/Admin/ListAuditLogs.php` (+ resource bila perlu); test milik halaman itu (izin D-267 c); `jalur/m13-f-catatan.md` |
| **G** | test bersama `tests/Browser/{StaffOperationalListsTest,ResponsiveLayoutTest,ControlSizeCleanupTest,TouchTargetSizeTest}.php`, `resources/js/lib/kit-adoption-*.test.tsx` (jalur C–F boleh mengubah **hanya kasus/method halaman sendiri** pada berkas ini agar `staging` tidak merah, dicatat lama → baru + D-267 b; sisanya G); penghapusan kode lama yang tak terpakai (bukti `rg`); seluruh dokumen bersama (`03`, `04`, `05`, `07`, `08`, `11`, `design/*`, `DESIGN.md`, `README.md`) sesuai kebutuhan di catatan jalur A–F |

## Dasar temuan (penelusuran 23 Nov 2026, kode `staging` `0500de4`)

- `@tanstack/react-table` belum ada; tidak ada kolom yang bisa diurutkan di halaman mana pun; `ui/table.tsx` (114 baris) tanpa state, varian responsif grid di ponsel; `ui/pagination.tsx` (tautan Inertia, tanpa nomor halaman); `search-field.tsx` memakai `router.get`.
- Delapan halaman: queue tanpa paginasi/cari (polling 2 dtk, panel Atur urutan); approvals dua tabel dalam satu paginator (`is_priority` dulu); patients tunggal (`SearchStaffPatientsRequest` 150 karakter); change-requests + tab status (tautan); sessions + filter; assistants dua paginator (`assistants_page`, `invites_page`); delegations empat daftar (`delegations_page`, `requests_page`, `my_delegations_page`, `my_requests_page`); audit-log memakai bentuk data sendiri (`logs`, `pagination`, `links`) dan tidak memakai `SearchField`.
- Walk-in: dokter lolos karena `RoleAndPermissionSeeder.php:22-23`; `PatientPolicy::viewWalkIn` (`:17-20`) hanya mengecek izin; menu `nav-groups.ts:96-110`; tombol di `patients/index.tsx:30-53`, `show.tsx:80-82,199-205`, `patient-list.tsx:26-33`; tautan Ubah jadwal `staff-appointment-actions.tsx:72` → `walk-in.create` dengan `reschedule_appointment_id`; superadmin: backend boleh, menu tidak tampil.

## Microtask

### MT-T13.1-01 — Paket dan test merah DataTable (jalur A)
- **Tiket induk:** T13.1. **Requirement / TC:** D-265; `design/04`.
- **Baca dulu:** spec jalur; docs TanStack v9 dan shadcn data-table (URL di atas); tipe `@tanstack/react-table` setelah dipasang; `ui/table.tsx`, `ui/pagination.tsx`, `search-field.tsx`, `expandable-text.tsx`, `paginated.ts`, `list-search.ts`; `app/Support/ListPagination.php`, `ListSearch.php`, `Http/Requests/SearchListRequest.php`.
- **Pekerjaan:** (1) `npm install @tanstack/react-table` (hanya paket ini); (2) tulis test merah Vitest untuk perilaku yang dijanjikan D-265 (urut: klik judul mengubah query `sort`/`direction`; cari; paginasi; pilih baris; `getRowId`; kunci query per daftar; baris kosong; `data-test`); (3) test merah Pest `ListSort` (whitelist; kolom di luar daftar ditolak; arah tidak valid; urutan bawaan tetap kunci terakhir).
- **File boleh diubah/dibuat:** milik A. **Bukti selesai:** keluaran merah. **Blokir:** API v9 tidak jelas → `ask`.

### MT-T13.1-02 — Komponen DataTable (jalur A)
- **Pekerjaan:** `components/data-table/*`: hook `use-data-table` (server-driven), `data-table`, toolbar cari, header kolom dapat diurutkan (`aria-sort`, tombol), pagination (membungkus `ui/pagination`), kolom pilih baris (`ui/checkbox`, "n dari m dipilih"), `meta` kolom untuk penempatan sel ponsel; memakai `ui/table`; semua warna/ukuran dari token; tanpa `any`.
- **Bukti selesai:** test hijau; `npm run types:check`, `npm run check`. **Bergantung pada:** MT-T13.1-01.

### MT-T13.1-03 — `ListSort` backend (jalur A)
- **Pekerjaan:** `ListSort` (whitelist kolom → ekspresi urut, arah, bawaan), trait aturan `sort`/`direction` untuk dipakai FormRequest jalur C–F; test Pest hijau; tanpa N+1.

### MT-T13.1-04 — Dokumen dan F2 jalur A (jalur A)
- **Pekerjaan:** dokumen milik A; catatan jalur; F2 penuh (kunci giliran). **Bukti selesai:** seluruh F2 hijau.

### MT-T13.2-01 — Test merah walk-in dokter (jalur B)
- **Tiket induk:** T13.2. **Requirement / TC:** D-266, D-267; PRD §5.2, Q60.
- **Pekerjaan:** tulis test merah: dokter 403/404 ke `walk-in.create`, `walk-in.patients`, `walk-in.accounts`, `walk-in.store`, dan mode ubah jadwal; asisten dan admin cabang tetap lolos; admin tanpa cabang tetap ditolak; Superadmin tidak berubah; menu dokter tanpa "Daftar walk-in"; tombol Pasien dan tautan Ubah jadwal tidak tampil untuk dokter. Ubah harapan test lama yang memakai dokter sebagai aktor walk-in **sesuai D-267 (a)**, dicatat lama → baru.

### MT-T13.2-02 — Gerbang peran dan prop kemampuan (jalur B)
- **Pekerjaan:** gerbang peran dokter pada `PatientPolicy` (walk-in baru dan ubah jadwal) tanpa mencabut izin; backend mengirim kemampuan (`can_walk_in`, `can_reschedule`) sehingga React tidak mengecek peran; `nav-groups.ts` dan tombol/tautan memakai kemampuan itu.

### MT-T13.2-03 — Dokumen dan F2 jalur B (jalur B)
- **Pekerjaan:** perbarui PRD §5.2 dan Q60 (hanya mengecualikan walk-in dan ubah jadwal dari tugas operasional dokter; **teks persis** di spec), `design/03`, `design/06`, `03-system-design`, `07-security`, `08-testing`; catatan jalur; F2 penuh.

### MT-T13.3-01 / -02 — Antrean dan persetujuan ke DataTable (jalur C)
- **Pekerjaan:** halaman `staff/queue` (tanpa urut kolom/paginasi/cari; `getRowId`; polling tidak menghilangkan pilihan; panel Atur urutan tetap) dan `staff/approvals` (dua tabel, kolom bersama, urutan `is_priority` dipertahankan, urut kolom → kunci kedua); `data-test` dan perilaku dipertahankan. Detail: spec jalur C.

### MT-T13.4-01 / -02 — Pasien dan permintaan perubahan ke DataTable (jalur D)
- **Pekerjaan:** `staff/patients` dan `staff/change-requests` (tab status tetap tautan); `ExpandableText` pada catatan penolakan; kolom Kunjungan terakhir bersyarat `can_view_clinical` tetap; cakupan data D-128/D-132 tidak berubah. Detail: spec jalur D.

### MT-T13.5-01 / -02 / -03 — Sesi, asisten, delegasi ke DataTable (jalur E)
- **Pekerjaan:** `staff/sessions`; `staff/assistants` (dua tabel, dua set kunci query); `staff/delegations` (empat daftar, empat set kunci query, kondisi tampil seksi permintaan dipertahankan). Detail: spec jalur E.

### MT-T13.6-01 / -02 — Audit log ke DataTable (jalur F)
- **Pekerjaan:** `admin/audit-log`: bentuk data menjadi `Paginated<T>` (D-267 c), tabel DataTable dengan urut kolom; filter `log_name`/pengguna/tanggal tidak berubah. Detail: spec jalur F.

### MT-T13.7-01 — Integrasi test bersama dan dokumen (jalur G)
- **Pekerjaan:** perbarui test bersama dan `kit-adoption-*` untuk bentuk baru (D-267 b); hapus kode tabel lama yang tak lagi punya pemakai (bukti `rg`); selaraskan seluruh `project_doc/` menurut catatan jalur A–F; F2 penuh.
