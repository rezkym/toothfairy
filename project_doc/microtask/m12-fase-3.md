# M12 — Fase 3: eksperimen masuk `staging`, tabel/paginasi, UI kit, menu (microtask)

Sumber: keputusan user D-252..D-256 (22 Nov 2026); handoff eksperimen `handoff/README.md` (§2–§3, tidak ter-track git) dan arsip `handoff/arsip-eksperimen/`; audit UI kit 22 Nov 2026 (temuan di §"Dasar temuan"). Aturan umum dan format: [`README.md`](README.md). Cara kerja paralel mengikuti **D-243** (branch jalur dari `staging`, branch microtask dari branch jalur, hanya orchestrator menggabungkan ke `staging`).

## Catatan milestone

- M12 hanya berisi pekerjaan yang diperintahkan user 22 Nov 2026. Tidak ada fitur di luar D-252..D-256. Hal yang **belum diputuskan dan tidak dikerjakan:** "Ajukan perubahan" data periodontal; langkah klinis video (Endo/C1–C4/pasak); logo publik terpotong di 390px; tabel `03-system-design.md` ±baris 689; test Browser `DoctorStatusBranchFlowTest` yang flaky bila paralel.
- Branch eksperimen **tidak di-merge**. Kode dibawa ulang ke branch jalur (boleh `git checkout experimental/odontogram-interaktif -- <path>` untuk mengambil berkas awal, lalu langsung direfaktor), tanpa mengubah riwayat. Worktree eksperimen hanya dibaca sampai penutupan M12.
- Standar kode (user, 22 Nov 2026): KISS, YAGNI, DRY, mudah dirawat, mudah dibaca, **tanpa hardcode** (warna/ukuran/aturan bisnis hanya dari token atau satu konstanta bernama), tanpa kode mati/spageti/sampah, fungsi dan komponen kecil (±80 baris, satu tanggung jawab), tanpa penanda eksperimen (`EXP-*`, `R7b`, dsb.). Diperiksa dengan `06-code-style.md` §F3.
- Tidak ada paket baru. `ui/table` dan `ui/pagination` adalah kode kit yang ditulis di repo (pola shadcn), bukan paket baru; bila ternyata butuh paket, berhenti dan tanya.

## Eksekusi paralel — jalur M12 [D-243]

| Jalur | Tiket | Worktree / branch jalur | DB development (+ `_testing`) | Port app / Vite | Wave |
|---|---|---|---|---|---|
| A | T12.1 | `feature-m12a` | `toothfairy_poli_gigi_wt_m12a` | 8020 / 5190 | 1 |
| B | T12.2 | `feature-m12b` | `toothfairy_poli_gigi_wt_m12b` | 8021 / 5191 | 1 |
| D | T12.3 | `feature-m12d` | `toothfairy_poli_gigi_wt_m12d` | 8022 / 5192 | 1 |
| C | T12.4a, T12.4b | `feature-m12c` | — (dokumen; T12.4b memakai `wt_m12c`) | 8027 / 5197 | 1 (a), 3 (b) |
| E1 | T12.5 | `feature-m12e1` | `toothfairy_poli_gigi_wt_m12e1` | 8023 / 5193 | 2 |
| E2 | T12.6 | `feature-m12e2` | `toothfairy_poli_gigi_wt_m12e2` | 8024 / 5194 | 2 |
| F1 | T12.7a | `feature-m12f1` | `toothfairy_poli_gigi_wt_m12f1` | 8025 / 5195 | 2 |
| F2 | T12.7b | `feature-m12f2` | `toothfairy_poli_gigi_wt_m12f2` | 8026 / 5196 | 2 |
| F2a / F2b | T12.7b (dipecah dua jalur: admin; operasional) | `feature-m12f2a`, `feature-m12f2b` | `wt_m12f2a`, `wt_m12f2b` | 8026 / 5196, 8028 / 5198 | 2 |
| G | T12.7c | `feature-m12g` | `toothfairy_poli_gigi_wt_m12g` | 8029 / 5199 | 3 |
| H | T12.4b | `feature-m12h` | `toothfairy_poli_gigi_wt_m12h` | 8030 / 5200 | 3 |
| I, J, K | T12.8a, T12.8b, T12.8c (dokumen saja) | `feature-m12i`, `feature-m12j`, `feature-m12k` | — | — | 3 |

- **Satu worker aktif per worktree pada satu waktu.** Worker berikutnya di worktree yang sama hanya setelah `worker_done`.
- **Branch microtask** dibuat dari branch jalur, nama format `06-code-style.md` §F5 (mis. `refactor/t12-1-01-token-tema`), merge `--no-ff` ke branch jalur. Di awal microtask: `git merge --no-ff staging` ke branch jalur bila `staging` punya commit baru (tanpa rebase). Konflik dilaporkan, tidak ditebak. **Hanya orchestrator** yang menggabungkan ke `staging`.
- **Persiapan jalur (orchestrator sebelum worker mulai):** branch jalur = `staging`; `.env` jalur (DB dan port jalur; isi tidak ditampilkan); database + izin MySQL `toothfairy\_poli\_gigi\_wt\_%`; worker pertama jalur menjalankan langkah persiapan (composer/npm install tanpa menambah paket, `migrate:fresh --seed` ke DB jalur, `npm run build`, `phpunit.lane.xml` dari `phpunit.xml` lewat `sed`, uji konfigurasi) — templat: `handoff/arsip-eksperimen/spec-worker/spec-persiapan-jalur-template.md`.
- **Perintah test jalur:**
  ```bash
  sed 's/toothfairy_poli_gigi_testing"/toothfairy_poli_gigi_wtM12X_testing"/g' phpunit.xml > phpunit.lane.xml   # ganti M12X dengan akhiran jalur (m12a, m12b, ...); selalu buat ulang dulu
  php artisan test -c phpunit.lane.xml tests/Feature/...     # test kecil TDD, kapan saja
  ```
  Pemeriksaan penuh F2 (Pest paralel + Concurrency) dijalankan **bergiliran** dengan kunci `until mkdir /tmp/toothfairy-f2.lock 2>/dev/null; do sleep 20; done` … `rmdir` (wajib dilepas walau gagal); Concurrency memakai `phpunit.xml` asli [D-110]. **Pengujian tidak terlalu sering:** jalankan test sempit setelah beberapa langkah selesai; F2 penuh hanya di akhir microtask besar atau sebelum merge jalur, dan oleh orchestrator pada `staging` setelah tiap wave.
