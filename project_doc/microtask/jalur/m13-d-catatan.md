# Catatan jalur D (T13.4) — M13 [D-243, D-265]

Diisi **hanya** oleh worker jalur D, satu bagian per microtask. Isinya dituangkan ke dokumen bersama oleh jalur G (T13.7). Branch jalur: `feature/m13-d`; folder `feature-m12e1`, DB `toothfairy_poli_gigi_wt_m12e1`, port 8023.

Keputusan rancangan yang disetujui orchestrator (jawaban atas `ask` 1, `msg_d82e30aa81d6`): kolom dapat diurutkan `/staff/patients` = `name` saja; `/staff/change-requests` = `patient`, `requester`, `created`; kolom di luar whitelist = galat validasi; "Pilih {nama pasien}"; pindah tab status mereset urut/cari/halaman; header yang dibandingkan di test = judul kolom setelah menyaring kolom pilih; `PatientList`/`PatientTable`/`ChangeRequestTable` tetap komponen tipis.

---

## MT-T13.4-01 — `/staff/patients` ke Data Table

- **Branch:** `refactor/t13-4-01-pasien-data-table` (dari `feature/m13-d`), commit `21dc6d9`.
- **Berkas:** `app/Http/Requests/Staff/SearchStaffPatientsRequest.php` (`listSort()` + `rules()`), `app/Http/Controllers/Staff/PatientController.php` (hanya `index`: `apply()` menggantikan `orderBy('name')->orderBy('id')`), `resources/js/components/patients/{patient-table,patient-list}.tsx`, `resources/js/pages/staff/patients/index.tsx`; test: `tests/Feature/Patients/StaffPatientSortTest.php` (baru), `patient-table.test.tsx` (ditulis ulang), `pages/staff/patients/index.test.tsx`.
- **Rancangan:**
  - whitelist `['name' => 'name']`, `defaultOrder` = `name`, `id` (halaman tanpa `sort` berurutan persis seperti sebelumnya, dibuktikan `StaffPatientListTest` hijau tanpa perubahan);
  - **kolom "Kunjungan terakhir" sengaja tidak masuk whitelist** (D-128/D-132): mengurutkan menurut tanggal kunjungan akan membocorkan urutan data klinis pasien yang detailnya tidak boleh dilihat petugas; dibuktikan test (lihat bawah);
  - kolom bersyarat `can_view_clinical`: dua susunan kolom dengan referensi tetap di module scope (`PATIENT_COLUMNS`, `PATIENT_COLUMNS_WITH_LAST_VISIT`, disusun dari konstanta kolom yang sama); komponen memilih salah satunya, referensi tidak pernah dibuat ulang saat render;
  - `PatientTable` = `useDataTable` + `DataTable` (`getRowId` = id, `getRowLabel` = nama, `pagination.label` "Halaman daftar pasien"); `PatientList` tetap memegang total (`patient-count`), catatan `patient-no-detail-note`, dan keadaan kosong (dikirim lewat `emptyState`); `Pagination` manual dihapus; `SearchField` diganti `DataTableToolbar` (id, label, placeholder, `maxLength` 150, galat `q` sama);
  - sel besar dipecah (`PatientNameCell`, `PatientAccountCell`, `PatientActionCell`); penempatan sel ponsel dipindah dari `TableCell` ke `meta.cell` dengan nilai kelas yang sama; tombol/tautan walk-in dari jalur B (`auth.user.can_walk_in`) tidak diubah.
- **Bukti merah (TDD, `storage/logs/orca/m13-m12e1/red-*.log`):**
  - `php artisan test -c phpunit.lane.xml tests/Feature/Patients/StaffPatientSortTest.php` → `"result":"failed","tests":12,"passed":2,"failed":10` (sort diabaikan: `sort=last_visit` dkk. mengembalikan 200, bukan 422; `sort=name&direction=desc` urut menaik; tautan paginasi). Dua yang lulus sejak awal = jaring pengaman (tanpa `sort` tetap nama lalu id; direction tanpa sort diabaikan);
  - Vitest `patient-table.test.tsx` → `Tests 14 failed (14)` (bentuk props baru `Paginated` + `emptyState`; komponen belum Data Table);
  - Vitest `pages/staff/patients/index.test.tsx` → 1 gagal (urut + kotak pilih); test "Kunjungan terakhir tidak dapat diurutkan dan hanya ada bagi yang boleh baca klinis" lulus sejak awal (jaring pengaman, bukan merah).
