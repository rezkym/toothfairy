# Catatan jalur G (T12.7c) — seragamkan pencarian daftar

Sumber: perintah orchestrator 22 Nov 2026 (T12.7c belum tertulis di `m12-fase-3.md`; orchestrator menuliskan tiketnya ke dokumen). Dasar: D-255 (pencarian `q` semua daftar), standar kode user 22 Nov 2026 (DRY, KISS, YAGNI). Perilaku halaman **tidak berubah**; yang berubah hanya letak kode.

## MT-T12.7c-01 — Satu pembuat pola `LIKE`, satu keluarga request `q`, satu sumber batas di frontend

### Dikerjakan

- **Backend, pembuat pola:** `App\Support\ListSearch::pattern()` (escape `\`, `%`, `_`) menjadi satu-satunya pembuat pola; `ListSearch::apply()` memakainya. Dihapus: `App\Actions\Admin\LikeContains`, `SearchListRequest::likePattern()`, `SearchWalkInPatientsRequest::namePattern()`, dan konstanta `ListSearch::MAX_LENGTH` (pindah ke `SearchListRequest`). Keluaran ketiga pembuat lama identik (awalan backslash pada tiga tanda), jadi hasil pencarian tidak berubah.
- **Backend, pencocokan:** rantai `whereHas ... like` tulisan tangan di `VisitHistoryController`, `PatientFollowUpResource`, `StaffVisitHistoryResource`, `StaffFollowUpResource`, `ListDoctors`, `ListBranches` diganti `ListSearch::apply()` (SQL setara). Tetap memakai `ListSearch::pattern()` saja: `ListUsers`, `ListAuditLogs`, `ListWhatsappDeliveries`, `ListConsentTexts`, `StaffMedicalFileResource` (subquery media), `Patient::scopeSearchIdentity`, `WalkInController::searchAccounts`.
- **Backend, request:** basis `App\Http\Requests\SearchListRequest` (`q` boleh kosong, `MIN_LENGTH` 0, `MAX_LENGTH` 100, `term()`); `PatientSearchListRequest` (2–150, pesan `q.min` "Ketik minimal 2 huruf." dibangun dari konstanta); `Admin\PagedSearchListRequest` (+ rule `page`, hanya keluarga admin) menggantikan `Admin\SearchListRequest`. Pemakai: Delegation/AssistantInvite/PracticeSchedule memakai basis langsung; `AppointmentApprovalIndexRequest`, `MedicalChangeRequestIndexRequest`, `SessionIndexRequest` menjadi turunan basis (rule `q` inline dihapus); `IndexUserRequest`, `IndexDoctorRequest`, `IndexBranchRequest`, `IndexConsentTextRequest`, `WhatsappConnectionController` memakai `PagedSearchListRequest`; `VisitHistoryController`, `FollowUpController`, `ShowStaffPatientRequest` memakai `PatientSearchListRequest`; `SearchWalkInPatientsRequest` turunan varian pasien dengan `q` wajib (`REQUIRED = true`), `SearchStaffPatientsRequest` tetap turunan walk-in dengan `REQUIRED = false`. `StaffListSearchRequest` dihapus (`->search()` menjadi `->term()`).
- **Perubahan tanda tangan (internal):** `Resource::paginatedFor(..., ?string $term)` kini menerima kata cari mentah, bukan pola (disetujui orchestrator, Q4); `Patient::scopeSearchIdentity($term, $phone)` kehilangan parameter `$namePattern` (pola dibuat di dalam scope). Tidak ada test yang memanggil keduanya langsung.
- **Frontend:** `components/list-search.ts` jadi sumber batas: `LIST_SEARCH_MAX_LENGTH` (100) dan `PATIENT_LIST_SEARCH_MAX_LENGTH` (150), dengan komentar bersilang ke konstanta PHP. `components/search-field.tsx` (milik D, izin orchestrator Q3): `maxLength` bawaan `LIST_SEARCH_MAX_LENGTH`. Dihapus: `SEARCH_MAX_LENGTH` lokal di `admin-list-section.tsx` dan `user-filters.tsx`, tujuh impor+prop `LIST_SEARCH_MAX_LENGTH` eksplisit (kini memakai bawaan), empat literal `150` (diganti `PATIENT_LIST_SEARCH_MAX_LENGTH`).

### Bukti

- Test baru ditulis lebih dulu dan merah karena fiturnya belum ada: `tests/Unit/Support/ListSearchPatternTest.php` (`ListSearch::pattern` tidak ada), `tests/Feature/Requests/SearchListRequestTest.php` (kelas `PagedSearchListRequest`/`PatientSearchListRequest` dan konstanta belum ada; `SearchListRequest` lama masih 2–150), `resources/js/components/search-field.test.tsx` (default 100 dan konstanta 150 belum ada). Keluaran di `storage/logs/orca/m12-g/merah-1.log` dan `merah-2.log`. `tests/Feature/Support/ListSearchApplyTest.php` mengunci perilaku `apply()` yang sudah ada (lulus sejak awal karena `apply()` tidak diubah perilakunya; fungsinya sebagai jaring pengaman penyatuan).
- Test lama tidak diubah harapannya; tidak ada test lama yang menyebut nama kelas yang diganti (rg `tests` untuk `LikeContains`, `likePattern`, `namePattern`, `StaffListSearchRequest`, `Admin\SearchListRequest`: kosong).
- Hijau: backend sempit (Unit/Support, Feature/{Support,Requests,Admin,Appointments,Assistants,Patient,Patients,Access}, pencarian/paginasi jadwal dan sesi, permintaan perubahan): 2778 lulus; Vitest penuh 1336 lulus; Browser terkait pencarian 82 lulus.

### Test yang berubah "lama → baru + dasar"

- `resources/js/components/search-field.test.tsx`: **hanya penambahan** dua kasus (default `maxLength` 100; konstanta pasien 150). Assertion lama tidak diubah.

### Kebutuhan perubahan dokumen

- Dicek dengan `rg` pada `project_doc`: dokumen bersama (`03`, `04`, `05`, `06`, `08`, `11`, `design/*`) **tidak** menyebut `likePattern`, `LikeContains`, `StaffListSearchRequest`, `SearchListRequest` maupun `ListSearch`; tidak ada perubahan yang wajib di dokumen bersama.
- Hanya catatan jalur lain yang menyebut nama lama dan tidak diubah (riwayat jalur masing-masing): `m12-f1-catatan.md` (baris 36, 66: `SearchListRequest` 2–150 dengan `likePattern()` → kini `PatientSearchListRequest`), `m12-f2b-catatan.md` (baris 21: `StaffListSearchRequest` → kini `SearchListRequest`). Bila T12.8 menuangkan catatan itu ke dokumen bersama, pakai nama baru: `SearchListRequest` (0–100), `PatientSearchListRequest` (2–150), `Admin\PagedSearchListRequest` (+ `page`), `ListSearch::pattern()`.
- `design/04-components.md` (kolom cari): `SearchField` memakai `maxLength` bawaan 100 (`LIST_SEARCH_MAX_LENGTH`); halaman pasien memberi 150 (`PATIENT_LIST_SEARCH_MAX_LENGTH`).

### Usulan / temuan di luar sasaran (hanya dilaporkan)

1. `admin/users` dan `admin/audit-log` mengirim paginasi dengan bentuk lain (`pagination` + `links`, bukan `{data, meta, links}`); `UserController`/`AuditLogController` menyusun array paginasi inline, dan `AdminListSection` menerima `meta` + `links` terpisah. Menyeragamkannya mengubah kontrak props controller/halaman (orchestrator: dilaporkan, tidak diubah).
2. `IndexAuditLogRequest` aturan `causer` (`max:100`) adalah kolom cari pelaku dengan angka 100 literal; bisa memakai `SearchListRequest::MAX_LENGTH`. Berkas di luar daftar jalur G.
3. `booking/walk-in-patient-field.tsx` memegang `SEARCH_MIN_LENGTH` (2) sendiri dan teks "Ketik minimal 2 huruf." terpisah dari `PatientSearchListRequest::MIN_LENGTH`/pesan server (milik jalur A).
4. `singlePage()` di `components/paginated.ts` hanya dipakai test (komentarnya menyebut "test dan state awal"); tidak dihapus karena test bergantung padanya.
5. `components/patients/account-transfer-dialog.tsx:252` `maxLength={150}` adalah kolom nama pemilik akun baru, bukan kolom cari; sengaja tidak diubah.
