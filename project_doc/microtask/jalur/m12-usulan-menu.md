# M12 — Usulan pengurangan menu (MT-T12.4a-01, jalur C)

| Metadata | Nilai |
|---|---|
| Status | **Usulan — belum ada keputusan.** Menu dan test menu **tidak diubah** sampai user memilih (D-256) |
| Pembuat | Worker jalur C, 22 November 2026 |
| Dasar angka | Kode `staging` setelah commit `f95d1e7` (jalur A sedang mengubah tampilan `app-sidebar`/`nav-*` di T12.1, jadi nomor baris bisa bergeser) |
| Cara baca sumber | `berkas:baris` dibaca langsung dari kode; angka tanpa sumber tidak ada di dokumen ini |
| Bukan | Bukan keputusan, bukan tiket, bukan DL. Orchestrator yang mencatatnya sebagai usulan DL berikutnya setelah dibaca user |

## 0. Ringkasan untuk user

- Menu terpanjang sekarang: **Dokter 12, Admin cabang 12, Asisten 11, Superadmin 10** item (sidebar), ditambah 2 tombol di bawah sidebar ("Pengaturan akun", "Keluar") yang **diulang lagi** di menu avatar.
- Tiga opsi, makin berani. Setiap opsi memuat opsi sebelumnya:

| | Sekarang | Opsi 1 — Rapikan yang ganda | Opsi 2 — Satu pintu per topik | Opsi 3 — Menu pendek dan datar |
|---|---|---|---|---|
| Pasien (sidebar desktop / bottom nav ponsel) | 5 / 5 | 5 / 5 | 4 / 5 | 4 / 4 |
| Asisten | 11 | 11 | 10 | 8 |
| Dokter | 12 | 12 | 10 | 8 |
| Admin cabang | 12 | 12 | 11 | 9 |
| Superadmin | 10 | 10 | 9 | 6 |
| Admin tanpa cabang / akun tanpa role | 1 | 1 | 1 | 1 |
| "Pengaturan akun" + "Keluar" di bawah sidebar | 2 | 0 | 0 | 0 |
| Judul grup menu yang tampil (asisten / dokter / Admin cabang / Superadmin) | 5 / 5 / 4 / 3 | 3 / 4 / 3 / 1 | 3 / 3 / 3 / 1 | 0 |

- Harga yang dibayar: Opsi 1–3 membuat "Pengaturan akun" dan "Keluar" di desktop dari **1 klik jadi 2 klik** (lewat avatar). Opsi 2–3 membuat beberapa halaman (mis. Sesi) dari **1 klik jadi 2 klik** (menu lalu tab). Opsi 2–3 juga menyentuh halaman milik jalur lain (lihat §4).
- Rekomendasi (bukan keputusan): **Opsi 2**, lihat §5.
- Temuan baru yang tidak ada di data awal: (1) Superadmin punya izin kerja harian dan server mengizinkannya, tetapi menunya tidak ada (hanya bisa lewat alamat/tombol dashboard); (2) halaman Pengaturan akun memakai kerangka petugas, bukan kerangka pasien, sehingga pasien di ponsel yang mengetuk "Akun" kehilangan bottom nav; (3) semua "jalur ganda" dari dashboard ternyata bersyarat, bukan jalan pintas yang selalu ada. Rincian di §2.

## 1. Keadaan sekarang

### 1.1 Aturan hitung klik

- 1 klik/ketuk = memilih satu tautan atau tombol. Menggulir tidak dihitung. Dihitung dari halaman mana saja, kecuali dicatat.
- **D** = layar ≥ 1024px: sidebar selalu terlihat (terbuka atau ciut), item menu = **1** klik. Batas 1024px: `hooks/use-mobile.tsx:4`.
- **P** = layar < 1024px. Petugas: sidebar menjadi sheet → "Buka menu" (`components/app-top-bar.tsx:35`) + item = **2** klik; sheet menutup sendiri saat item dipilih (`components/nav-main.tsx:53`). Pasien: item bottom nav = **1** klik (`layouts/patient/patient-bottom-nav.tsx:52-85`).
- Menu avatar: buka (1) + pilih (1) = **2** klik (`components/app-top-bar.tsx:75-99`, `layouts/patient/patient-top-bar.tsx:53-69`).

### 1.2 Katalog item menu (24 item + onboarding + 2 tombol bawah)

Urutan grup di layar: Hari ini → Pasien → Praktik → Dokter → Administrasi (`components/app-sidebar.tsx:469-492`, D-112). Hanya visibilitas menu; server tetap memeriksa Policy.