- **Dokumen:** `10-decision-log.md`, `09-implementation-plan.md`, `microtask/README.md` hanya diubah orchestrator. Dokumen bersama (`03`, `04`, `05`, `07`, `08`, `11`, `design/*`, `DESIGN.md`) **tidak diubah worker selama microtask**; kebutuhan perubahan dan test yang harapannya berubah ("lama → baru + dasar D-xx") dicatat di `jalur/m12-<jalur>-catatan.md`, lalu dituangkan di T12.8 secara bergiliran (jalur berikutnya menarik `staging` dulu).
- **Dilarang bagi semua worker:** semua larangan `AGENTS.md` §4 dan `rules.md` (arsip), ditambah: `git add -A`/`git add .` (tambah berkas satu per satu; folder `handoff/` dan `storage/logs/` tidak boleh ter-commit), membaca `reference/odontogram.mp4`, `reference/odontogram_2.mp4`, `reference/tooth_layout.png` (sumber kebenaran odontogram = kode eksperimen dan arsip), menambah fitur/halaman/paket, mengubah berkas milik jalur lain, "improve" mandiri.

## Kepemilikan berkas (satu pemilik per berkas)

Berkas di luar daftar jalurnya: **berhenti dan tanya orchestrator**. Test baru sebaiknya berkas baru. Semua jalur menerapkan komponen kit (Card, Label, Button, Badge, Alert) dan token **pada berkas miliknya sendiri**.

| Jalur | Memiliki |
|---|---|
| **A** (T12.1) | `resources/css/app.css` (dan **berkas baru** `resources/css/odontogram.css` hasil pemindahan token/kelas `--odo-*`/`odo-*`, diserahkan ke jalur E1 setelah A merge); `resources/js/layouts/**`; `resources/js/components/{app-*,nav-*,user-*,text-link,password-input,error-frame,input-error,breadcrumbs,form-sheet}.tsx` + test sebelahnya; `components/ui/*` yang sudah ada (kecuali `table`, `pagination` yang baru milik D); `components/{booking,appointments (kecuali approval-*),visits,dashboard,notifications,onboarding,consents,live,password-reset,users}/**`; `pages/{auth,settings,public,errors,dashboard}.tsx`, `pages/patient/{dashboard,booking,appointments,family-members}/**`, `pages/staff/{dashboard,walk-in,visits,onboarding}/**` (kecuali yang dimiliki E2); `lang/id/*` yang terkait teks tampilan |
| **B** (T12.2) | Backend odontogram: kelompok (a)+(a2) dari `git diff --name-only 5ce0849..experimental/odontogram-interaktif -- app routes database tests` (Action, Model, Enum, Cast, Support, Controller, Request, Resource, 2 baris di `routes/staff.php`, 2 migrasi, factory, 7 test Pest) — daftar tepat ditetapkan worker setelah membaca diff dan disetujui orchestrator |
| **D** (T12.3) | **Berkas baru saja:** `components/ui/table.tsx`, `ui/pagination.tsx`, komponen/hook cari dan "Tampilkan selengkapnya" (nama ditetapkan worker setelah membaca pola kit), test-nya, helper backend paginasi+cari bila terbukti perlu; tidak mengubah berkas yang sudah ada kecuali satu baris ekspor bila dibutuhkan (tanya dulu) |
| **C** (T12.4a) | **Dokumen saja:** `project_doc/microtask/jalur/m12-usulan-menu.md`. T12.4b (setelah user memilih): `components/{app-sidebar,nav-main,nav-account,user-menu-content,user-info}.tsx`, `layouts/patient/**` (bottom nav, top bar), `Staff/DashboardController`, `HandleInertiaRequests`, test menu |
| **E1** (T12.5) | `components/odontogram/{tooth-anatomy.ts,tooth-art.tsx,odontogram-arch.tsx,arch-gum-lines.tsx,odontogram-pills.tsx,tooth-detail-scale.tsx,tooth-icons.tsx,morph-path.tsx,periodontal-data.ts,periodontal-path.ts,dentition.ts,odontogram-marks.ts,odontogram-transition.ts}`, `resources/css/odontogram.css` (termasuk token baru `--odo-*` untuk warna gigi dan ukuran teks label 13px; `app.css` tidak diubah), `odontogram-fixture.ts`, berkas baru hasil pemecahan, test berkas-berkas itu; **pengecualian kerangka (MT-T12.5-02a):** boleh membawa `odontogram-options.ts` (milik E2) apa adanya agar kerangka bisa di-build; E2 yang merefaktornya |
| **E2** (T12.6) | `components/odontogram/{odontogram-panel,tooth-inspector,tooth-detail,tooth-detail-line-guide,periodontal-probing-panel,periodontal-summary,tooth-surface-picker,odontogram-diff,odontogram-legend,odontogram-mode-switch,odontogram-actions,odontogram-alerts,odontogram-entry-list,odontogram-options}.*`, `visits-history/patient-visit-odontogram.tsx`, `pages/staff/visits/show.tsx` (**seluruh berkas**, termasuk tab strip bertema: satu pemilik, memakai token jalur A), `pages/patient/visits/show.tsx` (hanya berkas ini dari folder `pages/patient/visits/`, untuk meneruskan `odontogram_detail`; F1 tidak menyentuhnya), 4 berkas mati + 3 test-nya (hapus, D-254), `tests/Browser/{StaffVisitOdontogramTest,StaffVisitShowTest,PatientVisitsTest,ToggleSizeTest}.php` |
| **F1** (T12.7a) | `pages/staff/patients/**`, `components/patients/**`, `pages/patient/{visits,follow-ups}/**`, `components/{visits-history (kecuali patient-visit-odontogram),follow-ups,medical-files,family-members}/**`; backend `Staff/PatientController`, `SearchStaffPatientsRequest`, `Patient/{VisitHistory,FollowUp}Controller`, `PatientFollowUpResource`, `StaffVisitHistoryResource`, `StaffFollowUpResource`, `StaffMedicalFileResource`, dan test terkait (`StaffPatientSearchTest` boleh diubah, D-254/D-255) |
| **F2** (T12.7b) | `pages/admin/**`, `components/admin/**`, `components/{delegations,change-requests,reports,schedules,sessions,assistants,doctors,branches,queue}/**`, `components/appointments/approval-*`, `pages/staff/{sessions,delegations,assistants,schedules,approvals,change-requests,reports,queue}/**`; backend `Admin/*Controller` (daftar), `Staff/{Session,Delegation,AssistantInvite,PracticeSchedule,AppointmentApproval,MedicalChangeRequest,Report,Queue}Controller` dan Request/Action/Resource terkait, test terkait |

