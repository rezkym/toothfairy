# Catatan jalur J — M12 T12.8b (dokumen sistem, backend, dan test) [D-243, D-252..D-263]

Dikerjakan oleh worker jalur J, **hanya dokumen** (tanpa kode, test, migrasi, atau perintah artisan; `route:list` tidak dijalankan, route dibaca dari `routes/staff.php`). Branch dokumen `docs/t12-8b-dokumen-sistem` dari `feature-m12j` (dasar `staging` `4c2f632`; `staging` tidak punya commit baru saat mulai). Jalur I (dokumen desain) dan jalur H (menu bersarang, kode) berjalan bersamaan dan tidak disentuh.

Berkas yang diubah: `03-system-design.md`, `04-erd.md`, `05-backend-schema.md`, `06-code-style.md`, `07-security.md`, `08-testing.md`, `11-glossary.md`, `README.md`, `02-trd.md`. **Tidak diubah:** `01-prd.md`, `10-decision-log.md`, `09-implementation-plan.md`, `microtask/README.md`, kode, test, `DESIGN.md`, `design/*`. Tidak ada keputusan baru ditulis.

## 1. Temuan audit (berkas:baris awal → perbaikan)

Nomor baris adalah baris **sebelum** perubahan (`4c2f632`).

| Berkas:baris awal | Pernyataan usang | Perbaikan |
|---|---|---|
| `05-backend-schema.md:21` | Daftar tabel tanpa hard delete tidak memuat tabel periodontal | `periodontal_measurements` ditambahkan [D-253] |
| `05:467` | `surface` hanya `ToothSurface` | `ToothSurface` atau `AdditionalToothSurface` lewat `ToothSurfaceCast`; aturan gigi depan untuk kelas 4 |
| `05` §4.8.7 (setelah baris 478) | Tidak ada tabel periodontal dan preferensi jenis gigi | §4.8.7a `periodontal_measurements` dan §4.8.7b `patient_dentition_preferences` (kolom, tipe, indeks, FK `restrictOnDelete`, `superseded_at`, transaksi replace-set, batas umur 6/13, kunci baris pasien) |
| `04-erd.md:168` (diagram), `:254` (relasi kunci) | ERD klinis tanpa kedua tabel | Relasi Visit/Patient/User → ukuran periodontal, Patient → preferensi, entitas dengan kolom, enam baris di tabel relasi kunci |
| `11-glossary.md:181`, `:186–222` | Enum `AdditionalToothSurface`, `PeriodontalSite`, `Dentition` tidak ada; warna kondisi masih "garis 4px di tepi bawah" | Baris §5.4; §6.1a, §6.4 (situs, kedalaman poket, resesi, penanda, batas gusi/dasar poket), §6.5 (jenis gigi), §6.6 (tampak, layar detail, panel probing, kolom gigi/slot chip/baris titik); §2 (ukuran periodontal, jenis gigi, riwayat `superseded_at`, kunjungan terakhir, kolom cari/`q`); §6.2 warna kondisi = titik di chip [D-263] |
| `03-system-design.md:89`, `:148`, `:1298` | Pohon folder tanpa `Periodontal/`, `Casts/`, controller baru, request pencarian, `ListPagination`, `ListSearch`, `DentitionSuggestion`, `PeriodontalMeasurements`, `ListBranches/ListConsentTexts/ListDoctors/ListWhatsappDeliveries`; §2.3 menyebut `odontogram-chart`, `tooth-button`, `tooth-condition-dialog` dan tidak menyebut `ui/table`, `ui/pagination`, `search-field`, `expandable-text` | Pohon dan §2.3 diperbarui |
| `03:265`, `:274` | Body odontogram hanya `ToothSurface`; komponen odontogram lama | Permukaan tambahan + 422 gigi belakang; daftar komponen diberi catatan `[diubah M12]` |
| `03` setelah `:279` | Tidak ada kontrak dua `PUT` baru, props `odontogram_detail`/`odontogram_dentition`, kunci pasien, D-258 | Butir "Kontrak periodontal dan jenis gigi" (route, body, Action, izin, audit, props, portal pasien, tipe TS, tampilan) |
| `03:1446` | §5.4 tanpa data periodontal | Satu kalimat: izin sama, tanpa change request, pengajuan perubahan periodontal belum diputuskan [D-253] |
| `03:304`, `:321–:343` (daftar kontrol), `:323`, `:325`, `:335`, `:341` | Lampiran/kontrol/riwayat "tanpa pagination" dan array biasa | Paginator Resource pada tab aktif, `filters.q`, kolom cari per daftar [D-255] |
| `03:560–:565` | `/staff/patients` "belum mencari", maks 20 baris tanpa pagination, array langsung, kolom Kunjungan terakhir "belum dikirim" (D-133 butir 3 dan 5) | Tabel langsung berpaginasi, `{data, links, meta}`, `last_visit` (scope baca klinis), `can_view_clinical`; show dengan `?tab=&q=&page=` |
| `03:207` | Props `admin/whatsapp` "delapan key", `deliveries` 10 baris | Sembilan key (`filters`), `deliveries` paginator 20 per halaman, cari kode galat/label status |
| `03:964`, `:977`, `:978` | `admin/users?search=`, `filters.search` | `q`; `links` di samping `pagination` |
| `03:803`, `:813`, `:834`, `:905`, `:919`, `:1016`, `:1171`, `:1192`, `:250`, `:394`, `:404`, `:687` | Daftar admin/operasional tanpa pagination, tanpa `q` | Setiap halaman: paginator `{data, links, meta}`, nama halaman paginator, `filters.q`, kolom cari, urutan di SQL; `new_version_target_id`; `ListBranches/ListDoctors/...` |
| `06-code-style.md:296`, tidak ada aturan pencarian | Aturan DRY pencarian dan paginasi belum ada | §B7a (`ListPagination`, `ListSearch`, keluarga `SearchListRequest`, bentuk props, urutan, N+1) |
| `06:400` (§C2) | `style` hanya `--condition-color` | Tambah pengecualian D-261 butir 2 (`--odo-*`), kit dipakai (`ui/table`, `ui/pagination`, `search-field`, `expandable-text`), pengecualian native D-261 butir 4, penjaga `kit-adoption-jalur-*` |
| `06:432–:433` (§C6) | "tanpa gradasi, tanpa `backdrop-blur`" dan token tema lama | Gradasi/kaca/bayangan hanya lewat token [D-252]; `dark:` tetap dilarang [D-17]; pola `text-(length:--odo-…)`; `odontogram.css` |
| `06:493` (F3) | Checklist tanpa kit dan daftar | Dua butir ditambah |
| `07-security.md:139` (§5), `:233` (§7), `:244` | Tidak ada kontrol kolom cari, kunjungan terakhir, audit periodontal/jenis gigi, izin dua endpoint | Baris "Kolom cari daftar lain [D-255]", tambahan baris Halaman Pasien petugas, baris audit `patients`/`medical-records`, paragraf "Hasil verifikasi T12.2" |
| `08-testing.md:165`, `:184`, `:700`, `:1281`, `:2538`, `:2671`, `:2689` | Tidak ada pola test M12; entri lama (dialog kondisi, search-first, garis 4px) tampil seolah berlaku | §3a (7 pola); blok §4 "Jalur M12" (test baru per area, test dihapus, harapan berubah lama → baru + D-xx, flaky paralel + cara serial); catatan `[diubah M12]` di tiga entri lama; satu baris §5A (ukuran tombol gigi, D-263); catatan §6 |
| `README.md:17`, `:21`, riwayat | Indeks berhenti di M11; "225 microtask untuk 98 tiket" | M0–M12, 250 microtask (sumber `microtask/README.md`), baris `microtask/jalur/`, riwayat 2026-11-22 |
| `02-trd.md:144` | Tidak menyebut komponen kit baru | `ui/table`, `ui/pagination` (kode di repo, tanpa paket baru; `package.json`/`composer.json`/lock tidak berubah `5ce0849..4c2f632`) |