- **Bukti hijau:** `php artisan test -c phpunit.lane.xml tests/Feature/Patients` → 387/387 (`green-patients-pest.log`); Vitest `components/patients` + `pages/staff/patients` → 9 berkas, 68 test (`green-patients-vitest.log`); `npm run types:check` dan `vp check` bersih.
- **Kebocoran urutan klinis:** test "urutan tidak membocorkan tanggal kunjungan klinis" (Superadmin tanpa hak baca klinis; tanggal kunjungan berlawanan dengan urutan nama → `sort=name` mengikuti nama, isi respons tidak memuat tanggal kunjungan; `sort=last_visit` → 422) dan dataset kolom ditolak (`last_visit`, `phone`, `account`, `medical_record_number`, `nik`, `password`).
- **Tanpa N+1:** test "urut kolom tidak menambah query per baris" (`sort=name&direction=desc`, 2 baris vs 20 baris dengan akun dan kunjungan, `preventLazyLoading` aktif): jumlah query sama. Test ini hijau sejak awal (urutan `name` tidak menambah query); dicatat jujur sebagai jaring pengaman.

## MT-T13.4-02 — `/staff/change-requests` ke Data Table

- **Branch:** `refactor/t13-4-02-permintaan-perubahan-data-table`, commit `80fd6a1` (+ `876c24e` untuk test Browser dan perbaikan `status`).
- **Berkas:** `app/Http/Requests/Staff/MedicalChangeRequestIndexRequest.php` (`listSort()` + `rules()`), `app/Http/Controllers/Staff/MedicalChangeRequestController.php` (hanya `index`), `resources/js/components/change-requests/change-request-table.tsx`, `resources/js/pages/staff/change-requests/index.tsx`; test: `tests/Feature/MedicalRecords/ChangeRequestSortTest.php` (baru), `change-request-table.test.tsx` (ditulis ulang), `change-request-table-kit.test.tsx` (props baru + satu kasus baru).
- **Rancangan:**
  - whitelist `patient` (subquery `patients.name` lewat `visits` → `medical_records`, di `orderBy`, tanpa join ke query utama dan tanpa `with` tambahan), `requester` (subquery `users.name`), `created` (`created_at`); `defaultOrder` = `created_at` desc, `id` desc (sama seperti sebelumnya);
  - kolom: Pasien (`patient`, dapat diurutkan; `RowOpenButton` + No. RM + `ExpandableText` catatan penolakan hanya status `rejected` dengan `review_note`), Field (Badge netral), Pengaju (`requester`), Waktu (`created`), Status (Badge `CHANGE_REQUEST_STATUS_TONE`); `meta.testId` mempertahankan `change-request-{id}-fields|requester|created|status`, `review-note` tetap di `div` dalam sel;
  - tab status tetap `Link` (pindah tab mereset urut/cari/halaman, perilaku sekarang); `DataTableToolbar` menggantikan `SearchField` dengan `url` = `index({query:{status}})` agar `status` selalu ikut dalam URL pencarian seperti sebelum migrasi; `sortQuery` dan tautan paginasi server membawa `status`/`q`;
  - **klik baris:** tombol nama tidak lagi punya `onClick` sendiri; klik tombol naik ke `onClick` baris sehingga mouse dan keyboard (Enter pada tombol) satu jalur. Penjaga lama `closest('button')` diganti `stopPropagation` pada pembungkus catatan penolakan supaya "Tampilkan selengkapnya" tidak membuka sheet (test baru). `SelectCell` jalur A sudah menghentikan klik kotak pilih;
  - `Pagination` manual dihapus (paginasi di dalam `DataTable`, `data-test` `change-request-pagination` dipertahankan); teks kosong per tab tetap lewat `emptyState`.