## Dasar temuan (audit 22 Nov 2026, dibaca dari kode `staging` `5ce0849`)

- Kit: shadcn/ui new-york (Radix + cva + tailwind-merge + lucide + sonner). `ui/card` dipakai 3 berkas; ±30 kartu manual dengan kelas yang sama dengan default `ui/card.tsx`. `<label>` native: `booking/booking-checklist.tsx:77`, `visits/visibility-panel.tsx:123`. `<button>` native bergaya manual: `password-input.tsx:22`, `pages/auth/register.tsx:226`, `appointments/approval-table.tsx:78`, `change-requests/change-request-table.tsx:73`, `delegations/delegation-request-table.tsx:81`, `booking/walk-in-patient-field.tsx:303`, `notifications/notification-bell.tsx:331`. Pemicu ikon/pil manual: `notification-bell.tsx`, `layouts/patient/patient-top-bar.tsx`, `app-top-bar.tsx`. Warna mentah: `app-logo.tsx:11` (`text-white`), `text-link.tsx:15` (`decoration-neutral-300`). `ui/button.tsx:15`, `ui/badge.tsx:17`: `text-white` bawaan shadcn. Radix langsung di luar `ui/`: `notification-bell.tsx` (Dialog sebagai popover). `rounded-xl` di luar token: `booking/{walk-in-patient-field,reschedule-current-card,booking-summary-sheet}.tsx`.
- Tabel: 18 berkas / 19 `<table>`; tidak ada `ui/table`/`ui/pagination`; konstanta `CELL/HEAD/ROW` disalin di 17 berkas; `reports/report-table.tsx` bergulir horizontal di bingkainya (D-210 a, sengaja); tidak ada "Tampilkan selengkapnya". Paginasi server: `admin/users`, `admin/audit-log`, `staff/change-requests`, `staff/approvals`; sisanya `get()` penuh. Pencarian (`q`): `staff/patients`, `admin/users`, filter pelaku `admin/audit-log`. N+1 tidak terbukti pada daftar yang dibaca (`Model::preventLazyLoading` aktif, `AppServiceProvider.php:89`); belum diverifikasi: `DashboardController` staff, `StaffQueueData`, `SessionResource` (doctor), `ConsentTextResource`, `BranchResource`, `PracticeScheduleResource`, `PatientResource`, `DoctorController::branchAdminIndex` — **jalur pemilik wajib memeriksa dan memberi bukti**.
- Eksperimen (`experimental/odontogram-interaktif` `893e658`, 94 berkas): `tooth-anatomy.ts` 1.576 baris, `odontogram-arch.tsx` 1.099, `odontogram-panel.tsx` 815 (komponen ±711 baris), `tooth-inspector.tsx` 789, `tooth-detail.tsx` 600, `tooth-art.tsx` 585 (29 hex), `periodontal-probing-panel.tsx` 524, `arch-gum-lines.tsx` 426; ±90 penanda `EXP-ODO`/`EXP-UI`; 4 berkas mati (635 baris) + 3 test (527 baris); `app.css` +1.460 baris; token dan kelas tema baru (gradien, kaca, bayangan, oranye `#c94500`, `--radius` 12px, `--sidebar` transparan). Perhatian: `ToothSurface` tidak berubah; nilai baru ada di `AdditionalToothSurface` (D-253).

## Microtask