Pernyataan yang **dicek dan tidak usang** (tidak diubah): `02-trd.md` (mode terang D-17, daftar paket), `07-security.md` baris pencarian walk-in (D-128 tidak berubah), `08-testing.md` §5A baris "tidak ada kelas `dark:`" (`rg "dark:" resources/js` kosong; D-17 berlaku), `03` baris 556 (pencarian walk-in dan akun tetap maks 20, tanpa pagination, D-128).

**Bukti `rg` setelah perbaikan** (`project_doc/{02,03,04,05,06,07,08,11}*.md` dan `README.md`): kosong untuk `?search=`, `search-first`, `PER_PAGE = 20`, `tanpa gradasi`, `backdrop-blur` sebagai larangan, dan "hanya `ToothSurface`" pada `surface`. Sisa kecocokan yang disengaja: (a) nama `tooth-button`, `tooth-condition-dialog`, `odontogram-chart` dan frasa "belum mencari", "garis 4px" hanya di **catatan `[diubah M12 …]`** dan di entri log tiket lama `08-testing.md` (MT-T4.10-02, MT-T6.5-02, MT-T8.6-06) yang memang mencatat kejadian saat itu, masing-masing diberi catatan penunjuk ke keadaan terkini; (b) `ToothSurface` + "atau" `AdditionalToothSurface` pada `05:467` dan `03:271`; (c) frasa "tanpa pagination" tersisa hanya untuk objek yang memang tidak berpaginasi (walk-in D-128, `staff/visits/show`, `admin/tooth-conditions`, `patient/family-members`, panel notifikasi).