- **Bukti merah:** `ChangeRequestSortTest` → `"result":"failed","tests":17,"passed":6` (11 gagal: tiga kolom × dua arah tidak mengurutkan, lima kolom di luar whitelist menghasilkan 200, tautan paginasi tanpa urutan); enam yang lulus sejak awal = urutan bawaan, asisten hanya pengajuannya sendiri, dan tiga uji N+1 (jaring pengaman). Vitest `change-request-table*.test.tsx` → `Tests 17 failed (17)` (props baru). Log: `red-change-requests-pest.log`, `red-change-requests-vitest.log`.
- **Bukti hijau:** Pest `ChangeRequestSortTest` + `ChangeRequestSearchTest` → 20/20 (`green-change-requests-pest.log`); Vitest `components/change-requests` + `pages` + `components/patients` → 22 berkas, 126 test; `types:check` dan `vp check` bersih.
- **Tanpa N+1:** uji tiga kolom urut, data 21 baris dengan relasi (pasien, kunjungan, pengaju): jumlah query halaman 1 (20 baris) = halaman 2 (1 baris).

## MT-T13.4-04 nomor HP satu baris

Keputusan USER 23 Nov 2026: di tabel Pasien layar lebar nomor HP selalu satu baris (sebelumnya terbagi dua baris "0800 0000 / 0305" pada 1440px karena kolom pilih menyempitkan kolom lain; pengamatan di bagian "Bukti Browser dan responsif").

- **Branch:** `fix/t13-4-04-nomor-hp-satu-baris` (dari `staging` 21b5966).
- **Berkas:** `resources/js/components/patients/patient-table.tsx` (satu kelas `md:whitespace-nowrap` pada `meta.cell` kolom Nomor HP; kelas statis Tailwind, tanpa nilai baru), `patient-table.test.tsx` (satu test baru).
- **Bukti merah:** Vitest `patient-table.test.tsx` → `1 failed | 14 passed`: `expected 'md:table-cell md:h-12 md:px-2 md:py-3…' to contain 'md:whitespace-nowrap'` (`storage/logs/orca/m13-m12e1/red-nomor-hp.log`).
- **Bukti hijau:** Vitest `components/patients` + `pages/staff/patients` → 9 berkas, 69 test; Pest `tests/Feature/Patients` + Browser `StaffPatientIndexTest` → 393/393; `types:check` bersih; `npm run check` 0 galat (2 peringatan `whatsapp-service` yang sama seperti di F2 jalur D, tidak disentuh).
- **Ukuran (Playwright, build produksi, `php artisan serve --port=8023`, dokter dan asisten uji, `shots-hp-report.json`, potret `shots/hp-{dokter,asisten}-{390,768,1440}.png`):** jumlah baris teks sel Nomor HP = 1 pada semua baris di 390, 768, dan 1440; `scrollWidth <= innerWidth` di ketiga lebar; semua tautan "Lihat" (12 per halaman) berada di dalam viewport; tidak ada sel dengan isi meluap. Layout daftar ponsel (390px) tidak berubah (kelas `md:` saja).
- **Pengamatan (tidak diubah):** pada 768px kolom Akun menyempit sehingga nama akun dan nomor HP akun terbagi beberapa baris; ini sudah begitu sebelum perubahan dan di luar keputusan user.
- **Test lama yang berubah:** tidak ada.
- **Kebutuhan perubahan dokumen:** tidak ada (detail tampilan; `design/06` baris pasien sudah menyebut Nomor HP).

## Test lama yang berubah — lama → baru + dasar

Semua D-267 (b); harapan perilaku (isi sel, badge, aksi, `data-test`, urutan, paginasi, pencarian) **tidak dilonggarkan**.

| Test | Lama → baru | Dasar |
|---|---|---|
| `patient-table.test.tsx` | `<PatientTable patients={[…]} showLastVisit />` tanpa mock Inertia → `PatientTable` menerima `patients: Paginated`, `showLastVisit`, `emptyState`, dengan mock `router`/`usePage`/`Link` (pola `data-table.test.tsx`); daftar judul kolom = `getAllByRole('columnheader').map(textContent)` → judul kolom setelah menyaring kolom pilih (nama aksesibel "Pilih semua baris di halaman ini"; judul sortable dibaca dari tombolnya karena `th` memuat tombol dan teks ponsel); isi sel, tautan, "Detail tidak tersedia", `data-slot` tabel dan baris identik | D-267 b, D-265 |
| `pages/staff/patients/index.test.tsx` | mock `usePage` hanya `props` → juga `url`; `router.get` dipantau; `renderPage` menerima `canViewClinical`; semua kasus lama tidak diubah isinya | D-267 b |
| `change-request-table.test.tsx` | `<ChangeRequestTable changeRequests={[…]} onOpen />` → `changeRequests: Paginated`, `emptyState`, mock Inertia; header `thead th` textContent → judul kolom tanpa kolom pilih (sama seperti di atas); kasus klik: tombol nama dan sel pengaju memanggil `onOpen(9)` dua kali (tetap, kini lewat klik baris) | D-267 b, D-265 |
| `change-request-table-kit.test.tsx` | props baru + mock Inertia; kasus lama (tabel kit, `Button` kit, "Tampilkan selengkapnya") tidak berubah | D-267 b |
| `tests/Browser/StaffPatientIndexTest` (kasus keyboard "alur keyboard saja") | Tab dari "Cari" langsung ke tautan nama → tiga perhentian tambahan berurut DOM sebelum tautan nama: "Pilih semua baris di halaman ini", tombol "Urutkan Pasien", "Pilih Siti Aminah" (masing-masing dicek cincin fokus), lalu tautan nama dan "Lihat" seperti semula | D-267 b (kolom pilih dan tombol urut menambah perhentian Tab; harapan "keyboard mencapai nama lalu Lihat, Enter membuka detail, cincin fokus terlihat" tidak dilonggarkan) |

