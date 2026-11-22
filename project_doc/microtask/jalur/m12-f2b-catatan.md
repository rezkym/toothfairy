# Catatan jalur F2b — M12 T12.7b bagian operasional (MT-T12.7b-02) [D-243, D-255]

Diisi worker jalur F2b. Kebutuhan perubahan dokumen bersama dituangkan di T12.8. Keputusan orchestrator atas `ask` (msg_c0084d4e88da → msg_b1cb4443b00f) dirujuk sebagai "Q1–Q5".

## MT-T12.7b-02 — halaman operasional berpaginasi + cari, responsif

### Yang dikerjakan

| Halaman | Paginasi (nama halaman paginator) | Kolom `q` (maks 100, tanpa min; hanya kolom tampil) | Urutan awal |
|---|---|---|---|
| `staff/sessions` | `page` | nama dokter, nama cabang (filter tanggal/dokter/cabang tetap; `q` ikut saat filter diubah) | `starts_at`, `id` |
| `staff/delegations` dokter | `delegations_page`, `requests_page` | asisten + cabang (kedua daftar) | `id` turun |
| `staff/delegations` asisten | `my_delegations_page`, `my_requests_page` | dokter + cabang (kedua daftar) | `id` turun |
| `staff/assistants` | `assistants_page`, `invites_page` | asisten: nama asisten + cabang; undangan: cabang (kode tersamar tidak dicari) | asisten nama A–Z lalu `id`; undangan `id` turun (Q2, berubah dari `id` naik) |
| `staff/schedules` | `schedules_page`, `exceptions_page` | rutin: dokter + cabang; pengecualian: alasan + dokter + cabang | rutin hari, jam mulai, `id`; pengecualian tanggal naik, `id` (D-91, dipindah dari klien ke SQL) |
| `staff/approvals` | `page` (sudah) | nama pasien + No. RM (Q1: ditambah atas keputusan orchestrator) | tetap |
| `staff/change-requests` | `page` (sudah) | nama pasien + No. RM + nama pengaju (bukan alasan/nilai klinis) | tetap |
| `staff/queue` | tanpa (dibatasi per sesi) | tanpa | tetap |
| `staff/reports` | tanpa (agregat) | tanpa | tetap |

- Backend: `App\Support\ListSearch` (satu helper `apply()`; `%`/`_` di-escape; relasi bertitik boleh) dan `StaffListSearchRequest` (aturan `q`, dipakai tiga controller yang otorisasinya di controller). Semua `->paginate(ListPagination::PER_PAGE)->withQueryString()`; deklarasi `PER_PAGE = 20` di `AppointmentApprovalController` dan `MedicalChangeRequestController` dihapus. Props daftar kini paginator Resource `{data, links, meta}`; props `filters.q` ada di semua halaman. Audiens delegasi yang tidak relevan menerima paginator kosong (bentuk props seragam).
- Frontend: `ui/table` (`Table*`), `Pagination`, `SearchField`, `ExpandableText` dari jalur D dipakai apa adanya. Komponen baru: `components/list-search.ts` (`LIST_SEARCH_MAX_LENGTH`; tipe `Paginated<T>` memakai `components/paginated.ts` milik F1), `components/row-open-button.tsx` (nama di baris = `Button` varian link, 44px ponsel), tabel yang diekstrak dari halaman (`schedule-table`, `exception-list`, `session-table`, `assistant-table`, `invite-table`) dan `assistant-options.ts`.
- Dihapus (bukti `rg` kosong): `change-requests/change-request-pagination.tsx`, `changeRequestRangeText`, `approvalRangeText`, tipe `ApprovalPaginator`/`ChangeRequestPaginator`, fungsi `changeRequestPage` di fixture (tak dipakai), paginasi inline + `PageLink` di `staff/approvals/index.tsx`, `sortSchedules`/`sortExceptions` (+ test-nya; urutan kini dibuktikan Feature), seluruh `CELL/HEAD/ROW` di wilayah F2b, `<table>`/`<button>` native di wilayah F2b.
- `report-table`: memakai `Table` kit dengan override `table`/`table-header-group`/`table-row-group`/`table-row` agar tetap tabel di semua lebar, dibungkus `overflow-x-auto` milik `ReportTable` (D-210 a, tidak dijadikan dua baris); kolom pertama tetap menempel; bukan daftar berpaginasi.
- `queue-table`: `Table` kit; kolom grid 3 dan latar `in_service` (`bg-primary-soft hover:bg-primary-soft`) lewat `className`.
- Kit: kartu manual di `report-table`, kartu angka laporan, dan kartu angka antrean → `Card` (override `gap-0 border-0 bg-muted p-4` untuk kartu angka); tidak ada `<button>`/`<label>`/hex/`text-white`/`style={{`/`console.`/`EXP-` baru di wilayah F2b. `ToggleGroupItem` `SEGMENT` di `reports/report-filters.tsx` dibiarkan (hanya token). Sisa `FOCUS_RING` dua tab-pil (`staff/schedules/index.tsx`, `change-requests/change-request-status-tabs.tsx`): link bergaya pil tanpa padanan kit; dibiarkan (lihat usulan 3).
- Penyesuaian layout tabel permintaan delegasi: tombol "Tampilkan selengkapnya" (nowrap) melebarkan kolom Alasan sehingga tabel 6 kolom meluber ±47px di 768px; ditangani dengan `md:[&_button]:h-auto md:[&_button]:py-2 md:[&_button]:whitespace-normal` pada sel Alasan (tombol boleh membungkus). Catatan jalur D tidak memuat batas ini.