| Grup | Label | Alamat | Syarat tampil | Sumber |
|---|---|---|---|---|
| Hari ini | Dashboard | `/staff/dashboard` bila punya `appointments.manage`, selain itu `/dashboard` | tidak tampil bagi pasien tanpa `appointments.manage` | `app-sidebar.tsx:73-80, 326-338` |
| Hari ini | Persetujuan (+badge) | `/staff/approvals` | peran doctor/assistant/admin + `appointments.manage` | `:323-325, 391-398` |
| Hari ini | Antrean | `/staff/queue` | peran doctor/assistant/admin + `queue.manage` | `:346-347, 400-409` |
| Hari ini | Daftar walk-in | `/staff/walk-in/create` | syarat Persetujuan + `patients.manage` | `:341-342, 410-419` |
| Pasien (pasien) | Beranda | `/dashboard` | peran patient + `appointments.book-own`, tanpa `appointments.manage` | `:86-91, 300-302, 333` |
| Pasien (pasien) | Daftar | `/booking` | peran patient + `appointments.book-own` | `:98-103` |
| Pasien (pasien) | Keluarga | `/family-members` | sama | `:104-109` |
| Pasien (pasien) | Riwayat | `/visits` (aktif juga di `/visits/…`) | sama | `:111-117` |
| Pasien (pasien) | Kontrol | `/follow-ups` | sama | `:119-124` |
| Pasien (petugas) | Pasien | `/staff/patients` | peran doctor/assistant/admin + `patients.manage` | `:131-136, 351-352` |
| Pasien (petugas) | Permintaan perubahan (+badge dokter) | `/staff/change-requests` | dokter + `medical-records.view` + `.edit`; atau asisten + `.view` + `.request-change` | `:138-143, 357-380` |
| Praktik | Jadwal | `/staff/schedules` | peran doctor/assistant/admin + `schedules.manage` | `:149-155, 311-312` |
| Praktik | Sesi | `/staff/sessions` | sama | `:156-161` |
| Praktik | Laporan | `/staff/reports` | `reports.view` saja, tanpa syarat peran | `:164-169, 317-319` |
| Dokter | Asisten | `/staff/assistants` | peran doctor + `assistants.manage` | `:175-180, 424-426` |
| Dokter | Delegasi (+badge dokter) | `/staff/delegations` | dokter (syarat sama); asisten bila `medical-records.request-change` | `:182-187, 431-447` |
| Administrasi | Pengguna | `/admin/users` | `users.manage` | `:194-200` |
| Administrasi | Cabang | `/admin/branches` | `branches.manage` | `:201-207` |
| Administrasi | Dokter | `/admin/doctors` | `branches.manage` | `:208-214` |
| Administrasi | Pengaturan sistem | `/admin/settings` | `settings.manage` | `:215-221` |
| Administrasi | Kondisi gigi | `/admin/tooth-conditions` | `settings.manage` | `:222-229` |
| Administrasi | Teks persetujuan | `/admin/consent-texts` | `consent-texts.manage` | `:230-238` |
| Administrasi | Audit log | `/admin/audit-log` | `audit-log.view` | `:239-246` |
| Administrasi | WhatsApp | `/admin/whatsapp` | `whatsapp.manage` | `:247-254` |
| (tanpa judul) | Onboarding | `/staff/onboarding/{id}` | hanya di halaman `staff/onboarding/show` | `:261-287, 465-466` |
| Bawah sidebar | Pengaturan akun, Keluar | `/settings/profile`, `logout` | semua; di onboarding hanya "Keluar" | `components/nav-account.tsx:19-72`, `app-sidebar.tsx:497-499` |

Izin per peran: `database/seeders/RoleAndPermissionSeeder.php:18-39`. Admin tanpa cabang menerima `permissions: []` dari server (`app/Http/Resources/UserResource.php:25-26`, D-244 butir 3).

### 1.3 Menu persis per peran

Daftar persis dikunci `resources/js/components/app-sidebar.test.tsx:1350-1454` (matriks 6 peran). Akun tanpa role dihitung dari kode (`roles: []`, `permissions: []` → hanya `todayNavItems`, `app-sidebar.tsx:331-338`), tidak ada barisnya di matriks.

| Peran | Grup → item (urutan layar) | Item | Grup | Grup isi 1 item |
|---|---|---|---|---|
| **Pasien** (sidebar desktop) | Pasien → Beranda, Daftar, Keluarga, Riwayat, Kontrol | 5 | 1 | 0 |
| **Asisten** | Hari ini → Dashboard, Persetujuan, Antrean, Daftar walk-in · Pasien → Pasien, Permintaan perubahan · Praktik → Jadwal, Sesi, Laporan · Dokter → Delegasi · Administrasi → Audit log | 11 | 5 | 2 (Dokter→Delegasi, Administrasi→Audit log) |
| **Dokter** | Hari ini → (4 sama) · Pasien → Pasien, Permintaan perubahan · Praktik → Jadwal, Sesi, Laporan · Dokter → Asisten, Delegasi · Administrasi → Audit log | 12 | 5 | 1 (Administrasi→Audit log) |
| **Admin cabang** | Hari ini → (4 sama) · Pasien → Pasien · Praktik → Jadwal, Sesi, Laporan · Administrasi → Pengguna, Cabang, Dokter, Audit log | 12 | 4 | 1 (Pasien→Pasien) |
| **Superadmin** | Hari ini → Dashboard · Praktik → Laporan · Administrasi → Pengguna, Cabang, Dokter, Pengaturan sistem, Kondisi gigi, Teks persetujuan, Audit log, WhatsApp | 10 | 3 | 2 (Hari ini→Dashboard, Praktik→Laporan) |
| **Admin tanpa cabang** | Hari ini → Dashboard (ke halaman keterangan `/dashboard`) | 1 | 1 | 1 |
| **Akun tanpa role** | sama dengan Admin tanpa cabang | 1 | 1 | 1 |

Catatan:
- Menu kerja harian Superadmin tidak ada karena syaratnya peran doctor/assistant/admin (`app-sidebar.tsx:307-312`), padahal Superadmin memegang izinnya (seeder `:20-26`).
- Kerangka onboarding asisten: sidebar hanya "Onboarding" + "Keluar" (`app-sidebar.tsx:465-466, 498`; `design/03` §8 baris 287, D-94 A1–A2).
- Akun ganda (mis. dokter + asisten) mendapat satu item per jalur (`app-sidebar.tsx:368-380, 434-447`); tidak dibahas per opsi.
- Badge hitungan ada di tiga item: Persetujuan, Permintaan perubahan (dokter), Delegasi (dokter). Dihitung di server pada setiap permintaan (`app/Http/Middleware/HandleInertiaRequests.php:60-72`).

### 1.4 Kerangka pasien ponsel dan menu avatar

- **Bottom nav pasien (5):** Beranda `/dashboard`, Daftar `/booking`, Keluarga `/family-members`, Riwayat `/visits` (aktif juga di `/visits/…` dan `/follow-ups`), Akun `/settings/profile` (`layouts/patient/patient-bottom-nav.tsx:23-37`). Kontrol tidak ada di bottom nav.
- **Menu avatar** (semua kerangka, termasuk pasien ponsel): nama, "Pengaturan akun", "Keluar" (`components/user-menu-content.tsx:30-68`); saat onboarding "Pengaturan akun" disembunyikan (`:22-23`).
- **Top bar:** logo "Poli Gigi" hanya teks, **bukan tautan** (`components/app-top-bar.tsx:43-50`); lonceng + avatar di kanan.
- **Kerangka halaman:** `settings/*` memakai `AppLayout` (sidebar petugas) untuk semua peran (`resources/js/app.tsx:23-24`); hanya `patient/*` memakai `PatientLayout`. `design/03` §3.1 baris 197 mencatat penentuan ini "masih menunggu".