Tidak ada test yang dihapus, dimatikan, atau dilewati. `StaffChangeRequestsIndexTest`, `StaffOperationalListsTest` (kasus change-requests, termasuk `assertQueryStringHas('status','pending')` setelah cari), dan `ControlSizeCleanupTest` (kasus pasien) hijau **tanpa** perubahan. Bila `url` toolbar tidak membawa `status`, kasus `StaffOperationalListsTest` gagal (`status` hilang dari URL setelah cari); itu sebabnya toolbar memakai `index({ query: { status } })`.

## Bukti Browser dan responsif (Playwright terhadap `php artisan serve --port=8023`, build produksi)

Data: dokter uji (`6285550000001`) dengan 27 pasien beserta akun, 27 permintaan menunggu, 18 selesai (sebagian Ditolak dengan catatan panjang), 3 pasien praktik lain; asisten uji (`6285550000002`) tanpa hak klinis. Potret: `storage/logs/orca/m13-m12e1/shots/*.png` (tidak masuk git); laporan angka: `shots-report.json`, `aria-sort-report.json`.

- **Tanpa scroll horizontal** (`scrollWidth <= innerWidth`): lulus di 390 / 768 / 1440 untuk pasien (dokter, asisten, tanpa detail) dan permintaan perubahan (menunggu, selesai).
- **390px:** `Select` "Urutkan menurut" tampil, tombol urut di judul tersembunyi; kotak pilih baris 44×44; klik kotak pilih pada permintaan perubahan tidak membuka sheet (`dialog` = 0, ringkasan "1 dari 20 baris dipilih"); klik sel baris membuka sheet (`dialog` = 1).
- **≥768px:** tombol urut tampil (Pasien untuk pasien; Pasien, Pengaju, Waktu untuk permintaan perubahan; kolom lain tanpa tombol); kotak pilih 40×40; `aria-sort` benar: siklus klik Pasien/Waktu → `none` → `ascending` → `descending` → `none` dengan URL `?sort=…&direction=…` lalu kembali bersih; `status` terbawa.
- **Kolom bersyarat:** akun asisten (`can_view_clinical=false`) tanpa kolom Kunjungan terakhir; dokter dengan kolom itu dan tanpa tombol urutnya.
- **Fokus keyboard (Tab dari "Cari"):** Pilih semua → Urutkan {judul} → Pilih {nama} → tautan nama → Lihat (pasien); Pilih semua → Urutkan Pasien/Pengaju/Waktu → Pilih {nama} → Lihat permintaan (permintaan perubahan); semua perhentian beralur `outline` solid 2px `rgb(201, 69, 0)` (= `--ring`).
- **Pengamatan (tidak diubah):** pada 1440px nomor HP di tabel pasien terbagi dua baris ("0800 0000 / 0305") karena kolom pilih mengurangi lebar; belum dibandingkan dengan `staging` sebelum migrasi. Bila dianggap masalah, perlu keputusan (mis. `whitespace-nowrap` pada `meta.cell` kolom Nomor HP), tidak saya kodekan (YAGNI).
- **Sinkron `staging`:** `git merge --no-ff staging` (28d74a0, perbaikan `aria-sort` mengikuti URL jalur A) dilakukan sebelum pengujian `aria-sort`; tanpa konflik.