### Bukti

- **Merah → hijau backend:** 7 berkas Feature baru (`SessionListPaginationTest`, `DelegationListPaginationTest`, `AssistantListPaginationTest`, `ScheduleListPaginationTest`, `ApprovalSearchTest`, `ChangeRequestSearchTest`, `QueueQueryCountTest`); sebelum kode: 27 test, 25 gagal (`Property [sessions.data] does not exist`, `Session is missing expected key [errors]` untuk `q` 101 karakter, jumlah query tak sama) — `storage/logs/orca/m12-f2b/red-backend-full.log`; setelah kode: 27/27 hijau. `QueueQueryCountTest` hijau sejak awal (tidak ada perubahan backend antrean): itu buktinya antrean tanpa N+1.
- **Merah → hijau Vitest:** 5 berkas baru (`report-table`, `queue-table-kit`, `delegation-tables-kit`, `change-request-table-kit`, `approval-table-kit`); sebelum kode 12 gagal dari 14 (`storage/logs/orca/m12-f2b/red-vitest.log`), sesudah hijau. Satu perbaikan harapan test milik sendiri sebelum kode ada: `report-table.test` semula menuntut kelas `table-cell` pada `<td>`; dihapus karena `<td>` sudah `table-cell` secara bawaan (bukan menyesuaikan dengan perilaku kode).
- **N+1:** tiap daftar diuji dengan jumlah query halaman 1 (20 baris) = halaman 2 (1 baris) setelah pemanasan cache izin (tanpa pemanasan, permintaan pertama dalam proses test memuat 5 query izin lebih banyak: bukan N+1). `Model::preventLazyLoading` aktif di test. Diperiksa: `StaffQueueData`+`QueueAppointmentResource` (aman, `with(['patient','visit'])`), `SessionResource` (tidak menyentuh dokter; nama dokter dicari klien dari prop `doctors`, tidak ada lazy load), `PracticeScheduleResource`/`ScheduleExceptionResource` (kolom sendiri), resource delegasi/undangan/asisten (`with()` di controller), `StaffMedicalChangeRequestResource` (label odontogram di-cache per request lewat `$request->attributes`; jumlah query tetap), `AppointmentApprovalController` (eager load sudah ada; ditambah test jumlah query).
- **Potret:** `storage/logs/orca/m12-f2b/shots/f2b-{sessions,delegations,assistants,schedules,schedule-exceptions,approvals,change-requests,queue,reports}-{390,768,1440}.png` (27 berkas); `tests/Browser/StaffOperationalListsTest.php` (8 test) memeriksa di tiap lebar: tanpa scroll horizontal halaman, rentang "1–20 dari 21", cari `q`, fokus keyboard pada nama baris dan "Berikutnya" (cincin fokus token), laporan: halaman tidak bergulir dan semua `[data-slot=table]` berbingkai `overflow-x: auto`.
- **Dua daftar satu halaman tidak saling menimpa `page`:** `DelegationListPaginationTest` (dokter dan asisten), `AssistantListPaginationTest`, `ScheduleListPaginationTest`.