### 1.5 Langkah klik alur utama sekarang

| Alur | Peran | D (≥1024) | P (<1024) | Sumber |
|---|---|---|---|---|
| Daftar ke dokter | Pasien | 1 (sidebar) | 1 (bottom nav) | `app-sidebar.tsx:98-103`; `patient-bottom-nav.tsx:27`; tombol di Beranda `pages/patient/dashboard.tsx:57-65` |
| Keluarga / Riwayat | Pasien | 1 | 1 | `app-sidebar.tsx:104-117`; `patient-bottom-nav.tsx:28-35` |
| Kontrol | Pasien | 1 (sidebar) | dari Beranda 1 (kartu); dari halaman lain 2 (Riwayat → tab Kontrol) | `app-sidebar.tsx:119-124`; `components/follow-ups/next-follow-up-card.tsx:30`; `components/visits-history/patient-history-tabs.tsx:23` |
| Pengaturan akun | Pasien | 1 (tombol bawah sidebar) | 1 ("Akun") | `nav-account.tsx:36-55`; `patient-bottom-nav.tsx:36` |
| Keluar | Pasien | 1 (tombol bawah sidebar) | 2 (avatar → Keluar; tidak ada jalur lain) | `nav-account.tsx:56-69`; `patient-top-bar.tsx:53-69` |
| Ganti password | Pasien | 2 (Pengaturan akun → tab Keamanan) | 2 (Akun → tab Keamanan) | `layouts/settings/layout.tsx:11-22` |
| Persetujuan, Antrean, Walk-in, Pasien, Jadwal, Sesi, Laporan, Permintaan perubahan, Asisten, Delegasi, Audit log, halaman Admin | Petugas, Admin, Superadmin (sesuai izin) | 1 | 2 | §1.1 |
| Pengaturan akun / Keluar | Semua peran selain pasien ponsel | 1 (tombol bawah sidebar; 2 lewat avatar) | 2 (sheet lalu tombol bawah, atau avatar) | `nav-account.tsx`; `app-top-bar.tsx:75-99` |

## 2. Masalah "terlalu banyak menu" (data awal diperiksa ulang)

| # | Temuan | Angka dan bukti | Status |
|---|---|---|---|
| M1 | Daftar terlalu panjang | Dokter 12, Admin cabang 12, Asisten 11, Superadmin 10 (`app-sidebar.test.tsx:1351-1443`). Dengan 2 tombol bawah: 14, 14, 13, 12; pasien 7. Di 1440×900 menu dokter/asisten menggulir dan "Audit log" harus digulir (`design/03` §2.1 baris 100) | Terverifikasi |
| M2 | Grup berisi satu item | Asisten 2, Dokter 1, **Admin cabang 1 (Pasien→Pasien)**, **Superadmin 2 (Hari ini→Dashboard, Praktik→Laporan)**, Admin tanpa cabang 1 (§1.3) | **Dikoreksi:** data awal hanya menyebut asisten; Admin cabang dan Superadmin juga punya |
| M3 | Superadmin 8 item di Administrasi, tanpa menu kerja | 8 + Dashboard + Laporan = 10. Menu kerja harian tidak ada karena syarat peran (`app-sidebar.tsx:307-312`). **Temuan baru:** server tetap mengizinkan Superadmin membuka halaman itu lewat alamat (`/staff/approvals`: `tests/Feature/Appointments/AppointmentApprovalIndexTest.php:144-152`; polling antrean: `tests/Feature/Polling/StaffQueuePollingTest.php:96-106`; `/staff/dashboard`: `tests/Feature/Staff/StaffDashboardTest.php:125-150`; `DoctorBranch::scopeOperableBy` melewatkan Superadmin, `app/Models/DoctorBranch.php:29-31`). PRD §4.2 menandai kolom Superadmin untuk baris operasional sebagai "K" (permission eksplisit), jadi menu itu tidak diwajibkan | Terverifikasi + diperluas |
| M4 | "Pengaturan akun" dan "Keluar" ganda | Tombol bawah sidebar (`nav-account.tsx:36-69`) **dan** menu avatar (`user-menu-content.tsx:38-67`) pada desktop **dan juga di sheet ponsel petugas** (sheet memuat `SidebarFooter`, `app-sidebar.tsx:497-499`). Pasien ponsel: "Pengaturan akun" ganda (Akun + avatar), "Keluar" hanya di avatar | Terverifikasi (diperluas ke sheet) |
| M5 | "Akun" ≡ "Pengaturan akun" | Rute sama: `edit` dari `@/routes/profile` (`patient-bottom-nav.tsx:15, 36`; `user-menu-content.tsx:13, 44`). **Temuan baru:** karena `settings/*` memakai `AppLayout` (`app.tsx:23-24`), pasien ponsel yang mengetuk "Akun" masuk ke kerangka petugas (tombol "Buka menu", sheet sidebar berisi menu pasien) dan **bottom nav hilang** | Terverifikasi + temuan baru |
| M6 | Kontrol punya 3 jalur | Sidebar desktop (`app-sidebar.tsx:119-124`), tab di Riwayat (`patient-history-tabs.tsx:23`), kartu Beranda (`next-follow-up-card.tsx:30`). Bottom nav ponsel tidak memuat Kontrol; "Riwayat" aktif di `/follow-ups` (`patient-bottom-nav.tsx:34`) | Terverifikasi |
| M7 | "Jalur ganda dari dashboard" | **Semuanya bersyarat:** Persetujuan hanya lewat "Tinjau" bila ada pendaftaran menunggu untuk sesi hari ini (`pages/staff/dashboard.tsx:86-110`); Antrean lewat "Buka antrean" bila izin `queue.manage` dan ada sesi (`:68-83`) atau tombol per sesi (`components/dashboard/today-session-list.tsx:133-146`); Jadwal lewat "Lihat jadwal" **hanya saat tidak ada sesi hari ini** (`:56-73`); **Sesi, Laporan, Pasien, Permintaan perubahan, Asisten, Delegasi: tidak ada jalur lain selain menu**; Walk-in: "Daftarkan walk-in" hanya saat pencarian pasien kosong (`pages/staff/patients/index.tsx:122-130`) dan "Daftarkan ke sesi" di detail pasien yang sudah ada (`pages/staff/patients/show.tsx:200-212`, tujuan berbeda: pasien sudah terisi) | **Dikoreksi:** bukan jalan pintas yang selalu ada |
| M8 | Beranda ≡ Dashboard (URL sama) | Alamat `/dashboard` sama; `/dashboard` mengalihkan pemegang `appointments.manage` ke `/staff/dashboard` (`app/Http/Controllers/Staff/DashboardController.php:28-30`). Dalam satu sidebar tidak pernah tampil dobel: pasien melihat "Beranda", item "Dashboard" disembunyikan (`app-sidebar.tsx:331-338`) | **Dikoreksi:** tidak ada duplikasi di layar; hanya satu tujuan dengan dua label berbeda menurut peran |
| M9 | Label bentrok | "Pasien": grup dan item di sidebar yang sama untuk asisten, dokter, Admin cabang (`app-sidebar.tsx:131-136, 476`). "Dokter": grup (`:485`) dan item Admin (`:208-214`) **tidak pernah muncul bersamaan** pada lima peran standar; hanya akun ganda dokter + Admin (`app-sidebar.test.tsx:518`) | Sebagian terverifikasi, sebagian **dikoreksi** |
| M10 | Biaya perubahan | 27 `data-test` sidebar: 24 item + `nav-onboarding`, `nav-account-settings`, `nav-logout` (+3 badge). 37 berkas Browser menyebut `nav-`/`sidebar`/`patient-bottom-nav` (`rg`, 22 Nov). Vitest menu: `app-sidebar.test.tsx` 71 deklarasi = 89 kasus (61 `it` + 10 `it.each`), `patient-bottom-nav.test.tsx` 10 kasus, `patient-layout.test.tsx` 6, `patient-top-bar.test.tsx` 2, `user-menu-content.test.tsx` 2 | Terverifikasi (data awal "27/37" benar) |

