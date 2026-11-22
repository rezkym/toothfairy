# Catatan jalur F2a — M12 T12.7b bagian admin (MT-T12.7b-01) [D-243, D-255]

Dasar: D-255 (tabel berpaginasi di server, bisa dicari, tanpa N+1, satu komponen tabel/paginasi/cari), D-252 (kit dipakai semestinya), `jalur/m12-d-catatan.md`. Titik awal jalur `dd3e596`; `staging` digabung sekali (`ed4d7f8`, hanya dokumen jalur E1). Branch microtask `feat/t12-7b-01-halaman-admin-tabel`. Diisi worker jalur F2a; kebutuhan perubahan dokumen bersama dituangkan di T12.8.

Jawaban orchestrator atas `ask` (delapan butir, semua disetujui sesuai rekomendasi): kolom cari, urutan awal, `admin/audit-log` tetap `causer` (Pilihan A), bentuk props, prop `new_version_target_id`, `admin/tooth-conditions` hanya `Table`, teks UI baru, izin menyesuaikan test lama. Satu `ask` tambahan: izin mengubah `resources/js/components/ui/card.test.tsx` (milik A), disetujui dengan syarat tanpa asersi diubah, dan test A lain yang terdampak serupa boleh disesuaikan dengan aturan yang sama (tidak ada yang lain terdampak).

## Yang dikerjakan (per kelompok halaman)

| Kelompok | Halaman | Commit |
|---|---|---|
| 1 | `admin/users`, `admin/audit-log` | `c47fce4` |
| 2 | `admin/branches`, `admin/consent-texts`, `admin/tooth-conditions` | `6ac814e` |
| 3 | `admin/doctors` (Superadmin dan Admin cabang) | `436e3e0` |
| 4 | `admin/whatsapp` (tabel pengiriman) | `cb2f504`, `666903e` (anotasi tipe) |

Ringkasan perubahan:

- **Komponen bersama dipakai, tidak ditulis ulang:** `Table*`, `Pagination`, `SearchField`, `ExpandableText`, `ListPagination::PER_PAGE`. Tambahan milik F2a (bukan komponen D): `components/admin/admin-list-section.tsx` (kerangka: kolom cari `q`, total di atas, tabel atau kalimat kosong, paginasi) dan tipe `PaginatedRows`/`SearchFilter`; backend `App\Actions\Admin\{LikeContains, ListBranches, ListConsentTexts, ListDoctors, ListWhatsappDeliveries}` dan `Requests\Admin\{SearchListRequest, IndexBranchRequest, IndexConsentTextRequest, IndexDoctorRequest}`. `LikeContains::pattern()` menggantikan tiga salinan `addcslashes` (`ListUsers`, `ListAuditLogs`, serta pemakai baru).
- **Komponen tabel baru hasil ekstraksi dari halaman** (halaman kini komposisi saja): `components/branches/branch-table.tsx`, `components/doctors/{doctor-table,doctor-row-menu}.tsx`. Menggantikan `<table>` inline `pages/admin/{branches,doctors}.tsx`.
- **`admin/users`:** `search` → `q` (`IndexUserRequest`, `UserController`, `UserFilters`, `ListUsers`, `UserFilterValues`); `UserFilters` memegang filter role dan memakai `SearchField`; `links` ditambah di samping `pagination`; `PER_PAGE` lokal dihapus.
- **`admin/audit-log`:** semantik filter tidak berubah (jenis log, `causer`, rentang tanggal); hanya `Table*`, `Pagination` (`links` dari paginator) dan `ListPagination::PER_PAGE`.
- **`admin/doctors`:** `ListDoctors` memaginasi dokter lalu memuat pasangan cabang Admin dan jumlah asisten sekali per halaman (`branchPairs` dan `assistants_count` di model; `BranchAdminDoctorResource` membaca keduanya, tanpa konstruktor tambahan). Lingkup data Admin cabang tidak berubah.
- **`admin/consent-texts`:** query daftar tanpa kolom `body` (kontrak D-216 sudah "tanpa body"; sebelumnya kolom `longText` ikut dibaca); tujuan "Buat versi baru" dihitung server.
- **`admin/whatsapp`:** `DELIVERY_LIMIT = 10` dihapus; tabel berpaginasi 20 per halaman, terbaru dulu (`created_at` turun, `id` turun); dicari hanya lewat kode galat dan label status; nomor tujuan tidak dicari dan data yang tampil tidak bertambah.
- **Dihapus (bukti `rg` kosong):** `components/admin/{user-pagination,audit-log-pagination}.tsx` + test, `newVersionTarget()`, `UserPaginationMeta`, `AuditLogPaginationMeta`, parameter `page` pada `usersUrl`/`auditLogUrl`, semua konstanta `CELL`/`HEAD`/`ROW` pada berkas F2a, `ListUsers::PER_PAGE`, `ListAuditLogs::PER_PAGE`, `DELIVERY_LIMIT`.
- **Kit pada berkas F2a:** `consent-text-preview.tsx` kartu manual → `<Card>`; `settings-section.tsx` dan `whatsapp-status-card.tsx` memakai `Card` tanpa timpaan yang sama dengan bawaan; `user-table.tsx` `rounded-xl` → `rounded-lg` (12px sama); penjaga `lib/kit-adoption-jalur-f2a.test.tsx` memindai berkas F2a (tanpa `<label>`/`<button>`/`<table>` native, tanpa kartu manual, tanpa warna mentah/hex/`rounded-xl`/`console.`/`TODO`, `style={{` hanya `tooth-condition-color.tsx`, D-228). Pengecualian yang dibiarkan: `<img>` kode QR di `whatsapp-status-card.tsx` (`rounded-2xl border bg-card p-4`) = bingkai gambar, bukan kartu (daftar `QR_FRAME_FILES` di penjaga); `#D97706` di `tooth-condition-sheet.tsx` hanya teks contoh placeholder.