### MT-T12.1-01 — Token tema dan CSS odontogram terpisah (jalur A)
- **Tiket induk:** T12.1. **Requirement / TC:** D-252; `DESIGN.md`; `design/02`.
- **Baca dulu:** `DESIGN.md`; `design/02-design-tokens.md` (seluruh); `resources/css/app.css` staging; `git diff 5ce0849..experiment/ui-mirip-referensi -- resources/css/app.css`; `git diff 5ce0849..experimental/odontogram-interaktif -- resources/css/app.css`; `06-code-style.md` §C6.
- **Pekerjaan:** (1) tulis test merah untuk token yang berubah bila ada test token; (2) bawa token tema (warna, radius, sidebar, bayangan, gradien, kaca) ke `app.css` tertata (satu nama per nilai, tanpa duplikat, tanpa token lama yang tak dipakai, tanpa angka mentah di komponen); (3) pindahkan seluruh `--odo-*` dan kelas `odo-*` ke berkas baru `resources/css/odontogram.css` yang di-import dari `app.css`; (4) catat nilai lama → baru di `jalur/m12-a-catatan.md`.
- **File boleh diubah/dibuat:** `resources/css/app.css`, `resources/css/odontogram.css`, `jalur/m12-a-catatan.md`.
- **Bergantung pada:** — (Wave 0 selesai). **Bukti selesai:** `npm run build`, `npm run types:check`, `npm run check`; grep: tidak ada nilai hex di luar definisi token. **Blokir:** tidak.

### MT-T12.1-02 — Layout dan kerangka (jalur A)
- **Tiket induk:** T12.1. **Requirement / TC:** D-252; `design/03`.
- **Baca dulu:** `design/03`; layouts dan komponen kerangka di staging; `git diff 5ce0849..experiment/ui-mirip-referensi` untuk berkas milik A; `ui/{button,breadcrumb,sidebar}.tsx`.
- **Pekerjaan:** bawa tampilan eksperimen (sidebar bulat dan rail ikon, top bar, lonceng, bottom nav pasien, lembar konten, tab pil, breadcrumb, button gradien) ke berkas milik A hanya dengan token dari MT-01. Lakukan hanya yang ada di eksperimen; tidak ada tampilan baru.
- **File boleh diubah/dibuat:** milik jalur A. **Bergantung pada:** MT-T12.1-01. **Bukti selesai:** Vitest berkas yang disentuh; tangkapan layar 390/768/1440 untuk dashboard staf, dashboard pasien, daftar walk-in; test warna/tema usang diperbarui (D-254 butir b) dan dicatat.
- **Blokir:** tidak.

### MT-T12.1-03 — Komponen kit dipakai semestinya pada berkas jalur A (jalur A)
- **Tiket induk:** T12.1. **Requirement / TC:** D-252; `design/04`; `06-code-style.md` §C2, §C6.
- **Baca dulu:** `ui/card.tsx`, `ui/label.tsx`, `ui/button.tsx`; setiap berkas di bagian "Dasar temuan" yang dimiliki jalur A.
- **Pekerjaan:** (1) sesuaikan default `ui/card.tsx` **satu kali** (gap/flex) sehingga kartu manual bisa diganti `<Card>` tanpa override per berkas; ganti kartu manual di berkas milik A; (2) `<label>` native → `Label`; (3) `<button>`/pemicu ikon manual → `Button` ghost ikon (tetap 44px di ponsel); (4) `text-white` pada `app-logo.tsx` dan `decoration-neutral-300` pada `text-link.tsx` → token; `text-white` di `ui/button.tsx`/`ui/badge.tsx` → token foreground yang ada; (5) `rounded-xl` di luar token → token radius; (6) Radix Dialog langsung pada `notification-bell.tsx` → komponen kit yang ada; **bila kit tidak punya padanan (popover), jangan menulis komponen baru: tanya orchestrator**.
- **File boleh diubah/dibuat:** milik jalur A. **Bergantung pada:** MT-T12.1-02. **Bukti selesai:** grep bukti (tidak ada `<label`, `<button` native di luar `ui/` pada berkas A kecuali yang dijelaskan, tidak ada `text-white`, `neutral-[0-9]`); Vitest berkas yang disentuh; tampilan tidak berubah selain yang ada di eksperimen.
- **Blokir:** tidak.

### MT-T12.1-04 — Catatan dokumen dan uji jalur A (jalur A)
- **Tiket induk:** T12.1. **Baca dulu:** catatan jalur A. **Pekerjaan:** lengkapi `jalur/m12-a-catatan.md` (token baru/lama, test yang diubah "lama → baru + D-xx", kebutuhan perubahan `DESIGN.md`, design/02/03/04/07); jalankan test sempit; F2 penuh **sekali** sebelum merge jalur. **File boleh diubah/dibuat:** `jalur/m12-a-catatan.md`. **Bergantung pada:** MT-T12.1-03. **Bukti selesai:** keluaran F2. **Blokir:** tidak.

### MT-T12.2-01 — Test merah backend periodontal (jalur B)
- **Tiket induk:** T12.2. **Requirement / TC:** D-253; `08-testing.md` §0.
- **Baca dulu:** D-253; `05-backend-schema.md`; `06-code-style.md` §B; diff backend eksperimen (kelompok a, a2); 7 test Pest eksperimen.
- **Pekerjaan:** tulis test dari dokumen/D-253: skema dan indeks tabel, tanpa hard delete (`superseded_at`), enum, validasi simpan per gigi, izin `updateOdontogram`, penyimpanan jenis gigi, **konkurensi** dua penyimpanan pertama `patient_dentition_preferences`, tanpa N+1 (`preventLazyLoading`). Pastikan merah sebelum kode.
- **File boleh diubah/dibuat:** test baru jalur B. **Bergantung pada:** Wave 0. **Bukti selesai:** keluaran merah. **Blokir:** tidak.