## 3. Opsi

Yang **tidak berubah di semua opsi:** semua halaman dan alamatnya, semua izin dan pengecekan Policy di server, lonceng notifikasi (D-19), Admin tanpa cabang/akun tanpa role (1 item "Dashboard"), jadwal publik `/jadwal` tidak masuk menu pasien, nama dan ikon item yang bertahan.

### Opsi 1 — Rapikan yang ganda (pengurangan paling kecil)

**Isi:**
- **1a.** Hapus tombol bawah sidebar. "Pengaturan akun" dan "Keluar" hanya di menu avatar (sudah ada di semua kerangka). Di kerangka onboarding, "Keluar" lewat avatar.
- **1b.** Menu avatar pasien di ponsel hanya berisi "Keluar" (+nama), karena "Akun" sudah ada di bottom nav. Menu avatar di kerangka lain tetap lengkap.
- **1c.** Grup yang hanya berisi satu item tidak menampilkan judul grup; itemnya tetap ada.

**Menu per peran setelah Opsi 1:**

| Peran | Item | Judul grup yang tampil | Catatan |
|---|---|---|---|
| Pasien | 5 (sama) | Pasien | bottom nav 5 (sama); avatar: Keluar |
| Asisten | 11 (sama) | Hari ini, Pasien, Praktik; "Delegasi" dan "Audit log" tanpa judul | |
| Dokter | 12 (sama) | Hari ini, Pasien, Praktik, Dokter; "Audit log" tanpa judul | |
| Admin cabang | 12 (sama) | Hari ini, Praktik, Administrasi; "Pasien" tanpa judul | |
| Superadmin | 10 (sama) | Administrasi; "Dashboard" dan "Laporan" tanpa judul | |
| Admin tanpa cabang/tanpa role | 1 | tidak ada | |

**Dibuang/digabung/dipindah:** hanya duplikasi (tombol bawah sidebar; "Pengaturan akun" di avatar pasien ponsel) dan judul grup 1 item. Tidak ada halaman digabung.

**Keputusan lama yang diganti (hanya bagian ini):**
- `design/03` §2.1 baris 55 "Bawah sidebar: Pengaturan akun dan Keluar" dan diagram baris 29–31; kalimat penutup D-112 ("lalu 'Pengaturan akun' dan 'Keluar' di bawah"); dokumen `design/03` §2.1 baris 54 (judul grup).
- **D-94 butir A1–A2** dan `design/03` §8 baris 287 (sidebar onboarding "Onboarding" + "Keluar"): menjadi sidebar hanya "Onboarding"; "Keluar" lewat avatar. D-94 A3 tetap.
- Bagian tampilan judul grup pada D-174 butir (c) ("grup Dokter berisi hanya Delegasi") dan D-250 butir 3 ("grup Administrasi berisi hanya Audit log"); hak lihat item tetap.
- `design/03` §2.2 butir 2 (isi menu avatar) untuk kerangka pasien ponsel (1b).

**Berkas kode terdampak:** `components/app-sidebar.tsx` (hapus footer, impor), `components/nav-account.tsx` (dihapus; hanya dipakai `app-sidebar.tsx`), `components/nav-main.tsx` (judul grup opsional), `components/user-menu-content.tsx` dan `layouts/patient/patient-top-bar.tsx` (1b). Semuanya sudah termasuk daftar T12.4b di `m12-fase-3.md` baris 46, tetapi **sebagian juga milik jalur A** (§4).