## 2. Tabel verifikasi: yang ditulis → bukti kode

| Dituliskan di dokumen | Dibuktikan oleh |
|---|---|
| `periodontal_measurements`: kolom, tipe (`tinyInteger` bertanda untuk `recession_mm`, `unsignedTinyInteger` untuk kedalaman), default boolean false, `superseded_at`, FK `restrictOnDelete`, indeks `(visit_id, superseded_at)` dan `(patient_id, tooth_number)` | `database/migrations/2026_11_20_100000_create_periodontal_measurements_table.php` |
| `patient_dentition_preferences`: `patient_id` unique, `dentition` `string(10)` nullable, `set_by_user_id`, FK `restrictOnDelete` | `database/migrations/2026_11_20_120000_create_patient_dentition_preferences_table.php` |
| `surface` `string(20)` nullable, FK `odontogram_entries` `restrictOnDelete` | `database/migrations/2026_11_12_013014_create_odontogram_entries_table.php:13–19` |
| Enum `PeriodontalSite` (6 nilai, label rahang atas/bawah), `Dentition` (label Permanen/Susu/Campuran), `AdditionalToothSurface` (5 nilai, label, `isAnteriorOnly`, `appliesTo`) | `app/Enums/{PeriodontalSite,Dentition,AdditionalToothSurface}.php` |
| Cast `ToothSurfaceCast` menerima kedua enum; `OdontogramEntry` memakainya | `app/Casts/ToothSurfaceCast.php`, `app/Models/OdontogramEntry.php:19–23`; satu-satunya berkas di `app/Casts` |
| Validasi `surface` menerima nilai kedua enum; kelas 4 ditolak pada gigi belakang; pesan `odontogram_surface_not_applicable` | `app/Support/OdontogramEntries.php:34, 66–72, 118–127`; `lang/id/medical-records.php:12` |
| `FdiTooth::numbers()` (permanen + susu), `isAnterior` (posisi 1–3) | `app/Support/FdiTooth.php:47–55` |
| Batas kedalaman 0–12, nilai 13 = ">12 mm", resesi −5..12 | `app/Support/PeriodontalMeasurements.php` (konstanta `PROBING_DEPTH_*`, `RECESSION_*`) |
| Batas umur 6 dan 13, umur di zona cabang, tanggal lahir kosong → null | `app/Support/DentitionSuggestion.php` |
| Relasi `Visit::periodontalMeasurements()` (aktif, urut `tooth_number` lalu `id`), `Patient::dentitionPreference()`, scope `active()` | `app/Models/Visit.php:125–129`, `app/Models/Patient.php:89–93`, `app/Models/PeriodontalMeasurement.php` |
| Dua route, nama, middleware `can:updateOdontogram`, `whereIn('tooth', FdiTooth::numbers())` | `routes/staff.php:41–42` |
| Controller, FormRequest (aturan `sites`, `distinct:strict`, `dentition` `present`), Action (transaksi, kunci kunjungan lalu baris pasien, `superseded_at`, `insert()`, audit) | `app/Http/Controllers/Staff/{PeriodontalController,PatientDentitionController}.php`, `app/Http/Requests/Staff/{SavePeriodontalToothRequest,SetPatientDentitionRequest}.php`, `app/Actions/Periodontal/{SavePeriodontalTooth,SetPatientDentition}.php` |
| Delegasi asisten (`delegationContext`: `delegation_ids`, `giver_user_id`) | `app/Actions/MedicalRecords/SaveOdontogram.php:68–81` |
| Props `odontogram_detail`, `odontogram_dentition` (bentuk, `limits`, `can.update`, eager loading) | `app/Http/Resources/{OdontogramDetailResource,OdontogramDentitionResource}.php`; `app/Http/Controllers/Staff/VisitController.php:43–48` |
| Portal pasien: `odontogram_detail` hanya bila odontogram terlihat, `canUpdate: false` | `app/Http/Controllers/Patient/VisitHistoryController.php:49–68` |
| Audit `save_periodontal` (properties, label), `update_patient_dentition` (restricted, tanpa info) | `app/Actions/Periodontal/*.php`, `lang/id/audit-log.php:91`, `app/Http/Resources/AuditLogResource.php:50, 57` |
| `ListPagination::PER_PAGE = 20`; `ListSearch::pattern()/apply()` | `app/Support/ListPagination.php`, `app/Support/ListSearch.php` |
| `SearchListRequest` (0–100, `term()`, `REQUIRED`), `PatientSearchListRequest` (2–150, pesan "Ketik minimal 2 huruf."), `Admin\PagedSearchListRequest` (+`page`) | `app/Http/Requests/{SearchListRequest,PatientSearchListRequest}.php`, `app/Http/Requests/Admin/PagedSearchListRequest.php` |
| `staff/patients/index`: `filters`, `can_view_clinical`, `patients` paginator, `last_visit` hanya bila berhak klinis, `can_view_detail` satu `whereIn`, gerbang `searchForStaff` | `app/Http/Controllers/Staff/PatientController.php:38–54` (index), `:76–99` (show), `app/Http/Resources/StaffPatientListResource.php`, `app/Http/Requests/Staff/{SearchStaffPatientsRequest,SearchWalkInPatientsRequest}.php` |
| `staff/patients/show`: `?tab=` (`summary`, `visits`, `files`, `follow-ups`), daftar hanya tab aktif, props tambahan | `app/Http/Controllers/Staff/PatientController.php:76–106`, `app/Http/Requests/Staff/ShowStaffPatientRequest.php` |
| `patient/visits/index`, `patient/follow-ups/index`: paginator, `filters.q`, kolom cari | `app/Http/Controllers/Patient/{VisitHistoryController,FollowUpController}.php`, `app/Http/Resources/PatientFollowUpResource.php:41` |
| Props `admin/users` (`q`, `links`), `admin/audit-log` (`links`), `admin/branches`, `admin/doctors`, `admin/consent-texts/index` (`new_version_target_id`), `admin/whatsapp` (sembilan key), `admin/tooth-conditions` (tanpa pagination) | `app/Http/Controllers/Admin/{UserController:37–44,AuditLogController:25–32,BranchController:24–26,DoctorController:33–35,ConsentTextController:26–29,WhatsappConnectionController:46–56,ToothConditionController:24}.php`, `app/Actions/Admin/{ListBranches,ListDoctors,ListConsentTexts,ListWhatsappDeliveries}.php` |
| Halaman operasional: nama halaman paginator (`delegations_page`, `requests_page`, `my_delegations_page`, `my_requests_page`, `assistants_page`, `invites_page`, `schedules_page`, `exceptions_page`), kolom cari | `app/Http/Controllers/Staff/{DelegationController,AssistantInviteController,PracticeScheduleController,SessionController,AppointmentApprovalController,MedicalChangeRequestController}.php` (`ListSearch::apply`, `paginate(..., pageName:)`) |
| Komponen kit baru `ui/table`, `ui/pagination`, `search-field`, `expandable-text`, `paginated.ts`, `list-search.ts` | `ls resources/js/components` (`ui/table.tsx`, `ui/pagination.tsx`, `search-field.tsx`, `expandable-text.tsx`, `paginated.ts`, `list-search.ts`) |
| Token tema (`bg-app`, `bg-primary-gradient`, `bg-tab-strip`, `--glass*`, `--shadow-*`, `--radius-sheet`, `--radius-tab-strip`, `--white`); `app.css` mengimpor `odontogram.css`; `backdrop-blur` dipakai di empat berkas | `resources/css/app.css:7, 21–40, 83–85, 124, 187–189, 202–247`; `rg backdrop-blur resources/js` (notification-bell, patient-bottom-nav, tooth-detail-header, ui/sidebar) |
| Label UI situs, penanda, tab "Kedalaman poket"/"Resesi", legenda garis, nama tampak, "Kembali otomatis", "Jenis gigi" | `resources/js/components/odontogram/{periodontal-data.ts:70–73, probing-entry-controls.tsx:16–17, line-guide-items.ts, tooth-detail-views.ts, odontogram-dentition-bar.tsx:56, dentition.ts}`, `components/visits-history/patient-visit-odontogram.tsx:90` |
| Daftar test baru dan test yang diubah/dihapus | `git diff --name-status 5ce0849..4c2f632 -- tests 'resources/js/**/*.test.tsx'` (A, M, D); nilai `DESIGN_FOCUS_RING` `#C94500` di `tests/Pest.php:37` |
| Tidak ada paket baru | `git diff 5ce0849 4c2f632 --stat -- package.json composer.json composer.lock package-lock.json` kosong |
| Kedua enum/cast/tabel tidak memengaruhi `odontogram.surfaces` props | `app/Http/Resources/StaffOdontogramResource.php` (`surfaces` hanya `ToothSurface::cases()`) |