### MT-T12.2-02 — Skema, model, enum, action (jalur B)
- **Tiket induk:** T12.2. **Baca dulu:** `05`, `04-erd`, migrasi/model/enum/action eksperimen. **Pekerjaan:** bawa ulang migrasi, model, factory, enum, cast, action secara bersih; hapus komentar "izin user eksperimen"; perbaiki `lockForUpdate` pada `firstOrNew` (kunci yang benar-benar mengunci atau penanganan `unique(patient_id)` yang sah); satu sumber untuk aturan bisnis (batas umur jenis gigi); tanpa magic number. **File boleh diubah/dibuat:** milik jalur B. **Bergantung pada:** MT-T12.2-01. **Bukti selesai:** test MT-01 hijau; `migrate` dan `rollback` bersih di DB jalur. **Blokir:** tidak.

### MT-T12.2-03 — Controller, request, resource, route (jalur B)
- **Tiket induk:** T12.2. **Baca dulu:** `06-code-style.md` §B2–B5, B9; controller/request/resource eksperimen; `routes/staff.php`. **Pekerjaan:** bawa ulang controller tipis, FormRequest, Resource (`OdontogramDetailResource`, `OdontogramDentitionResource`), dua route; dataset `IdorTest` untuk route berparameter baru ditulis lebih dulu; tanpa N+1. **File boleh diubah/dibuat:** milik jalur B (+ dua baris `routes/staff.php` dengan izin orchestrator). **Bergantung pada:** MT-T12.2-02. **Bukti selesai:** test hijau, phpstan, pint. **Blokir:** tidak.

### MT-T12.2-04 — Catatan dokumen dan F2 jalur B (jalur B)
- **Tiket induk:** T12.2. **Pekerjaan:** `jalur/m12-b-catatan.md`: kebutuhan perubahan `04-erd`, `05-backend-schema`, `03-system-design`, `08-testing`, `11-glossary` (situs probing, resesi, poket, akar/servikal/kelas 4, Permanen/Susu/Campuran, `superseded_at`); F2 penuh sekali sebelum merge jalur. **File boleh diubah/dibuat:** `jalur/m12-b-catatan.md`. **Bergantung pada:** MT-T12.2-03. **Bukti selesai:** keluaran F2. **Blokir:** tidak.

### MT-T12.3-01 — `ui/table` (jalur D)
- **Tiket induk:** T12.3. **Requirement / TC:** D-255; `design/04` §tabel; `design/07` §5.
- **Baca dulu:** `design/04` (tabel), `design/07` §5; 18 berkas tabel lama (pola `block w-full md:table`, `thead` `sr-only md:not-sr-only`, `tr` grid dua baris di ponsel); `ui/card.tsx` dan satu komponen kit lain sebagai pola; dokumentasi resmi shadcn Table.
- **Pekerjaan:** tulis test Vitest dari `design/04` (semantik tabel, ponsel jadi daftar dua baris, tanpa scroll horizontal halaman, target sentuh, tanpa warna mentah) lalu `ui/table.tsx` memegang **satu** varian responsif yang menggantikan `CELL/HEAD/ROW` yang disalin.
- **File boleh diubah/dibuat:** berkas baru milik D. **Bergantung pada:** Wave 0. **Bukti selesai:** Vitest hijau; `npm run check`, `types:check`. **Blokir:** tidak.

### MT-T12.3-02 — `ui/pagination`, kolom cari, "Tampilkan selengkapnya" (jalur D)
- **Tiket induk:** T12.3. **Baca dulu:** `UserPagination`, `AuditLogPagination`, `ChangeRequestPagination`, paginasi inline `pages/staff/approvals/index.tsx:179-204`, `UserFilters`; format paginasi `design/04:203-205` (total di atas, rentang di bawah). **Pekerjaan:** komponen paginasi tunggal yang menggantikan ketiganya (props sama dari Laravel paginator Inertia), kolom cari ber-`q` yang mempertahankan filter lain, aksi "Tampilkan selengkapnya" aksesibel (`aria-expanded`) untuk sel panjang; test dari dokumen dulu. **File boleh diubah/dibuat:** berkas baru milik D. **Bergantung pada:** MT-T12.3-01. **Bukti selesai:** Vitest hijau, tangkapan layar contoh 390/768/1440 di halaman contoh sementara (tidak di-commit) atau test Browser berkas baru. **Blokir:** tidak.

### MT-T12.3-03 — Helper backend paginasi + cari (jalur D, bersyarat)
- **Tiket induk:** T12.3. **Pekerjaan:** **hanya bila** duplikasi terbukti di ≥3 controller daftar (`ListUsers`, `ListAuditLogs`, `PatientController`, …): (diubah 22 Nov 2026 setelah temuan worker D: `q`+`paginate` tidak identik di ≥3 tempat) **hanya satu konstanta bernama jumlah baris per halaman** di satu berkas baru `app/Support/` (+ test), dipakai ulang oleh jalur F1/F2 untuk menggantikan empat deklarasi `PER_PAGE = 20` dan semua halaman berpaginasi baru; tanpa helper `q`/`paginate`; tanpa mengubah controller yang ada. **Baca dulu:** `06-code-style.md` §B3–B4, B7; kode ketiga Action tadi. **File boleh diubah/dibuat:** berkas baru milik D. **Bergantung pada:** MT-T12.3-02. **Bukti selesai:** test Unit/Feature berkas baru; catatan keputusan di `jalur/m12-d-catatan.md` (kebutuhan `design/04`). **Blokir:** tidak.