## Bukti TDD (merah → hijau)

Log di `storage/logs/orca/m12-f2a/`. Merah ditulis lebih dulu per kelompok:

- Kelompok 1: `g1-red.log` (Feature: 22 test merah, mis. `Property [links.prev] does not exist`, `search` ditolak 200 bukannya 422), `g1-vitest-red.log` (5 test merah: GET ke `?search=...` dan `ui/table` belum dipakai). Hijau: Feature admin 198/198, Vitest admin 150/150, Browser `UserAccessManagementFlowTest` + `AuditLogFlowTest` 33 test (satu gagal pada `?page=1`, disesuaikan lalu `AuditLogFlowTest` 19/19).
- Kelompok 2: `g2-red.log` (12 Feature merah: `branches.data`/`consentTexts.data`/`new_version_target_id` tidak ada, `q` panjang 200). Vitest merah: `Failed to resolve import` (komponen belum ada) dan `data-slot="table"` null. Hijau: Feature 1242/1242 (admin + consents + access), Browser 59/59.
- Kelompok 3: Feature merah (7 dari 9 pada `DoctorListTest`, `doctors.data` tidak ada; keluaran tidak disimpan ke berkas); hijau 1510/1510 (admin + access + assistants), Browser 46/46.
- Kelompok 4: Feature merah (21 dari 54 pada `WhatsappDeliveryListTest` + `WhatsappConnectionTest`); Vitest merah (4 pada `whatsapp-delivery-table.test.tsx`); hijau Feature 12/12, Vitest penuh 1229/1229, Browser WhatsApp 11/11.
- Catatan jujur: test N+1 (jumlah query konstan) lulus sejak pertama pada kode lama yang memang tidak N+1 (`ConsentTextResource`, `BranchResource`, `branchAdminIndex`, `AdminUserResource` + policy, `ListAuditLogs`, `WhatsappConnectionController`); itu **bukti**, bukan test merah. Metode: pemanasan satu permintaan (cache izin Spatie dimuat sekali), lalu hitung `DB::getQueryLog()` pada halaman 2–3 baris dan halaman penuh 20 baris; harus sama. Pemanasan perlu karena permintaan pertama memuat cache izin (angka pertama lebih besar, bukan N+1).

## Bukti N+1 per daftar (`tests/Feature/Admin/…`)