## 3. Rujukan silang yang dicek

- Penomoran bagian **tidak diubah**: hanya subbagian baru (`05` §4.8.7a/§4.8.7b; `11` §6.1a, §6.4–§6.6; `06` §B7a; `08` §3a). Rujukan lama ke `11` §6.2, §6.3, `05` §4.8.7, `08` §3, §4, §5A, §6 tetap menunjuk isi yang sama (`rg` terhadap `§6.2`, `§4.8.7`, `§3` di `project_doc`, di luar `microtask/`).
- Rujukan baru yang dibuat dan diperiksa ada tujuannya: `05` → `glossary §6.1a`, `§6.4`; `06` → `08 §3a`, `§B7a`; `03` → `05 §4.8.7a`, `glossary §6.4–§6.6`, `07 §7`, `08 §3a`; `07` → `§7`, `08 §4`; `08` → `§3a`, `§4 "Test flaky saat paralel"`.
- `design/04-components.md:452` (milik jalur I) masih menulis "44×44 ponsel, 40×40 tablet/desktop"; `design/*` tidak saya ubah (lihat §5).

## 4. Ringkasan perubahan per berkas

| Berkas | Perubahan |
|---|---|
| `05-backend-schema.md` | §1 butir 7; §4.8.7 kolom `surface`; §4.8.7a dan §4.8.7b baru |
| `04-erd.md` | Relasi, entitas, enam baris relasi kunci |
| `11-glossary.md` | §2 lima istilah; §5.4 tiga enum; §6.1a; §6.2 warna kondisi; §6.3 `numbers()`/`isAnterior`; §6.4–§6.6 |
| `06-code-style.md` | §B7a baru; §C2 (style D-261, kit, native D-261, penjaga); §C6 (tema D-252, token odontogram); §F3 dua butir |
| `03-system-design.md` | Pohon folder; kontrak periodontal/jenis gigi; props daftar pasien/riwayat/kontrol/lampiran; props admin dan operasional; §2.3 komponen; §5.4 |
| `07-security.md` | Baris §5 (halaman Pasien, kolom cari); baris audit §7; paragraf hasil verifikasi T12.2 |
| `08-testing.md` | §3a; blok §4 "Jalur M12"; catatan pada tiga entri lama; baris §5A; catatan §6 |
| `README.md`, `02-trd.md` | Indeks, riwayat, satu baris TRD |