### MT-T12.4a-01 — Usulan pengurangan menu (jalur C, dokumen saja)
- **Tiket induk:** T12.4a. **Requirement / TC:** D-256.
- **Baca dulu:** `design/03` §2.1, §3, §8; `design/06`; `app-sidebar.tsx`, `nav-main`, `nav-account`, `user-menu-content`, `patient-bottom-nav`, `app-sidebar.test.tsx` (matriks per peran); keputusan D-112, D-242, D-244, D-250, DL-49, D-19, D-241, D-247.
- **Pekerjaan:** tulis 2–3 opsi pengurangan menu per peran (pasien, asisten, dokter, Admin cabang, Superadmin): menu yang berubah, keputusan lama yang diganti, berkas dan test terdampak, jumlah klik sebelum/sesudah **dihitung dari kode**, risiko. Titik awal data: duplikasi Pengaturan akun/Keluar, Akun ≡ Pengaturan akun, Kontrol 3 jalur, jalur ganda dashboard, grup beranggota satu item, Superadmin tanpa menu kerja. Tanpa menyentuh kode; tanpa memilih untuk user.
- **File boleh diubah/dibuat:** `jalur/m12-usulan-menu.md`. **Bergantung pada:** Wave 0. **Bukti selesai:** dokumen usulan; tiap angka punya sumber berkas:baris. **Blokir:** keputusan user atas opsi sebelum T12.4b.

### MT-T12.4b-01 — Terapkan opsi menu pilihan user (jalur C)
- **Tiket induk:** T12.4b. **Pekerjaan:** dirinci setelah user memilih opsi (D-256); TDD; test menu diubah sesuai D-254 butir c; keputusan lama ditandai **Diganti** oleh orchestrator. **Blokir:** **menunggu pilihan user.**

### MT-T12.5-01 — Desain pemecahan odontogram dan antarmuka dibekukan (jalur E1, dikerjakan Opus)
- **Tiket induk:** T12.5. **Baca dulu:** `handoff/arsip-eksperimen/exp-odo/LAPORAN.md`; seluruh berkas gambar/geometri (`tooth-anatomy.ts`, `tooth-art.tsx`, `odontogram-arch.tsx`, `arch-gum-lines.tsx`, `odontogram-pills.tsx`, `periodontal-data.ts`); pemakai lintas berkas (`rg`). **Pekerjaan:** tulis rencana pemecahan (berkas/modul baru, fungsi ≤±80 baris, data geometri vs fungsi) dan **antarmuka props/tipe yang dibekukan** untuk E2 di `jalur/m12-e1-catatan.md`; tanpa kode. **File boleh diubah/dibuat:** `jalur/m12-e1-catatan.md`. **Bergantung pada:** T12.1, T12.2 di `staging`. **Bukti selesai:** daftar pemecahan + tipe beku disetujui orchestrator. **Blokir:** tidak.

### MT-T12.5-02a — Kerangka antarmuka E1 ke `staging` (jalur E1) [ditambah 22 Nov 2026 atas desain MT-T12.5-01]
- **Tiket induk:** T12.5. **Requirement / TC:** D-252, D-253; `jalur/m12-e1-catatan.md` §5–§6 (antarmuka beku).
- **Baca dulu:** `jalur/m12-e1-catatan.md` (seluruh); berkas E1 di worktree eksperimen; `jalur/m12-a-catatan.md`; keputusan user 22 Nov 2026 (D-261).
- **Pekerjaan:** bawa berkas E1 dari eksperimen **dengan nama berkas dan ekspor akhir sesuai §5** (`git checkout experimental/odontogram-interaktif -- <berkas E1>` lalu langsung ditata: pindahkan `JawSwitch`, `useSlidingIndicator`, `DETAIL_SCALE_STEP_MM`, `detailLineOvershootMm` ke berkas akhirnya; tambah `SURFACE_KEYS`; hapus kode mati §4.2; buang penanda eksperimen §4.4); bawa `odontogram-options.ts` apa adanya (pengecualian kerangka); **test golden** yang mengunci keluaran fungsi murni (`toothGeometry` 52 gigi × 3 tampak × 2 arah, `detailGumPath`, `detailBonePath`, path `ArchGumLines`, `periodontalChart`, `archScale`) sama dengan keluaran eksperimen `893e658` (berkas data golden dibuat sekali dari eksperimen dan di-commit; sah untuk refaktor murni, D-261). Pecahan isi (MT-T12.5-02/03) belum dikerjakan di langkah ini.
- **File boleh diubah/dibuat:** milik E1 + `odontogram-options.ts` (salinan apa adanya). **Bergantung pada:** MT-T12.5-01, T12.1 dan T12.2 di `staging`. **Bukti selesai:** Vitest berkas E1 hijau, `npm run build`, `npm run check`, `npm run types:check`. **Blokir:** tidak; hasilnya digabung orchestrator ke `staging` sebelum E2 mulai (E2 butuh berkas E1 untuk build).

### MT-T12.5-02 — Geometri gigi sebagai data dan fungsi kecil (jalur E1)
- **Tiket induk:** T12.5. **Pekerjaan:** port dan refaktor `tooth-anatomy.ts` (1.576 baris) sesuai MT-01: data geometri per tipe/tampak terpisah dari fungsi (`crownEdge`, `profileGeometry`, `occlusalOutline`, `occlusalGeometry` dipecah); test Vitest dari dokumen/perilaku; tanpa perubahan visual yang tidak ada di eksperimen (bukti visual perbandingan). **File boleh diubah/dibuat:** milik E1. **Bergantung pada:** MT-T12.5-01. **Bukti selesai:** Vitest hijau; tangkapan layar sebelum/sesudah identik di 390/768/1440. **Blokir:** tidak.