| Daftar | Test | Hasil |
|---|---|---|
| `ListUsers` Superadmin + `AdminUserResource` (4 policy per baris) | `UserAuditLogPaginationTest` | jumlah query sama untuk 3 dan 20 baris |
| `ListUsers` Admin cabang (policy memakai relasi termuat) | idem | sama |
| `ListAuditLogs` (pelaku batch) | idem | sama |
| `BranchResource` | `BranchConsentTextListTest` | sama |
| `ConsentTextResource` | idem | sama |
| `DoctorController` Superadmin | `DoctorListTest` | sama |
| `branchAdminIndex` (kini `ListDoctors`, Admin cabang) | idem | sama |
| `WhatsappConnectionController` (`otpChallenge`) | `WhatsappDeliveryListTest` | sama |

## Bukti responsif (potret)

`storage/logs/orca/m12-f2a/shots/f2a-{users,audit-log,branches,doctors,consent-texts,whatsapp,tooth-conditions}-{390,768,1440}.png` + `report.json` (21 potret, Pest Browser sementara, test tidak di-commit; data > 20 baris dari factory pada DB test jalur). Hasil `report.json`: `scrollWidth == innerWidth` pada ketujuh halaman di tiga lebar (tanpa scroll horizontal halaman), 20 baris per halaman (5 baris pada `tooth-conditions`). Di `branches` tombol "Tampilkan selengkapnya" muncul pada alamat panjang di tiga lebar (teks fixture sengaja panjang). Fokus keyboard: pemeriksaan Tab terbatas — tombol "Cari" `SearchField` berfokus dengan cincin `solid 2px`; tombol "Ubah"/paginasi memakai `Button` kit (cincin fokus D-114), tidak dipotret terpisah.

## Test yang berubah: lama → baru + D-255

Dasar semua baris: D-255 (izin orchestrator menyesuaikan selector/markup/param, dan harapan "semua baris tampil/urutan/limit 10" pada doctors, branches, consent-texts, whatsapp karena paginasi); tidak ada harapan perilaku lain yang diubah.

- `tests/Feature/Admin/{UserListFilterTest,AdminBranchUserManagementTest,UserPhoneChangeTest,UserAccountStatusTest}.php`: parameter `search` → `q`; `filters` `['search' => …]` → `['q' => …]`; dataset validasi `'search'` → `'q'`.
- `tests/Feature/Admin/{BranchManagementTest,AdminBranchOwnManagementTest}.php`: `branches` → `branches.data` (paginator Resource). `ConsentTextManagementTest`: `consentTexts` → `consentTexts.data`. `AdminDoctorPracticeTest`, `DoctorManagementTest`, `DoctorStatusManagementTest`: `doctors` → `doctors.data`. `WhatsappConnectionTest`: `deliveries` → `deliveries.data`; "10 terbaru" → 20 per halaman: fixture 11 baris kini tampil semua (`has('deliveries.data', 11)`, indeks 0–10; sebelumnya `has('deliveries', 10)`), judul diubah; asersi isi baris tidak berubah.
- `tests/Browser/UserAccessManagementFlowTest.php`: `assertQueryStringHas/Missing('search')` → `'q'`; `@user-search-submit` → `form[role="search"] button[type="submit"]`; `@user-range/@user-prev/@user-next` → `[data-test="user-pagination"] [data-slot="pagination-range"]` / `div > :first-child` / `div > :last-child`; teks rentang "1–20 dari 26 pengguna" → "1–20 dari 26" (rentang `Pagination` tanpa kata benda, `design/04` §7.1 versi D); pengukuran tinggi `user-next` mengikuti selector baru.
- `tests/Browser/AuditLogFlowTest.php`: `@audit-log-range/prev/next` → selector `Pagination` baru; "dari 26 catatan" → "dari 26"; setelah "Sebelumnya" dari halaman 2: `assertQueryStringMissing('page')` → `assertQueryStringHas('page', '1')` (tautan dari paginator Laravel memakai `?page=1`; sebelumnya klien membuang `page=1`; daftar tetap 20 baris, harapan perilaku sama).
- Vitest: `user-filters.test.tsx` (`search` → `q`; kirim lewat `router.get(url, {role, q}, …)` bukan URL tunggal; `usersUrl` tanpa `page`; role Select membawa `q` yang **sedang berlaku**, bukan teks yang belum dikirim — perubahan kecil karena `SearchField` memegang state teksnya sendiri), `audit-log-filters.test.tsx` (`auditLogUrl` tanpa `page`), `consent-text-table.test.tsx` (`newVersionTarget` dan kalimat kosong pindah: kosong ke `AdminListSection`, tujuan ke server), `whatsapp-delivery-table.test.tsx` (props paginator + `q`; teks keterangan "10 pengiriman kode OTP terbaru." → "Pengiriman kode OTP, terbaru lebih dulu."), `pages/admin/doctors.test.tsx` (props `{data, meta, links}` + `filters`, mock `errors`). Dihapus bersama komponennya: `user-pagination.test.tsx`, `audit-log-pagination.test.tsx`.
- **`resources/js/components/ui/card.test.tsx` (milik jalur A, izin orchestrator atas berkas milik A):** hanya cara merender `WhatsappDeliveryTable` — ditambah `vi.mock('@inertiajs/react', …)` dan props baru (`deliveries` `{data: [], meta, links}`, `q={null}`); tidak ada asersi yang diubah atau dilonggarkan.
- Sekitar `search` di `lang/id/validation.php` (atribut `'search' => 'kata kunci'`) tidak lagi dipakai; `q` sudah punya atribut "Pencarian". Berkas bersama, tidak diubah (lihat usulan).