## Kebutuhan perubahan dokumen (untuk jalur G, T13.7)

- **`design/06-screens.md`:** baris `staff/patients/index`: tabel kini Data Table (urut menurut Pasien, pilih baris, ringkasan "n dari m baris dipilih", paginasi di dalam tabel; "Kunjungan terakhir" tidak dapat diurutkan karena data klinis); baris `staff/change-requests/index`: urut menurut Pasien, Pengaju, Waktu; pilih baris.
- **`design/04-components.md`:** tidak ada perubahan di §7.1a; contoh Data Table dengan tab status berupa tautan (`url` toolbar membawa `status`) dan kolom bersyarat (dua susunan kolom berreferensi tetap) dapat disebut di §7.1a.
- **`03-system-design.md` §2.2:** kontrak query `staff/patients` (`sort=name`, `direction`) dan `staff/change-requests` (`sort` ∈ `patient|requester|created`, `direction`); props tidak berubah. **Kata "422" harus diganti "galat validasi":** untuk permintaan browser/Inertia GET Laravel mengalihkan balik dengan galat sesi (302, `errors.sort`), 422 hanya untuk permintaan JSON (dibuktikan test kedua jenis).
- **`06-code-style.md` §B7a dan `D-265`:** sama; kolom data klinis tidak boleh masuk whitelist urut (contoh: Kunjungan terakhir).
- **`08-testing.md`:** tambahkan baris jalur D di §4 (M13): `StaffPatientSortTest`, `ChangeRequestSortTest`, Vitest `patient-table`, `change-request-table`, `change-request-table-kit`; bukti merah/hijau di atas; catat perubahan test D-267 b di tabel "lama → baru" (daftar di atas).
- **`07-security.md`:** satu kalimat: urut kolom `staff/patients` terbatas pada identitas (`name`) agar urutan tidak membocorkan data klinis (D-128/D-132).
- **`design/07-ux-writing-accessibility.md` §5:** perhentian Tab sebelum tautan baris bertambah (kotak pilih, tombol urut) di halaman Data Table.
- `05`, `04-erd`, `11-glossary`: tidak ada perubahan.

## Usulan dan pertanyaan untuk user (tidak dikodekan)

- Lebar kolom Nomor HP pada tabel pasien di desktop (pengamatan di atas).
- Pindah tab status mereset urut/cari (perilaku lama dipertahankan); bila user ingin urut ikut terbawa saat pindah tab, itu perubahan perilaku tersendiri.
- Tidak ada penyimpangan dari rancangan yang disetujui.

## F2 jalur D

Dijalankan 23 Nov 2026 (13:28–13:39) pada `feature/m13-d` setelah `staging` terbaru (hanya `10-decision-log.md`) digabung, dengan kunci `/tmp/toothfairy-f2.lock`. Log: `storage/logs/orca/m13-m12e1/f2-*.log`.

- Perbaikan tambahan **MT-T13.4-03** (branch `fix/t13-4-03-closure-urut-void`, commit `59e5e95`): F2 pertama gagal di PHPStan (3 galat `argument.type`) karena `listSort()` memakai `fn` yang mengembalikan Builder, sedangkan `ListSort` meminta closure `void` (`@param Closure(...): void`). Closure `defaultOrder` dan kolom `patient`/`requester` diubah menjadi closure `void`; perilaku sama. Tidak ada test yang berubah.
- `vendor/bin/pint --test` → lulus. `vendor/bin/phpstan analyse --memory-limit=1G` → 0 galat.
- `php artisan test -c phpunit.lane.xml --parallel --testsuite=Unit,Feature,Browser` → 5966/5966 lulus (49453 assertion). `--testsuite=Concurrency` → 7/7 lulus.
- `npm run types:check` → bersih. `npm run test` (Vitest) → 198 berkas, 1482 test lulus.
- `npm run check` → 0 galat, 568 berkas; **keluar kode 1** karena 2 peringatan lint di `whatsapp-service/src/{server,whatsapp-connection}.ts` (`no-redundant-type-constituents` pada `Buffer`/`NodeJS.Timeout`). Penyebab dugaan (belum dibuktikan): `whatsapp-service/node_modules` tidak dipasang di worktree jalur ini (jalur M13 tidak menyentuh service WhatsApp, langkah 0 tidak menjalankan `npm --prefix whatsapp-service ci`). Berkas itu tidak diubah jalur D.