Commit per berkas dengan format `docs(<berkas>): …`; dua pengecualian jujur: `README.md` dan `02-trd.md` dalam satu commit, dan `05-backend-schema.md` mendapat satu perbaikan rujukan (`§6.3` → `§6.4`) yang ikut masuk di commit `11-glossary.md`.

## 5. Sisa `[VERIFIKASI]` dan `[TERBUKA]`

1. **[VERIFIKASI] Definisi klinis resesi** (`11-glossary.md` §6.4): kalimat "positif = tepi gusi bergeser ke arah akar dari batas email–sementum; negatif = di sisi mahkota" berasal dari catatan jalur B, bukan dari D-xx. Belum ditinjau dokter klinik.
2. **[VERIFIKASI] Cakupan pengecualian native** (`06` §C2): D-261 butir 4 hanya menyebut pil jenis gigi, pengalih rahang, dan tombol gigi. Catatan jalur E2 melaporkan `<label>` native tambahan pada kartu radio/checkbox (`tooth-condition-cards.tsx`, `tooth-surface-picker.tsx`, `probing-entry-controls.tsx`) dengan alasan sama. Perlu konfirmasi user apakah termasuk. Tertulis di `06` sebagai `[VERIFIKASI]`.
3. **[VERIFIKASI] Angka total test/suite** (`08` §4): angka di blok M12 adalah angka per jalur saat jalur selesai; total terkini `staging` (Pest, Vitest) belum dihitung ulang untuk dokumen ini (kewajiban F2 orchestrator).
4. **[VERIFIKASI] D-17 dan D-252:** D-252 menyebut D-17 "pada bagian yang bertentangan". Tidak ada pertentangan untuk mode terang (kode tanpa `dark:`; `AppearanceRemovedTest` masih berlaku), jadi `06` §C6 mempertahankan larangan `dark:` dan hanya mencabut larangan gradasi/kaca/bayangan. Mohon dikonfirmasi bila maksud D-252 berbeda.
5. **[TERBUKA] Menu bersarang (D-259, D-262) dan D-260:** `03-system-design.md` memuat ±29 sebutan menu/sidebar/bottom nav (mis. grup "Dokter" → "Asisten", item "Kontrol") yang menggambarkan menu sebelum jalur H. Tidak saya ubah karena kode jalur H belum di `staging`; perlu putaran T12.8 berikutnya setelah H merge (juga `08-testing.md` untuk test `app-sidebar`).
6. **[TERBUKA] Usulan jalur lain yang belum diputuskan dan tidak dituangkan sebagai keputusan:** tombol "Hapus" pencarian, nomor halaman dengan elips, header tabel menempel (D, F1, F2a); daftar baris tab/riwayat dijadikan tabel (F1 Q4, keputusan orchestrator "user dapat mengubah"); makna ganda "—" pada Kunjungan terakhir (F1); atribut validasi mati `search` di `lang/id/validation.php` (F2a, berkas kode bersama); reload parsial `admin/whatsapp` (F2a); `Popover` kit untuk lonceng (A); komponen tab-pil kit (A, F2b); `ExpandableText` menerima `className`/jeda baris (F2b); `IndexAuditLogRequest` `causer` memakai angka 100 literal dan `walk-in-patient-field` memegang `SEARCH_MIN_LENGTH` sendiri (G); seragamkan bentuk paginasi `admin/users`/`audit-log` ke `{data, meta, links}` (G, kini tercatat sebagai pengecualian di `06` §B7a).
7. **[TERBUKA] Teks tampilan baru** (placeholder/label cari, label paginasi, kalimat kosong) ada di catatan jalur D/F1/F2a/F2b; menjadi bagian `design/07` (jalur I), bukan dokumen sistem.