**Test terdampak:**
- Vitest `app-sidebar.test.tsx`: 2 test footer ditulis ulang/dipindahkan (`:652-690`, onboarding dan "tetap ada Pengaturan akun"); 9 test yang menegaskan judul grup berisi satu item tampil: `:227, 258, 361, 409, 452` (Administrasi dengan satu item), `:635, 646` (Praktik berisi hanya Laporan), `:813` (Hari ini berisi hanya Dashboard), `:1055` (Dokter berisi hanya Delegasi). Pencarian teks menemukan 31 blok (32 kasus) dari 71 blok (89 kasus) yang menyebut footer atau judul grup; yang pasti berubah adalah 11 di atas. Matriks per peran (`:1446-1454`) **tidak berubah** (memilih `[data-sidebar="content"]`, di luar footer). `user-menu-content.test.tsx` (2 test) bertambah satu kasus untuk 1b; `patient-top-bar.test.tsx` bertambah satu kasus.
- Browser (4 berkas): `AppShellTest.php:83-92, 122-129` (tombol bawah sidebar, `nav-account-settings`, `nav-logout`), `AssignmentOnboardingFlowTest.php:125-144` (sidebar onboarding "Onboarding" + "Keluar"); `AcceptConsentFlowTest.php:48` dan `ChangeTemporaryPasswordFlowTest.php:33` (`assertMissing nav-logout`: tetap benar, hanya dicek ulang).
- Dokumen: `design/03` §2.1, §2.2, §8; `design/07` baris 40 tidak berubah.

**Klik sebelum → sesudah:**

| Alur | D | P |
|---|---|---|
| Pengaturan akun (petugas, Admin, Superadmin) | 1 → 2 | 2 → 2 |
| Keluar (petugas, Admin, Superadmin) | 1 → 2 | 2 → 2 |
| Pasien: Pengaturan akun | 1 → 2 | 1 → 1 |
| Pasien: Keluar | 1 → 2 | 2 → 2 |
| Alur kerja lain | tetap | tetap |

**Risiko:**
- Tombol "Keluar" tidak lagi terlihat langsung di desktop; pengguna yang terbiasa menekan di bawah sidebar mencari ke atas kanan.
- Halaman keterangan akun (`dashboard`) tidak punya tombol Keluar sendiri; "Keluar" ada di avatar (`design/06` baris `dashboard`, MT-T10.6-01). Tetap tersedia.
- Pasien ponsel di halaman Pengaturan akun memakai kerangka petugas (M5): avatar tetap berisi "Pengaturan akun" di kerangka itu, bukan versi 1b (1b hanya di `PatientTopBar`).
- Tidak ada fungsi yang hanya bisa dicapai lewat alamat. Tidak ada pertentangan dengan PRD §11.1–§11.4 (PRD mendaftar halaman, bukan item menu).
- Aksesibilitas: judul grup yang disembunyikan tidak punya nama untuk pembaca layar; gunakan `aria-label` tetap pada daftar (diputuskan saat T12.4b).

### Opsi 2 — Satu pintu per topik (menengah)

**Isi:** Opsi 1 (1a, 1b, 1c) ditambah:
- **2a. Pasien.** Hapus "Kontrol" dari sidebar desktop; Kontrol tetap lewat tab di Riwayat dan kartu Beranda (dua jalur yang sudah ada di semua perangkat, M6). "Riwayat" di sidebar aktif juga di `/follow-ups` (sama seperti bottom nav, `patient-bottom-nav.tsx:34`). Bottom nav tetap 5.
- **2b. Jadwal + Sesi → satu item "Jadwal"** dengan tab tautan "Sesi" (pola D-192 b: tiap tab URL sendiri). Aturan pemilihan: hanya pasangan dengan **izin yang sama** (`schedules.manage` untuk keduanya, `app-sidebar.tsx:311-312`). PRD §11.2 menulis satu baris "Pengelolaan jadwal" dan §11.3 satu baris "Praktik saya".
- **2c. Asisten + Delegasi (hanya dokter) → satu item "Asisten"** dengan tab tautan "Delegasi" (kedua item dokter memakai syarat sama `showDoctorGroup`, `app-sidebar.tsx:424-442`). Asisten tetap melihat "Delegasi" sendiri (izin berbeda).
- **2d. Pengaturan sistem + Kondisi gigi → satu item "Pengaturan sistem"** dengan tab tautan "Kondisi gigi" (izin sama `settings.manage`, `app-sidebar.tsx:220, 228`). Hanya Superadmin.

**Menu per peran setelah Opsi 2:**

| Peran | Item | Susunan |
|---|---|---|
| Pasien | sidebar 4, bottom nav 5 | Beranda, Daftar, Keluarga, Riwayat (sidebar); Beranda, Daftar, Keluarga, Riwayat, Akun (bottom nav) |
| Asisten | 10 | Hari ini: Dashboard, Persetujuan, Antrean, Daftar walk-in · Pasien: Pasien, Permintaan perubahan · Praktik: **Jadwal (+tab Sesi)**, Laporan · Delegasi, Audit log tanpa judul |
| Dokter | 10 | Hari ini (4) · Pasien: Pasien, Permintaan perubahan · Praktik: **Jadwal (+tab Sesi)**, Laporan · **Asisten (+tab Delegasi)**, Audit log tanpa judul |
| Admin cabang | 11 | Hari ini (4) · Pasien tanpa judul · Praktik: **Jadwal (+tab Sesi)**, Laporan · Administrasi: Pengguna, Cabang, Dokter, Audit log |
| Superadmin | 9 | Dashboard, Laporan tanpa judul · Administrasi: Pengguna, Cabang, Dokter, **Pengaturan sistem (+tab Kondisi gigi)**, Teks persetujuan, Audit log, WhatsApp |

**Dibuang/digabung/dipindah:** Kontrol keluar dari sidebar pasien; Sesi → tab di Jadwal; Delegasi (dokter) → tab di Asisten; Kondisi gigi → tab di Pengaturan sistem.