### Test yang berubah — lama → baru (dasar D-255, izin orchestrator)

| Berkas | Lama | Baru |
|---|---|---|
| `Schedules/SessionChangedTest`, `Schedules/UpdateSessionTest`, `Access/AdminBranchScopeTest`, `Access/AdminBranchWorkAreasTest` (sesi) | `sessions`, `sessions.N.…` | `sessions.data`, `sessions.data.N.…` (paginator) |
| `Schedules/PracticeScheduleManagementTest`, `Access/PracticeScopeTest`, `Access/AdminBranchWorkAreasTest` (jadwal) | `practiceSchedules`, `scheduleExceptions` (+ `.N`) | `….data` |
| `Assistants/AssistantInviteTest`, `AssistantInviteCanRevokeFlagTest`, `RevokeAssignmentTest` | `invites`, `assistants` (+ `.N`); label status per indeks | `….data`; label dicocokkan per status (urutan nama A–Z); urutan `can_revoke` terbaru dulu |
| `Assistants/DelegationIndexTest` | `delegations`, `requests`, `myDelegations`, `myRequests` (+ `.N`) | `….data` |
| `Schedules/UpdateSessionTest`, `Appointments/AppointmentApprovalIndexTest`, `MedicalRecords/ChangeRequestIndexTest` | `filters` tanpa `q` | `filters` memuat `q` (`null`); judul "tanpa pagination" dihapus dari satu `it` |
| `Browser/AssistantInviteFlowTest` | urutan baris asisten/undangan = urutan `id` naik | asisten nama A–Z, undangan terbaru dulu |
| `Browser/AppointmentApprovalFlowTest`, `Browser/StaffChangeRequestsIndexTest` | `@approval-range/prev/next`, `@change-request-range/prev/next` | rentang `[data-test="…-pagination"] [data-slot="pagination-range"]`, tombol berdasar peran/nama ("Berikutnya"), `data-test` dipasang pada `Pagination` |
| Vitest `approval-options.test` | `approvalRangeText`, `approvalsUrl` tanpa `q` | fungsi dihapus (rentang kini `ui/pagination`); `approvalsUrl` menguji `q` |
| Vitest `schedule-options.test` | blok `sortSchedules`/`sortExceptions` | dihapus (urutan di SQL, dibuktikan `ScheduleListPaginationTest`) |
| Vitest `pages/staff/assistants/index.test`, `change-request-table.test`, `delegation-request-table.test`, `my-delegation-request-list.test` | props array; tanpa stub `ResizeObserver` | props paginator + `usePage`/`Link` di mock; stub `ResizeObserver` (pola catatan D) |

Harapan perilaku lain tidak diubah.

### Kebutuhan perubahan dokumen (T12.8)

- **`design/06-screens.md`** (halaman operasional): tiap halaman di tabel §4 menyebut "paginasi server (`PER_PAGE`), kolom Cari `q`, kalimat 'cocok'", dan: `staff/sessions` (cari dokter/cabang), `staff/delegations` (satu kolom cari menyaring semua daftar halaman; seksi Permintaan dokter tampil bila total > 0 atau `q` aktif), `staff/assistants` (urutan asisten nama A–Z, undangan terbaru dulu), `staff/schedules` (urutan dipindah ke server; cari rutin = dokter/cabang, pengecualian = alasan/dokter/cabang), `staff/approvals` (cari nama pasien/No. RM), `staff/change-requests` (cari nama pasien/No. RM/pengaju), `staff/queue` dan `staff/reports` (tanpa q; laporan tetap bergulir di bingkainya).
- **`design/04-components.md` §7.1:** pola halaman dengan lebih dari satu daftar (nama halaman paginator berbeda per daftar, satu `SearchField` menyaring semuanya); kartu angka = `Card` dengan latar `--muted`; nama di baris tabel = `RowOpenButton`.
- **`design/07-ux-writing-accessibility.md`** (teks baru, dapat diganti): label kolom cari "Cari"; placeholder "Cari nama dokter atau cabang" (sesi, jadwal rutin), "Cari nama asisten atau cabang" (delegasi dokter, asisten), "Cari nama dokter atau cabang" (delegasi asisten), "Cari alasan, nama dokter, atau cabang" (pengecualian), "Cari nama pasien atau No. RM" (persetujuan), "Cari nama pasien, No. RM, atau pengaju" (permintaan perubahan); kalimat kosong saat `q` aktif "Tidak ada {sesi|delegasi|permintaan|asisten|undangan|jadwal|pengecualian|pendaftaran|permintaan perubahan} yang cocok. Periksa kata kunci."; `aria-label` paginasi "Halaman daftar {sesi|delegasi|permintaan delegasi|permintaan saya|asisten|undangan|jadwal rutin|pengecualian|persetujuan|permintaan perubahan}".
- **`03-system-design.md` §2.2 (props/route):** daftar di enam halaman kini `{data, links, meta}`; `filters.q` di semua halaman (approvals/sessions/change-requests menambah `q` pada `filters`); parameter query `q`, `delegations_page`, `requests_page`, `my_delegations_page`, `my_requests_page`, `assistants_page`, `invites_page`, `schedules_page`, `exceptions_page`; `app/Support` bertambah `ListSearch`; `app/Http/Requests/Staff` bertambah `StaffListSearchRequest`; audiens delegasi lain menerima paginator kosong.
- **`08-testing.md`:** §3 butir "jumlah query tidak tumbuh seiring baris" (bandingkan halaman 1 dan 2 setelah pemanasan cache izin); daftar test baru di atas; stub `ResizeObserver` (sudah di catatan D).
- **`design/03` §6:** tidak ada perubahan (D-210 a tetap berlaku).