## 6. Pertentangan dengan PRD (dilaporkan, PRD tidak diubah)

1. **ODONTO-03** (`01-prd.md:502`) menyebut lima permukaan (Mesial, Distal, Oklusal/Insisal, Bukal/Labial, Lingual/Palatal) dan §9.2 (`:825`) menulis `surface` "M/D/O/B/L" serta `version`. D-253 menambah lima `AdditionalToothSurface` (akar, servikal ×2, kelas 4 ×2). Bukan larangan, tetapi daftar PRD tidak lagi lengkap. (`version` sudah dibuang lebih dulu oleh DL-24.)
2. **Data periodontal dan jenis gigi manual tidak ada di PRD** (ODONTO-01..09 dan §9.2 tidak memuatnya; ODONTO-01 hanya menyebut tampilan dapat beralih/menggabungkan gigi permanen dan susu). Dua tabel baru adalah ekstensi atas keputusan user D-253/D-258. PRD §9 berstatus `[USUL TEKNIS]` (nama tabel/kolom boleh berubah), jadi tidak dianggap pertentangan teknis; yang butuh keputusan user: apakah PRD dinaikkan versinya untuk memuat fitur periodontal.
3. Tidak ada pertentangan dengan PRD pada warna (PRD tidak menyebutnya, D-252), paginasi/cari (PRD tidak menyebutnya), maupun izin (D-258 = Policy yang sudah ada).

## 7. Usulan dan penyimpangan

- Penyimpangan: dua commit menyentuh lebih dari satu berkas (lihat §4). Tidak ada penyimpangan lain.
- Usulan (tidak dikerjakan): `[VERIFIKASI]` pada butir 1, 2, 4 di atas perlu jawaban user sebelum dokumen dianggap final; setelah jalur H merge, jalankan putaran dokumen menu untuk `03` dan `08`.