**Keputusan lama yang diganti (tambahan atas Opsi 1):**
- D-190 (a) bagian "item sidebar 'Kontrol'" dan D-192 (a) bagian urutan sidebar "sebelum Kontrol"; `design/03` §2.1 baris 82 dan §3.1 baris 199 (Kontrol di sidebar).
- D-91/D-102 bagian "Sesi" sebagai item menu sendiri di grup Praktik (`design/03` §2.1 baris 76–77).
- D-84, D-171, D-174 butir (c) bagian "Delegasi" sebagai item menu dokter dan **badge "Delegasi N"** (`design/03` §2.1 baris 102–104).
- D-215 (f) bagian "Kondisi gigi" sebagai item menu (`design/03` §2.1 baris 92).
- **Aturan `design/03` §7 baris 270 "Tab tidak dipakai untuk menggantikan menu"** harus diberi pengecualian (aturan desain, bukan D-xx).
- `design/03` §2.1 baris 98 dan 100 (daftar persis Admin cabang, dokter, asisten) harus ditulis ulang; D-242 butir 3 dan D-250 butir 3 tidak berubah isinya, hanya daftar menunya.

**Berkas kode terdampak:** semua berkas Opsi 1 + `components/app-sidebar.tsx` (gabung item) + komponen tab tautan baru bersama (seperti `components/visits-history/patient-history-tabs.tsx`) + **halaman milik jalur lain** (tambahan tab): `pages/staff/{schedules,sessions,assistants,delegations}/index.tsx`, `pages/admin/{settings,tooth-conditions}.tsx` (jalur F2); `layouts/patient/patient-bottom-nav.tsx` tidak berubah. Backend: bila badge "Delegasi N" tetap, `HandleInertiaRequests.php` tidak berubah.

**Test terdampak:**
- Vitest `app-sidebar.test.tsx`: pencarian teks menemukan 46 blok (48 kasus) dari 71 blok (89 kasus) yang menyebut footer, judul grup, Sesi, Jadwal, Kontrol, Delegasi, Asisten, Pengaturan sistem, atau Kondisi gigi (per item: Sesi 6, Jadwal 6, Kontrol 2, Delegasi 12, Asisten 6, Pengaturan sistem 9, Kondisi gigi 6; angka saling tumpang tindih; angka pasti ditetapkan saat T12.4b). Matriks per peran: 5 dari 6 baris berubah (semua kecuali Admin tanpa cabang). `patient-bottom-nav.test.tsx` tidak berubah. Test tab baru ditulis lebih dulu.
- Browser (18 berkas = 4 dari Opsi 1 + 14): `ScheduleManagementFlowTest`, `SessionManagementFlowTest`, `AdminBranchWorkAreasFlowTest` (`nav-practice-sessions`); `StaffDelegationsIndexTest`, `AssistantDelegationsIndexTest`, `AssistantInviteFlowTest` (`nav-doctor-assistants`/`-delegations`); `PatientSidebarTest`, `PatientFollowUpsTest` (`nav-patient-follow-ups`); `SystemSettingFlowTest`, `ToothConditionManagementFlowTest`, `UserManagementFlowTest`, `AuditLogFlowTest`, `ConsentTextManagementFlowTest`, `DoctorManagementFlowTest` (menyebut `nav-admin-settings`/`-tooth-conditions`). Sebagian hanya memakai id itu sebagai jalan menuju halaman.
- Dokumen: `design/03` §2.1, §3.1, §7; `design/06` (baris halaman bertab); `03-system-design.md` pohon halaman §2.3 (bila tab dianggap bagian halaman); `08-testing.md` bagian menu.

**Klik sebelum → sesudah (selain tabel Opsi 1):**

| Alur | D | P |
|---|---|---|
| Sesi (asisten, dokter, Admin cabang) | 1 → 2 | 2 → 3 |
| Delegasi (dokter) | 1 → 2 | 2 → 3 |
| Kondisi gigi (Superadmin) | 1 → 2 | 2 → 3 |
| Pasien: Kontrol dari halaman lain | 1 → 2 | 2 → 2 |
| Pasien: Kontrol dari Beranda | 1 → 1 | 1 → 1 |
| Persetujuan, Antrean, Walk-in, Pasien, Jadwal, Laporan, Asisten | tetap | tetap |

**Risiko:**
- **Menyentuh berkas milik jalur lain** (§4).
- Sesi dipakai harian oleh asisten/dokter; menjadi 2 klik. Bila "Sesi" punya tab yang tidak mencolok, ada risiko tidak ditemukan (aksesibilitas: tab tautan memakai `aria-current`, `design/03` §7 baris 277).
- Badge "Delegasi N" (D-174) kehilangan tempat; keputusan di Pertanyaan P6.
- Kontrol hilang dari sidebar desktop pasien: pasien yang biasa memakai menu ini harus lewat Riwayat atau Beranda.
- Tidak ada kemampuan PRD yang hilang: Sesi, Delegasi, Kondisi gigi, Kontrol tetap halaman sendiri dengan alamat sendiri (PRD §11.1 "Tindak lanjut", §11.2 "Pengelolaan jadwal", §11.3 "Delegasi kewenangan", §11.4 "Konfigurasi"). Tidak ada fungsi yang hanya bisa dicapai lewat alamat selama tab tampil.

### Opsi 3 — Menu pendek dan datar (paling berani)

**Isi:** Opsi 2 ditambah:
- **3a. Daftar datar tanpa judul grup** untuk semua peran. Urutan relatif sama seperti sekarang.
- **3b. Persetujuan + Permintaan perubahan → satu item "Persetujuan"** dengan tab tautan "Perubahan medis" (dokter, asisten). Admin tidak punya Permintaan perubahan, jadi tanpa tab.
- **3c. Daftar walk-in keluar dari menu** dan dijadikan tombol tetap di halaman Pasien (hari ini hanya muncul saat pencarian kosong, `pages/staff/patients/index.tsx:122-130`; menjadi tombol di kepala halaman, mengikuti halaman tabel D-255).
- **3d. Cabang + Dokter → satu item "Cabang"** dengan tab tautan "Dokter" (izin sama `branches.manage`, `app-sidebar.tsx:206, 213`); untuk Admin cabang dan Superadmin.
- **3e. Teks persetujuan dan WhatsApp → tab di "Pengaturan sistem"** (izin berbeda: tab tampil per izin).
- **3f. Pasien:** "Akun" keluar dari bottom nav (jadi 4 tujuan, sama dengan sidebar); menu avatar pasien ponsel kembali lengkap (1b dibatalkan).
- "Audit log" **tidak** diubah (keputusan user D-250 butir 3; D-242 butir 3d).