### MT-T12.5-03 — Gambar, grafik rahang, garis gusi: token dan konstanta (jalur E1)
- **Tiket induk:** T12.5. **Pekerjaan:** `tooth-art.tsx` (29 hex → token `--odo-*` di `odontogram.css`/kit), `odontogram-arch.tsx` (`ROW_FIXED_PX`, `INNER_PAD_PX`, `FLAG_LEGEND_PX`, `MIN_MM`, `MAX_MM`, `FILL`, `FILL_FOCUS`, literal px → satu berkas konstanta bernama + penjelasan sumber nilai), `arch-gum-lines.tsx`, `odontogram-pills.tsx`; hapus penanda `EXP-*`/`R6b`/`R7a` dan komentar bekas eksperimen; (butir "duplikasi `ToothScale` vs `tooth-detail-scale`" dicoret 22 Nov 2026: terbukti bukan duplikat — `ToothScale` navigasi nomor gigi, `tooth-detail-scale` angka skala mm; desain E1 §4 D1); komponen ≤±80 baris. **File boleh diubah/dibuat:** milik E1. **Bergantung pada:** MT-T12.5-02. **Bukti selesai:** grep (tidak ada hex, `EXP-`, `style={{` selain pengecualian warna data klinik D-215), Vitest hijau, tangkapan layar. **Blokir:** tidak.

### MT-T12.6-01 — Port dan pecah panel/inspector/detail/probing (jalur E2)
- **Tiket induk:** T12.6. **Baca dulu:** laporan eksperimen; `design/06` (halaman kunjungan); tipe beku E1 (`jalur/m12-e1-catatan.md`); berkas milik E2 di eksperimen. **Pekerjaan:** `OdontogramPanel` (≈711 baris) → hook state + subkomponen; `tooth-inspector` (≈391), `tooth-detail` (≈382), `periodontal-probing-panel` (≈403), `tooth-detail-line-guide` (≈172) dipecah; satu sumber untuk aturan; tanpa hardcode; tanpa penanda eksperimen; hanya perilaku yang ada di eksperimen. **File boleh diubah/dibuat:** milik E2. **Bergantung pada:** MT-T12.5-01 (antarmuka beku), T12.2 di `staging`. **Bukti selesai:** Vitest odontogram hijau; tangkapan layar. **Blokir:** tidak.

### MT-T12.6-02 — Hapus kode mati (jalur E2)
- **Tiket induk:** T12.6. **Pekerjaan:** setelah `rg` membuktikan tidak ada pemakai non-test: hapus `odontogram-chart.tsx`, `tooth-button.tsx`, `tooth-condition-dialog.tsx`, `tooth-condition-fields.tsx` dan 3 test-nya (D-254 butir d); pastikan tidak ada impor tertinggal. **Bergantung pada:** MT-T12.6-01. **Bukti selesai:** `rg` kosong; `npm run types:check`; Vitest. **Blokir:** tidak.

### MT-T12.6-03 — Test berdasarkan perilaku dan Browser ditulis ulang (jalur E2)
- **Tiket induk:** T12.6. **Pekerjaan:** ganti nama `odontogram-native/-r4/-r5/-r7b/-r7c` menjadi nama berdasarkan perilaku (tanpa nomor iterasi); tulis ulang 10 test Browser lama (D-254 butir a) **dari `design/06` dan alur layar detail** (dokumen diperbarui lebih dulu lewat catatan jalur; bila dokumen tidak cukup, berhenti dan tanya); catat "lama → baru + D-xx". **Bergantung pada:** MT-T12.6-02. **Bukti selesai:** test sempit hijau; catatan di `jalur/m12-e2-catatan.md`. **Blokir:** tidak.

### MT-T12.7a-01 — `/staff/patients` tabel langsung + paginasi + cari (jalur F1)
- **Tiket induk:** T12.7a. **Requirement / TC:** D-255, D-128, D-132; `design/06:83`.
- **Baca dulu:** D-128, D-132, D-133, D-255; `PatientController.php`, `SearchStaffPatientsRequest.php`, `StaffPatientSearchTest.php`, `pages/staff/patients/index.tsx`, `components/patients/patient-table.tsx`; `ui/table`, `ui/pagination` (T12.3).
- **Pekerjaan:** test dari D-255 dulu (tabel tampil tanpa `q`, paginasi, `q` min 2 maks 150, kolom Kunjungan terakhir wajib `design/06:83`, tanpa N+1, cakupan data tidak berubah); implementasi memakai komponen bersama; ubah `StaffPatientSearchTest` hanya pada harapan batas-20 dan "belum mencari" (D-254/D-255), dicatat lama → baru.
- **File boleh diubah/dibuat:** milik F1. **Bergantung pada:** T12.1 dan T12.3 di `staging`. **Bukti selesai:** test sempit hijau; tangkapan layar 390/768/1440. **Blokir:** tidak.

### MT-T12.7a-02 — Tab pasien, riwayat, dan kontrol berpaginasi + cari (jalur F1)
- **Tiket induk:** T12.7a. **Pekerjaan:** tab Kunjungan/Kontrol/Lampiran di `staff/patients/show`, `patient/visits`, `patient/follow-ups`: paginasi server + cari + komponen bersama; kit dipakai pada berkas F1 (Card, Label, Button); N+1 diperiksa dan dibuktikan test. **Bergantung pada:** MT-T12.7a-01. **Bukti selesai:** test sempit hijau; bukti N+1; tangkapan layar. **Blokir:** tidak.