## Teks UI baru (untuk `design/07`, disetujui orchestrator)

SearchField: "Cari dokter" / "Nama dokter"; "Cari cabang" / "Nama atau alamat cabang"; "Cari teks persetujuan" / "Judul atau nomor versi"; "Cari pengiriman" / "Status atau kode galat". Total di atas tabel: "{n} dokter", "{n} cabang", "{n} versi", "{n} pengiriman". Kalimat tidak cocok: "Tidak ada {dokter|cabang|versi|pengiriman} yang cocok. Periksa kata kunci." `aria-label` paginasi: "Halaman daftar dokter / cabang / versi teks persetujuan / pengiriman OTP / pengguna / catatan audit". Kartu WhatsApp: "Pengiriman kode OTP, terbaru lebih dulu." (menggantikan "10 pengiriman kode OTP terbaru.").

## Kebutuhan perubahan dokumen (T12.8)

- **`design/06-screens.md` §5 (admin):** `admin/users` cari `search` → `q`, paginasi memakai `Pagination` (rentang tanpa kata benda); `admin/branches` (cari nama + alamat, paginasi 20, alamat panjang "Tampilkan selengkapnya"); `admin/doctors` (cari nama tampil + nama akun, paginasi 20; Admin cabang hanya dalam cabangnya); `admin/consent-texts` (cari judul + nomor versi, paginasi 20; "Buat versi baru" menuju versi aktif/terbesar walau di halaman lain); `admin/whatsapp` (kartu "Pengiriman terakhir" berpaginasi 20, bisa dicari kode galat/status; nomor tujuan tidak dicari; keterangan kartu baru); `admin/tooth-conditions` memakai `Table` bersama (tanpa paginasi/cari); `admin/audit-log` memakai `Pagination` (filter pelaku `causer` tetap).
- **`design/04-components.md` §7.1, §10:** `AdminListSection` sebagai pola daftar admin (cari → total → tabel/kosong → paginasi); kalimat tidak cocok per daftar.
- **`design/07`:** teks UI baru di atas.
- **`03-system-design.md` §2.2:** props baru — `admin/users`: `filters:{q,role}` dan `links:{prev,next}` (di samping `pagination`); `admin/audit-log`: `links:{prev,next}`; `admin/branches`: `branches` paginator `{data,links,meta}` + `filters:{q}`; `admin/doctors`: `doctors` paginator + `filters:{q}` (Admin cabang: `BranchAdminDoctorResource` memakai relasi `branchPairs` dan atribut `assistants_count`); `admin/consent-texts/index`: `consentTexts` paginator + `filters:{q}` + `new_version_target_id`; `admin/whatsapp`: `deliveries` paginator + `filters:{q}` (kini sembilan key); baris lama "tanpa pagination"/"maks 10"/"semua cabang" (§ route admin branches ±905) usang. Query `q` (max 100, tanpa min) pada `GET /admin/{users,branches,doctors,consent-texts,whatsapp}`.
- **`08-testing.md`:** pola bukti N+1 (pemanasan lalu bandingkan jumlah query); penjaga `kit-adoption-jalur-f2a.test.tsx`.
- **`11-glossary.md`:** tidak ada.