**Menu per peran setelah Opsi 3 (tanpa judul grup):**

| Peran | Item | Daftar |
|---|---|---|
| Pasien | sidebar 4, bottom nav 4 | Beranda, Daftar, Keluarga, Riwayat (+tab Kontrol) |
| Asisten | 8 | Dashboard, **Persetujuan (+tab Perubahan medis)**, Antrean, **Pasien (+tombol Daftar walk-in)**, **Jadwal (+tab Sesi)**, Laporan, Delegasi, Audit log |
| Dokter | 8 | Dashboard, **Persetujuan (+tab Perubahan medis)**, Antrean, **Pasien (+tombol Daftar walk-in)**, **Jadwal (+tab Sesi)**, Laporan, **Asisten (+tab Delegasi)**, Audit log |
| Admin cabang | 9 | Dashboard, Persetujuan, Antrean, **Pasien (+tombol Daftar walk-in)**, **Jadwal (+tab Sesi)**, Laporan, Pengguna, **Cabang (+tab Dokter)**, Audit log |
| Superadmin | 6 | Dashboard, Laporan, Pengguna, **Cabang (+tab Dokter)**, **Pengaturan sistem (+tab Kondisi gigi, Teks persetujuan, WhatsApp)**, Audit log |

**Dibuang/digabung/dipindah (tambahan atas Opsi 2):** Permintaan perubahan → tab Persetujuan; Daftar walk-in → tombol di Pasien; Dokter (admin) → tab Cabang; Teks persetujuan dan WhatsApp → tab Pengaturan sistem; Akun → hanya lewat avatar; judul grup dihapus.

**Keputusan lama yang diganti (tambahan atas Opsi 2):**
- **D-112** (urutan grup Hari ini → Pasien → Praktik → Dokter → Administrasi) dan test "urutan grup" (`app-sidebar.test.tsx:578-604`).
- D-129 butir 3 (item "Daftar walk-in" di menu), D-122 (badge Persetujuan: harus memutuskan apakah digabung dengan hitungan perubahan), D-177 (item "Permintaan perubahan" dan badge).
- D-77/D-79/D-81/D-109 bagian item Cabang dan Dokter (Admin cabang, `design/03` §2.1 baris 84–86, 98); D-203 (c) (item WhatsApp); D-217 (item Teks persetujuan).
- **DL-49** dan D-47 bagian bottom nav 5 tujuan "Akun"; D-192 (a) "bottom nav lengkap lima tujuan"; `design/03` §3 tabel, §3.1 baris 198 dan 202.
- Aturan `design/03` §7 baris 270 (tab tidak menggantikan menu) diganti, sama seperti Opsi 2.

**Berkas kode terdampak:** semua berkas Opsi 2 + `layouts/patient/patient-bottom-nav.tsx` (hapus "Akun") + halaman tambahan milik jalur lain: `pages/staff/{approvals,change-requests}/index.tsx`, `pages/admin/{branches,doctors,whatsapp}.tsx` dan `pages/admin/consent-texts/**` (jalur F2), `pages/staff/patients/index.tsx` (jalur F1, tombol walk-in), `pages/staff/walk-in/**` (jalur A). Backend: `HandleInertiaRequests.php` + 2 Resource hitungan bila badge digabung; `Staff/DashboardController` **tidak** berubah.

**Test terdampak:**
- Vitest: `app-sidebar.test.tsx` pencarian teks menemukan 62 blok (73 kasus) dari 71 blok (89 kasus) yang menyebut item atau judul yang berubah (tambahan per item: Persetujuan 7, Antrean 7, walk-in 9, Permintaan perubahan 7, Cabang 7, Dokter 9, WhatsApp 11, Teks persetujuan 6; saling tumpang tindih; angka pasti saat T12.4b); `patient-bottom-nav.test.tsx` (kasus "lima tujuan", Akun; 10 kasus); `patient-layout.test.tsx` bila menyebut Akun (6 kasus); `user-menu-content.test.tsx`.
- Browser (28 berkas = 18 dari Opsi 2 + 10): `AdminBranchOwnFlowTest`, `AdminDoctorPracticeFlowTest`, `AppointmentApprovalFlowTest`, `StaffChangeRequestsIndexTest`, `WhatsappConnectionFlowTest` (`nav-admin-*`, `nav-approvals`, `nav-change-requests`); `PatientAppointmentShowTest`, `PatientHomeTest`, `PatientShellTest`, `PatientVisitsTest`, `ResponsiveLayoutTest` (`patient-bottom-nav`).
- Dokumen: `design/03` §2.1 (hampir seluruh), §3, §3.1, §7, §8; `design/06`; `03-system-design.md` §2.3; `08-testing.md`; D-xx yang disebut ditandai Diganti oleh orchestrator.

**Klik sebelum → sesudah (selain tabel Opsi 1 dan 2):**

| Alur | D | P |
|---|---|---|
| Daftar walk-in (asisten, dokter, Admin cabang) | 1 → 2 | 2 → 3 |
| Permintaan perubahan (asisten, dokter) | 1 → 2 | 2 → 3 |
| Dokter (Admin cabang, Superadmin) | 1 → 2 | 2 → 3 |
| Teks persetujuan, WhatsApp (Superadmin) | 1 → 2 | 2 → 3 |
| Pasien: Pengaturan akun | 1 → 2 | 1 → 2 |