### MT-T12.7b-01 — Halaman admin berpaginasi + cari (jalur F2)
- **Tiket induk:** T12.7b. **Pekerjaan:** `admin/{doctors,branches,consent-texts,whatsapp,tooth-conditions}` paginasi + cari (tooth-conditions cukup komponen bersama); `admin/users` dan `admin/audit-log` dipindah ke komponen bersama (perilaku tetap, test lama menyesuaikan lewat catatan); `DoctorController::branchAdminIndex`, `ConsentTextResource`, `BranchResource` diperiksa N+1 dengan bukti; kit dipakai pada berkas F2. **Baca dulu:** D-255, controller/Resource terkait, `ui/table`, `ui/pagination`. **File boleh diubah/dibuat:** milik F2. **Bergantung pada:** T12.1 dan T12.3 di `staging`. **Bukti selesai:** test sempit hijau; bukti N+1; tangkapan layar. **Blokir:** tidak.

### MT-T12.7b-02 — Halaman operasional berpaginasi + cari, responsif (jalur F2)
- **Tiket induk:** T12.7b. **Pekerjaan:** `staff/{sessions,delegations,assistants,schedules}` paginasi + cari; `staff/{approvals,change-requests}` pindah ke komponen bersama (+ cari pada change-requests); `staff/reports` `report-table` memakai `ui/table` tetapi **tetap** bergulir di bingkainya sesuai D-210 a dan `design/03` §6 (keputusan yang sudah Disetujui; tidak diubah, dilaporkan ke user bila ingin diganti); `staff/queue` memakai `ui/table` tanpa paginasi (dibatasi per sesi); hapus ±17 salinan konstanta tabel; `<button>` native pada tabel F2 → `Button`; "Tampilkan selengkapnya" pada sel panjang; N+1 pada `StaffQueueData`, `SessionResource`, `PracticeScheduleResource` diperiksa dengan bukti. **Bergantung pada:** MT-T12.7b-01. **Bukti selesai:** test sempit hijau; tangkapan layar 390/768/1440 tanpa scroll horizontal. **Blokir:** tidak.

### MT-T12.8-01 — Selaraskan dokumen M12 (bergiliran per jalur)
- **Tiket induk:** T12.8. **Pekerjaan:** tuangkan seluruh "kebutuhan perubahan dokumen" dari `jalur/m12-*-catatan.md` ke `DESIGN.md`, `design/02`–`design/07`, `03-system-design`, `04-erd`, `05-backend-schema`, `08-testing`, `11-glossary`, `README.md` project_doc; satu jalur sekali waktu (jalur berikutnya menarik `staging` dulu); bila dokumen bertentangan dengan PRD, berhenti dan lapor. **File boleh diubah/dibuat:** dokumen bersama tersebut. **Bergantung pada:** semua jalur terkait merge. **Bukti selesai:** pemeriksaan silang dokumen vs kode oleh penelusur; tidak ada pertentangan tersisa. **Blokir:** tidak.

### MT-T12.7c-01 — Seragamkan pencarian daftar (jalur G) [ditambah 22 Nov 2026 atas audit duplikasi]
- **Tiket induk:** T12.7c. **Requirement / TC:** D-255; standar DRY user 22 Nov 2026.
- **Pekerjaan:** satukan pembuat pola `LIKE` (`ListSearch::pattern`), cara menerapkan pencarian (`ListSearch::apply`), keluarga kelas request `q` (`SearchListRequest` 0–100, `PatientSearchListRequest` 2–150, `Admin\PagedSearchListRequest` +`page`), dan batas panjang kolom cari di frontend (`list-search.ts`); hapus `LikeContains`, `StaffListSearchRequest`, `Admin\SearchListRequest` lama, `likePattern()`, `namePattern()`. Perilaku tiap halaman tidak berubah; test yang ada adalah jaring pengaman (tidak diubah).
- **File boleh diubah/dibuat:** lihat brief jalur G (kelas request `q`, `ListSearch`, Action/Controller/Resource pada baris pencarian, `list-search.ts`, `paginated.ts`, `search-field.tsx` [izin orchestrator], test baru). **Bukti selesai:** test merah dulu (`ListSearchPatternTest`, `ListSearchApplyTest`, `SearchListRequestTest`), F2 hijau, `rg` nama lama kosong. **Status:** selesai, staging `4c2f632`.

### MT-T12.8a-01 / MT-T12.8b-01 / MT-T12.8c-01 — Selaraskan dokumen M12 (jalur I, J, K) [pecahan MT-T12.8-01]
- **T12.8a (jalur I):** `DESIGN.md`, `design/01`, `02`, `04`, `05`, `06`, `07`, `README` — selesai, staging `939bffd`; catatan `jalur/m12-i-catatan.md` (10 butir `[TERBUKA]`).
- **T12.8b (jalur J):** `03-system-design`, `04-erd`, `05-backend-schema`, `06-code-style`, `07-security`, `08-testing`, `11-glossary`, `README`, `02-trd` — selesai, staging `e733365`; catatan `jalur/m12-j-catatan.md`; PRD tidak diubah (ODONTO-03 hanya lima permukaan: pertentangan dengan D-253 dilaporkan ke user).
- **T12.8c (jalur K):** `design/03-layout-navigation.md` (menu bersarang D-262, avatar D-264, kerangka pasien `settings/*` D-260, bottom nav, top bar, lembar konten); berjalan.