## Usulan untuk user (tidak dikodekan)

1. Atribut validasi `'search' => 'kata kunci'` di `lang/id/validation.php` kini mati; hapus saat T12.8.
2. `admin/whatsapp` memanggil `whatsapp-service` pada setiap ganti halaman atau cari (D-202 "tanpa cache"); bila terasa lambat, pertimbangkan reload parsial `only: ['deliveries', 'filters']` (butuh keputusan; tidak diubah).
3. Pencarian cabang pada `admin/doctors` sengaja tidak ada (chip cabang berbeda aktif/nonaktif per peran). Bila dibutuhkan, perlu keputusan aturan hasil yang cocok dengan chip yang tampil.
4. Role Select `admin/users` kini membawa `q` yang sedang berlaku, bukan teks yang belum dikirim; bila ingin membawa teks yang belum dikirim perlu mengubah `SearchField` (milik D).
5. Tombol "Hapus" pencarian dan nomor halaman tidak dikodekan (usulan D).

## Pemeriksaan penuh F2 (satu kali, kunci giliran `/tmp/toothfairy-f2.lock` didapat 19:06 dan dilepas, selesai 19:27 WIB)

Dijalankan pada `666903e` + catatan jalur (kode sama dengan merge `b71f67e`); log `storage/logs/orca/m12-f2a/f2-*.log`.

| Perintah | Hasil |
|---|---|
| `vendor/bin/pint --test` | lulus |
| `vendor/bin/phpstan analyse --memory-limit=1G` | 0 error (satu error anotasi `list<string>` diperbaiki lebih dulu di `666903e`) |
| `php artisan test -c phpunit.lane.xml --parallel --testsuite=Unit,Feature,Browser` | **5765/5765 lulus**, 47.408 assertion |
| `php artisan test --testsuite=Concurrency` (`phpunit.xml` asli, D-110) | 7/7 lulus, 440 assertion |
| `npm run check` | exit 1 hanya karena 2 peringatan lint di `whatsapp-service/src/{server,whatsapp-connection}.ts` (`no-redundant-type-constituents`; dependensi service tidak dipasang di worktree jalur M12, sama seperti catatan jalur D); 0 galat, seluruh 453 berkas terformat |
| `npm run types:check` | lulus |
| `npm run test` (Vitest) | 169 berkas, 1229/1229 lulus |

Tidak ada test flaky paralel pada run ini.

## Setelah F2: merge staging dan tipe `Paginated` (DRY dengan jalur F1)

Setelah F2, orchestrator memberi tahu F1 masuk `staging` dengan tipe bersama `components/paginated.ts` (`Paginated<T>`, `singlePage`). `staging` digabung ke `feature-m12f2a` tanpa konflik; tipe lokal `PaginatedRows<T>` (setara persis) diganti `Paginated<T>` pada lima berkas dan dihapus dari `admin-list-section.tsx` (perubahan tipe saja, tanpa perilaku). Diperiksa ulang: `types:check`, `npm run check` (format), Vitest penuh 180 berkas / 1271 lulus, `npm run build`, serta Pest sempit `tests/Feature/Admin` + empat Browser test admin: 1008/1008 lulus. F2 penuh **tidak diulang** (hanya perubahan tipe setelah F2). `Admin\SearchListRequest` (q maks 100, tanpa min) sengaja tetap milik F2a dan tidak memakai `App\Http\Requests\SearchListRequest` F1 (q min 2 maks 150) karena aturannya berbeda (disetujui orchestrator, Q1).