**Risiko:**
- **Daftar walk-in** adalah pekerjaan harian asisten (PRD §11.2, BOOK-18); naik ke 2 klik, dan tombolnya sangat bergantung pada halaman Pasien yang sedang dikerjakan jalur F1 (MT-T12.7a-01).
- Persetujuan pendaftaran (mendesak, harian) dan Permintaan perubahan medis (klinis) berbagi satu menu; tab kedua bisa terlewat. PRD §11.2/§11.3 memisahkan keduanya sebagai baris halaman; tetap halaman sendiri dengan alamat sendiri, jadi **tidak bertentangan**, tetapi harus dicek bersama user (P4, P6).
- Daftar datar tanpa judul menghilangkan petunjuk "Hari ini/Pasien/Praktik" yang dipakai D-112; pada 6–9 item risikonya kecil, tetapi tetap perubahan kebiasaan.
- Pasien: "Akun" hanya lewat avatar (2 klik) dan halaman Pengaturan akun memakai kerangka petugas (M5); lebih tidak mudah ditemukan oleh pengguna yang kurang akrab (SOUL B1 "jelas untuk segala usia").
- Perubahan terbesar: banyak berkas milik jalur A, F1, F2 (§4), dan 5+ keputusan user ditandai Diganti.
- Tidak ada kemampuan PRD yang hilang: setiap halaman tetap ada dengan alamat sendiri. Tab dan tombol tampil menurut izin yang sama dengan izin item menu sekarang, jadi tidak ada halaman yang hanya bisa dicapai lewat alamat.

## 4. Catatan untuk orchestrator (bukan pertanyaan user)

- **Batas kepemilikan.** `m12-fase-3.md` baris 43 memberi jalur A: `layouts/**`, `components/{app-*,nav-*,user-*}.tsx` + test; baris 46 memberi jalur C T12.4b daftar berkas yang sama. T12.4b hanya aman setelah jalur A merge ke `staging` (wave 3 sudah sesuai). Opsi 2 dan 3 juga menambah tab pada halaman milik **A** (`pages/staff/walk-in/**`), **F1** (`pages/staff/patients/**`), dan **F2** (`pages/staff/{sessions,schedules,assistants,delegations,approvals,change-requests}/**`, `pages/admin/**`); butuh perluasan kepemilikan C atau urutan sesudah A, F1, F2 merge.
- Halaman yang sama sedang dirombak (`ui/table`, paginasi, kolom cari: T12.3, T12.7a, T12.7b). Menambah tab pada halaman itu sebaiknya satu langkah dengan jalur pemilik, bukan terpisah.
- Angka di dokumen ini diambil dari `staging` sebelum T12.1 merge; hitung ulang bila jalur A mengubah markup sidebar.
- Hasil `[VERIFIKASI]`: semua angka "Data awal dari orchestrator" sudah diperiksa; koreksi ada di M2, M5, M7, M8, M9 (§2). Tidak ada dokumen bersama yang diubah.

## 5. Rekomendasi (bukan keputusan)

Rekomendasi: **Opsi 2**, karena mengurangi 1–3 item pada setiap peran dan menghapus semua duplikasi tanpa membongkar susunan grup (D-112) dan tanpa memindahkan pekerjaan harian (Persetujuan, Antrean, Daftar walk-in) menjadi 2 klik; Opsi 3 menyentuh paling banyak keputusan lama dan berkas jalur lain, dan Opsi 1 tidak mengurangi daftar terpanjang (12 item).

Jika user ingin langkah paling aman lebih dulu: **Opsi 1 sekarang**, Opsi 2 atau Opsi 3 menyusul (Opsi 2 adalah Opsi 1 + 4 tambahan yang terpisah dan bisa dipilih satu per satu).

## 6. Pertanyaan terbuka untuk user

Tidak bisa diputuskan dari dokumen atau kode:

1. **P1 — Tombol "Keluar" di bawah sidebar.** Setuju hanya lewat menu avatar (desktop 1 → 2 klik)? Tidak ada jalur lain untuk pasien ponsel, jadi avatar pasti dipertahankan. (Opsi 1–3)
2. **P2 — Judul grup 1 item.** Disembunyikan (Opsi 1c), atau tetap tampil? Bisa dipilih terpisah dari 1a dan 1b.
3. **P3 — Pasien.** "Kontrol" keluar dari sidebar desktop (2a)? "Akun" tetap di bottom nav (Opsi 1–2) atau hanya lewat avatar (Opsi 3f)?
4. **P4 — Tab menggantikan menu.** `design/03` §7 baris 270 melarangnya. Boleh diberi pengecualian untuk pasangan berizin sama (Opsi 2) atau juga berizin berbeda (Opsi 3)? Bentuknya tab tautan (tiap tab URL sendiri, seperti Riwayat | Kontrol) bukan satu halaman gabungan.
5. **P5 — Superadmin.** Tetap tanpa menu kerja harian (akses lewat Dashboard dan alamat), atau diberi? Usulan ini **tidak menambah** menu; pertanyaan hanya untuk memastikan pilihan sadar (M3).
6. **P6 — Badge.** Bila "Delegasi" menjadi tab di "Asisten" (Opsi 2c) dan "Permintaan perubahan" tab di "Persetujuan" (Opsi 3b): badge dipindah ke tab, digabung ke item induk, atau dihapus?
7. **P7 — Audit log dokter/asisten.** Satu-satunya cara menghapus grup 1 item "Administrasi" tanpa menyembunyikan judulnya adalah memindahkan "Audit log" ke menu avatar; **tidak diusulkan** karena D-250 butir 3 keputusan user. Tetap di sidebar?
8. **P8 — Halaman Pengaturan akun bagi pasien ponsel.** Tetap memakai kerangka petugas (hamburger, tanpa bottom nav), atau memakai kerangka pasien (bottom nav tetap tampil)? Ini keputusan yang `design/03` §3.1 baris 197 sebut "masih menunggu" dan menentukan arti "Akun" di bottom nav (M5).
9. **P9 — Daftar walk-in (Opsi 3c).** Bila dipindah ke halaman Pasien, tetap 2 klik di setiap alur harian asisten; masih diterima?