### Usulan untuk user (tidak dikodekan)

1. **Satu komponen "baris kepala + daftar berpaginasi + cari"** untuk delegasi/asisten/jadwal: ketiga halaman kini mengulang susunan `SearchField` + tabel + kalimat kosong + `Pagination`; bisa diringkas bila F1/F2a ikut menyeragamkan (tidak dilakukan, di luar tugas).
2. **`ExpandableText` menerima `className`/tombol yang boleh membungkus:** tombol "Tampilkan selengkapnya" bersifat `nowrap` (±160px) dan memaksa kolom lebar minimum di tabel padat (terjadi di tabel permintaan delegasi 768px); saat ini diatasi dengan kelas turunan di sel pemanggil. Berkas komponen milik jalur D.
3. **Komponen tab-pil di kit:** `FOCUS_RING` salinan masih ada di dua tab tautan (`schedules`, `change-request-status-tabs`) karena kit tidak punya padanan.
4. **Catatan penolakan multi-baris:** `ExpandableText` tidak mempertahankan jeda baris (`whitespace-pre-wrap` lama hilang di tabel `my-delegation-request-list` dan `change-request-table`); isi lengkap tetap ada di sheet detail untuk permintaan perubahan. Bila jeda baris penting, `ExpandableText` perlu opsi.
5. **Pengecualian jadwal urut tanggal naik** menaruh pengecualian lama di halaman awal (sesuai D-91); pertimbangkan "mendatang dulu" bila daftar tumbuh.

### Hasil pemeriksaan (F2)

- F2 penuh sekali (kunci giliran `/tmp/toothfairy-f2.lock`), sebelum `staging` (jalur F1) ditarik: Pint lulus; PHPStan 0 galat; `npm run types:check` lulus; `npm run test` lulus; `npm run check`: 0 galat, 2 peringatan lint di `whatsapp-service/src/{server,whatsapp-connection}.ts` (dependensi service tidak terpasang di worktree; sudah dicatat jalur D, bukan perubahan F2b) sehingga kode keluar 1; Pest paralel `Unit,Feature,Browser` 5.761/5.763 — 2 gagal adalah selector Browser yang saya ubah sendiri (`@approval-pagination button`, `click('Berikutnya')`), diperbaiki dan lulus serial (24/24); Concurrency serial 7/7. Log: `storage/logs/orca/m12-f2b/f2-*.log`.
- Setelah merge `staging` (F1) + pakai `Paginated<T>`/`singlePage` bersama: Vitest penuh 1.283/1.283; `types:check`, Pint, PHPStan hijau; Pest sempit (Feature Schedules/Assistants/Access/Appointments/MedicalRecords/Queue/Odontogram + Browser operasional, delegasi, undangan, persetujuan, permintaan perubahan) 2.125/2.125. F2 penuh tidak diulang setelah merge itu.
