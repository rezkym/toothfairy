# Design 03 — Layout & Navigasi

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026 |
| Sumber | `[PNG]` P1–P9, `[D-16]`, `[D-17]`, `[DL-49]`, tasteskill *app screens* §3–4, §12 `[TASTE]`, pohon halaman `03-system-design.md` §2.3 |
| Nilai | Semua ukuran/warna merujuk `02-design-tokens.md` |

## 1. Dua kerangka (shell)

| Kerangka | Dipakai oleh | Layout kit yang diubah [KIT] |
|---|---|---|
| **Kerangka aplikasi** | Petugas (asisten, dokter), Admin, Superadmin, dan pasien di layar ≥1024px | Layout sidebar kit `AppSidebarLayout` di `resources/js/layouts/app/app-sidebar-layout.tsx` (hasil VERIFIKASI §2.4) |
| **Kerangka pasien ponsel** | Pasien di layar <1024px | Layout yang sama, sidebar diganti top bar + bottom nav [DL-49] |
| **Kerangka auth** | Login, daftar akun, lupa password/OTP, kode reset dari klinik [D-36], ganti password sementara, persetujuan data | Layout auth kit (kartu di tengah) dengan token baru |
| **Kerangka publik** | Jadwal & sisa kuota tanpa login [DL-43] | Top bar sederhana (logo + "Masuk" + "Daftar akun") + lembar konten |

## 2. Kerangka aplikasi (desktop ≥1024px)

```
┌───────────────────────────────────────────────────────────────────────┐
│ [logo] Poli Gigi            (latar --background)    (🔔•) (◯ Nama ▾) │  top bar 64px
│ ┌──────────┐ ┌───────────────────────────────────────────────────────┐│
│ │ sidebar  │ │ lembar konten putih, radius 24, border --border       ││
│ │ 248px    │ │  breadcrumb                                            ││
│ │ (ikon +  │ │  header halaman (h1, meta, angka penting, 1 aksi)     ││
│ │  tulisan)│ │  tab pill (bila ada)                                  ││
│ │          │ │  isi                                                  ││
│ │ ──────── │ │                                                       ││
│ │ Pengatur.│ │                                                       ││
│ │ Keluar   │ │                                                       ││
│ └──────────┘ └───────────────────────────────────────────────────────┘│
└───────────────────────────────────────────────────────────────────────┘
```

### 2.1 Sidebar [D-16]

**Ukuran dan tampilan**

- Lebar **248px** saat terbuka, **72px** saat diciutkan (ikon saja, seperti PNG P2).
- Tombol ciutkan ada di bawah logo: tombol ikon 40×40px di atas grup menu, `aria-label` + tooltip "Ciutkan menu" saat terbuka dan "Lebarkan menu" saat diciutkan [D-46].
- Status buka/ciut disimpan per perangkat (fitur bawaan sidebar shadcn kit, cookie `sidebar_state`; hasil VERIFIKASI §2.4).
- Latar sama dengan halaman (`--background`), **tanpa** garis pemisah. Sidebar tidak boleh gelap atau berwarna [TASTE §3.2].

**Item menu**

- Tinggi 40px, radius kontrol, ikon 20px + label 14px/500.
- Item **aktif**: latar `--card` (putih) + border `--border` + ikon `--primary` + label `--foreground` 600 (meniru lingkaran putih aktif di PNG).
- Hover: `--sidebar-hover`.
- Saat diciutkan, setiap ikon wajib punya tooltip dan `aria-label`.

**Grup dan isi**

- Judul grup: 12px/500 `--muted-foreground`, huruf biasa (bukan kapital).
- Bawah sidebar: "Pengaturan akun" dan "Keluar" (PNG P2).
- Item yang tidak diizinkan role **tidak ditampilkan** (tetap dicek di server [PRD §4.4 butir 6]).

**Hitungan di item**: hanya untuk antrean pekerjaan, berupa angka di kanan label (badge `neutral`, **bukan** merah):

- "Persetujuan 4" = jumlah `pending_approval` dalam scope;
- "Permintaan perubahan 2" = `pending` untuk dokter;
- "Delegasi 1" = permintaan delegasi `pending` untuk dokter [D-32].

**Urutan grup** [D-112, keputusan user 10 Nov 2026; sesuai `components/app-sidebar.tsx`]: Hari ini → **Pasien** → **Praktik** → Dokter → Administrasi; "Pengaturan akun" dan "Keluar" di bawah. Pasien berada di atas Praktik (ditetapkan D-112); grup yang tidak punya item untuk role/izin pengguna tidak tampil. Dikunci test `resources/js/components/app-sidebar.test.tsx` ("urutan grup: Pasien, Praktik, lalu Dokter").

**Isi menu per role** (nama halaman = pohon `03-system-design.md` §2.3):

| Grup | Item (label UI) → halaman | Role |
|---|---|---|
| Hari ini | Dashboard → `staff/dashboard` | assistant, doctor, admin (cabang) [diubah D-242, MT-T10.3-02] |
| | Persetujuan → `staff/approvals/index` | assistant, doctor, admin (cabang) [diubah D-242, MT-T10.3-02] |
| | Antrean → `staff/queue/show` (sesi yang sedang/akan berjalan hari ini; sesi dipilih di header bila lebih dari satu) | assistant, doctor, admin (cabang) [diubah D-242, MT-T10.3-02] |
| | Daftar walk-in → `staff/walk-in/create` | assistant, doctor, admin (cabang) [diubah D-242, MT-T10.3-02] |
| Pasien | Pasien → `staff/patients/index` | assistant, doctor, admin (cabang) [diubah D-242, MT-T10.3-02] |
| | Permintaan perubahan → `staff/change-requests/index` | assistant, doctor |
| Praktik | Jadwal → `staff/schedules/index` | assistant, doctor, admin (cabang) [diubah D-242, MT-T10.3-02] |
| | Sesi → `staff/sessions/index` | assistant, doctor, admin (cabang) [diubah D-242, MT-T10.3-02] |
| | Laporan → `staff/reports/index` | izin `reports.view` (asisten, dokter, Admin cabang, Superadmin) [D-209, D-210; diubah D-242 butir 2] |
| Dokter | Asisten → `staff/assistants/index` | doctor |
| | Delegasi → `staff/delegations/index` (asisten juga melihat item ini untuk meminta izin edit) [D-32] | assistant, doctor |
| Administrasi | Pengguna, Cabang, Dokter, Pengaturan sistem, Kondisi gigi, Teks persetujuan, Audit log, WhatsApp → `admin/*` | admin (cabang: Pengguna, Cabang, Dokter, Audit log — [diubah D-242 butir 3, D-244 butir 2]), superadmin (semua; sesuai permission glossary §4) |
| Pasien (desktop) | Beranda, Daftar, Keluarga, Riwayat, Kontrol | patient |

**Pemasangan grup Administrasi [D-77]:** `components/app-sidebar.tsx` menampilkan grup "Administrasi" bila `auth.user.permissions` memuat `branches.manage` (tanpa syarat role; hanya visibilitas menu, server tetap memeriksa Policy). Isinya baru "Cabang" (`admin/branches`, ikon `Building2`) lalu "Dokter" (`admin/doctors`, ikon `Stethoscope`) [D-79]; item lain (Pengguna, Pengaturan sistem, Kondisi gigi, Teks persetujuan, Audit log, WhatsApp) ditambahkan di tiket yang membuat halamannya, dengan izin masing-masing.

**Pembaruan grup Administrasi [D-81]:** grup tampil bila `auth.user.permissions` memuat `branches.manage` **atau** `users.manage`; tiap item sesuai izinnya sendiri. Isi saat ini berurutan: "Pengguna" (`admin/users`, ikon `UserCog`, `users.manage`), "Cabang", "Dokter" (`branches.manage`).

**Pembaruan grup Administrasi [D-109]:** item keempat "Pengaturan sistem" (`admin/settings`, ikon `SlidersHorizontal`, `data-test="nav-admin-settings"`, izin `settings.manage`) menyusul "Dokter"; grup tampil bila ada minimal satu item yang izinnya dimiliki.

**Pembaruan grup Administrasi [D-203]:** item "WhatsApp" (`admin/whatsapp`, ikon `MessageCircle`, `data-test="nav-admin-whatsapp"`, izin `whatsapp.manage`, tanpa syarat role) menjadi item **terakhir** grup (Kondisi gigi, Teks persetujuan, Audit log nanti disisipkan sebelumnya). Hanya visibilitas menu; server tetap memeriksa `can:whatsapp.manage`.

**Pembaruan grup Administrasi [D-215]:** item "Kondisi gigi" (`admin/tooth-conditions`, ikon `Smile` karena lucide tidak punya ikon gigi, `data-test="nav-admin-tooth-conditions"`, izin `settings.manage`, tanpa syarat role) berada **setelah** "Pengaturan sistem" dan **sebelum** "WhatsApp". Isi saat ini berurutan: Pengguna, Cabang, Dokter, Pengaturan sistem, Kondisi gigi, WhatsApp. Hanya visibilitas menu; server tetap memeriksa `ToothConditionPolicy`.

**Pembaruan grup Administrasi [D-217]:** item "Teks persetujuan" (`admin/consent-texts`, ikon `ScrollText`, `data-test="nav-admin-consent-texts"`, izin `consent-texts.manage`, tanpa syarat role, aktif juga di `/admin/consent-texts/{id}`) berada **setelah** "Kondisi gigi" dan **sebelum** "WhatsApp". Isi saat ini berurutan: Pengguna, Cabang, Dokter, Pengaturan sistem, Kondisi gigi, Teks persetujuan, WhatsApp. Hanya visibilitas menu; server tetap memeriksa `ConsentTextPolicy`.

**Pembaruan grup Administrasi [D-219]:** item "Audit log" (`admin/audit-log`, ikon `FileClock`, `data-test="nav-admin-audit-log"`, izin `audit-log.view`, tanpa syarat role, satu route sehingga tanpa `activePrefixes`) berada **setelah** "Teks persetujuan" dan **sebelum** "WhatsApp". Isi saat ini berurutan: Pengguna, Cabang, Dokter, Pengaturan sistem, Kondisi gigi, Teks persetujuan, Audit log, WhatsApp. Hanya visibilitas menu; server tetap memeriksa `Gate::authorize('audit-log.view')` (tanpa bypass role).

**Menu Admin cabang [D-242 butir 2–3, D-244 butir 2–3, MT-T10.3-02, MT-T10.4-01..04]:** Admin ber-cabang (role `admin` + izin paketnya) melihat **persis** daftar ini, urut grup: **Hari ini** — Dashboard, Persetujuan, Antrean, Daftar walk-in; **Pasien** — Pasien (tanpa "Permintaan perubahan"); **Praktik** — Jadwal, Sesi, Laporan; **Administrasi** — Pengguna, Cabang, Dokter, Audit log (tanpa Pengaturan sistem, Kondisi gigi, Teks persetujuan, WhatsApp); tanpa grup Dokter (Asisten/Delegasi) dan tanpa menu klinis. Syarat tampil menu kerja harian: (role doctor ATAU assistant ATAU admin) + izin yang sama seperti sebelumnya (konstanta `hasDailyWorkRole` di `app-sidebar.tsx`); item Administrasi tetap berbasis izin (`users.manage`, `branches.manage`, `audit-log.view`) sehingga hadir bertahap per microtask. Menu "Dokter" Admin sempat ditahan (`hideForBranchAdmin`) di MT-T10.4-01 dan dihapus di MT-T10.4-02. **Admin tanpa cabang** menerima `permissions: []` dan hanya melihat item Dashboard menuju halaman keterangan akun [D-244 butir 3, D-247]. Daftar persis per peran (6 peran) dikunci test Vitest `app-sidebar.test.tsx`. Keputusan audit menu (MT-T10.3-02): Jadwal publik `/jadwal` **tidak** ditambahkan ke menu pasien login (pasien ke jadwal lewat "Daftar").

**Menu dokter dan asisten: + "Audit log" [D-250 butir 3, D-219, MT-T11.8-01/-02]:** role `doctor` dan `assistant` memegang `audit-log.view` (lingkup praktik), sehingga item "Audit log" (`data-test="nav-admin-audit-log"`) tampil di grup **Administrasi** sebagai item **terakhir** (grup itu kini muncul bagi dokter dan asisten, berisi hanya "Audit log"). Daftar persis (urut tampilan): **Asisten** — Dashboard, Persetujuan, Antrean, Daftar walk-in, Pasien, Permintaan perubahan, Jadwal, Sesi, Laporan, Delegasi, **Audit log**; **Dokter** — Dashboard, Persetujuan, Antrean, Daftar walk-in, Pasien, Permintaan perubahan, Jadwal, Sesi, Laporan, Asisten, Delegasi, **Audit log**; Pasien, Admin cabang, Admin tanpa cabang (hanya Dashboard), dan Superadmin tidak berubah. `app-sidebar.tsx` tidak berubah (menu berbasis izin); yang berubah hanya test Vitest daftar persis (`app-sidebar.test.tsx`) dan test Browser menu. Pada 1440×900 menu panjang menggulir di dalam sidebar; "Audit log" terlihat penuh setelah digulir.

**Pemasangan grup Dokter [D-84]:** `components/app-sidebar.tsx` menampilkan grup "Dokter" bila `auth.user.roles` memuat `doctor` **dan** `auth.user.permissions` memuat `assistants.manage` (hanya visibilitas menu; server tetap memeriksa Policy). Isi: "Asisten" (`staff/assistants/index`, ikon `UserRoundCheck`, `data-test="nav-doctor-assistants"`) lalu "Delegasi" (`staff/delegations/index`, ikon `KeyRound`, `data-test="nav-doctor-delegations"`, syarat tampil sama dengan grup = `MedicalEditDelegationPolicy::viewAny`, tanpa badge) [D-171, MT-T6.3-02]. Grup berada di bawah "Hari ini" dan di atas "Administrasi".

**Item Delegasi asisten dan hitungan "Delegasi N" [D-174, MT-T6.3a-02 bagian B]:** asisten (role `assistant` **dan** izin `medical-records.request-change` = jalur asisten `MedicalEditDelegationPolicy::viewAny`, D-173) melihat grup "Dokter" berisi **hanya** "Delegasi" (item yang sama: `staff/delegations/index`, ikon `KeyRound`, `data-test="nav-doctor-delegations"`), tanpa "Asisten" dan tanpa badge. Untuk dokter (jalur grup D-84) item "Delegasi" memakai field `badge` `NavItem` = shared prop `pendingDelegationRequestsCount` (badge neutral `data-test="nav-doctor-delegations-badge"`, `aria-label` "Delegasi, N menunggu", tidak tampil bila 0 atau saat sidebar diciutkan; pola D-122). User ber-role dokter + asisten mendapat satu item (jalur dokter). Hanya visibilitas menu; server tetap memeriksa Policy.

**Item Dashboard [D-124]:** untuk user berizin `appointments.manage` item "Dashboard" (`data-test="nav-dashboard"`) menuju `staff.dashboard` (`/staff/dashboard`, aktif di halaman itu); user lain tetap menuju `/dashboard` (kit untuk admin/user tanpa role; Beranda pasien sejak T4.9-01). **Revisi [D-137]:** pasien (role patient + `appointments.book-own`) tanpa `appointments.manage` tidak melihat item "Dashboard" dan grup "Hari ini" (tidak dirender bila kosong); tujuan yang sama dipakai item "Beranda" di grup "Pasien". Hanya untuk visibilitas/tujuan menu; `/dashboard` sendiri mengalihkan user berizin di server (03-system-design §2.2).

**Pemasangan item Persetujuan [D-122]:** grup "Hari ini" berisi "Dashboard" lalu "Persetujuan" (`staff/approvals/index`, ikon `ListChecks`, `data-test="nav-approvals"`), tampil bila role doctor/assistant **dan** izin `appointments.manage`. Badge neutral `data-test="nav-approvals-badge"` = shared prop `pendingApprovalsCount` (tidak tampil bila 0 atau saat sidebar diciutkan); `aria-label` link "Persetujuan, N menunggu" bila N>0. Dirender lewat field opsional `badge` pada `NavItem` (`nav-main.tsx`).

**Pemasangan item Daftar walk-in [D-129]:** grup "Hari ini" berisi "Dashboard", "Persetujuan", lalu "Daftar walk-in" (`staff/walk-in/create`, ikon `UserPlus`, `data-test="nav-walk-in"`), tampil bila role doctor/assistant **dan** izin `appointments.manage` **dan** `patients.manage` (`PatientPolicy::viewWalkIn`, D-128). Tanpa badge. Hanya visibilitas menu; server tetap memeriksa Policy.

**Pemasangan item Antrean [D-149]:** grup "Hari ini" berisi "Dashboard", "Persetujuan", "Antrean" (`staff/queue/show`, ikon `ListOrdered`, `data-test="nav-queue"`), lalu "Daftar walk-in". "Antrean" tampil bila role doctor/assistant **dan** izin `queue.manage` (`AppointmentPolicy::viewQueue`, D-148; `appointments.manage` tidak menggantikan). Tanpa badge. Hanya visibilitas menu; server tetap memeriksa Policy.

**Pemasangan item Pasien [D-133]:** grup "Pasien" memuat item "Pasien" (`staff/patients/index`, ikon `Users`, `data-test="nav-patients"`), tampil bila role doctor/assistant **dan** izin `patients.manage` (`PatientPolicy::viewAnyForStaff`, D-132). Grup "Pasien" sudah dipakai item pasien-akun ("Daftar", "Keluarga"); agar user ber-dua-peran tidak mendapat dua judul grup, kedua kelompok digabung dalam **satu** grup "Pasien" berurutan Daftar, Keluarga, lalu Pasien (urutan grup D-112 tidak berubah). "Permintaan perubahan" ditambahkan di tiket yang membuat halamannya (lihat paragraf D-177 di bawah). Hanya visibilitas menu; server tetap memeriksa Policy.

**Pemasangan item Permintaan perubahan [D-177, MT-T6.4-02 bagian B]:** grup "Pasien" memuat "Permintaan perubahan" (`staff/change-requests/index`, ikon `FilePenLine`, `data-test="nav-change-requests"`) sesudah "Pasien". Tampil bila (role `doctor` + `medical-records.view` + `medical-records.edit`) **atau** (role `assistant` + `medical-records.view` + `medical-records.request-change`) — cermin `MedicalChangeRequestPolicy::viewAny` (D-176). Untuk jalur dokter item memakai field `badge` = shared prop `pendingMedicalChangeRequestsCount` (badge neutral `data-test="nav-change-requests-badge"`, `aria-label` "Permintaan perubahan, N menunggu", tidak tampil bila 0 atau saat diciutkan); asisten tanpa badge; user dokter + asisten mendapat satu item (jalur dokter). Item berbadge memberi ruang kanan (`pr-8` di `nav-main.tsx`) agar badge tidak menimpa label; label yang tidak muat di 248px terpotong dengan "…" (nama lengkap tetap di `aria-label`/tooltip). Hanya visibilitas menu; server tetap memeriksa Policy.

**Pemasangan item Laporan [D-209 f, D-210, MT-T8.1-02 bagian B]:** grup "Praktik" memuat "Laporan" (`staff/reports/index`, ikon `ChartColumn`, `data-test="nav-practice-reports"`) sesudah "Sesi". Tampil berdasarkan izin `reports.view` pada `auth.user.permissions` saja, **tanpa syarat role** (berbeda dengan Jadwal/Sesi yang mensyaratkan role doctor/assistant + `schedules.manage`, D-91/D-102). Grup "Praktik" tampil bila punya minimal satu item; Superadmin berizin `reports.view` melihat grup "Praktik" berisi hanya "Laporan". Tanpa badge. Hanya visibilitas menu; server tetap memeriksa Gate `reports.view`. Dikunci `resources/js/components/app-sidebar.test.tsx` ("AppSidebar item Laporan").

`staff/onboarding/show` **tidak** ada di menu: pengguna diarahkan ke sana otomatis selama assignment `pending_configuration` [PRD §11.2].

`staff/appointments/show` **tidak** ada di menu: dibuka dari baris antrean dan persetujuan [D-28].

### 2.2 Top bar

- Tinggi 64px, latar `--background`, tanpa garis.
- Kiri: logo + nama produk ("Poli Gigi" + nama klinik kecil di bawahnya). Logo berupa **teks saja**: "Poli Gigi" (16px/600) + "Klinik Dr. Edrizal Anis" (12px/500 `--muted-foreground`); belum ada logo gambar [D-46].
- Kanan, dengan jarak 8px antarelemen:
  1. **Lonceng notifikasi**:
     - tombol ikon bulat berlatar putih, 44px di ponsel dan 40px di ≥1024px;
     - bila ada yang belum dibaca, tampil titik `--danger-solid` + angka di `aria-label` ("Notifikasi, 3 belum dibaca");
     - jumlah diambil dari `/polling/notifications/unread-count` tiap 10 dtk;
     - klik membuka **panel daftar notifikasi langsung di bawah lonceng** — tidak pindah halaman, untuk semua role [D-19]. Spesifikasi panel: `04-components.md` §8.3.
  2. **Menu user**: *pill* putih berisi avatar inisial + nama + chevron. Isinya: nama & role, "Pengaturan akun", "Keluar".
- Tombol "pesan/chat" di PNG **tidak** dipakai (tidak ada fitur chat).

### 2.3 Lembar konten

- Satu lembar putih (`--card`), radius 24px, border `--border`, padding sesuai `02-design-tokens.md` §7.1.
- Menempel ke kanan dan bawah jendela dengan gutter 24px.
- Lembar **ikut bergulir** bersama halaman; tidak ada scroll di dalam scroll, kecuali tabel lebar (§6).
- Lebar isi: tabel dan daftar memakai lebar penuh lembar. **Form** dibatasi maks 720px agar baris isian tidak terlalu panjang. Teks panjang dibatasi `max-w-prose`.

### 2.4 Hasil VERIFIKASI (MT-T0.9-06, 7 Nov 2026)

- **Nama layout kit:** file `resources/js/layouts/app/app-sidebar-layout.tsx`, default export `AppSidebarLayout`. Dipakai lewat `resources/js/layouts/app-layout.tsx` (impor `AppLayoutTemplate`), yang dipasang `resources/js/app.tsx` untuk semua halaman selain `auth/*`. Komponen kerangka: `app-shell` (SidebarProvider), `app-top-bar` (top bar), `app-sidebar` + `nav-main` + `nav-account` (sidebar), `app-content` (SidebarInset).
- **Cookie sidebar shadcn:** `components/ui/sidebar.tsx` menulis cookie `sidebar_state` (`true`/`false`, `path=/`, umur 7 hari) setiap kali sidebar desktop dibuka/diciutkan. `HandleInertiaRequests` mengirim prop `sidebarOpen` dari cookie itu, dan `bootstrap/app.php` mengecualikannya dari enkripsi cookie. Jadi status bertahan setelah halaman dimuat ulang (dibuktikan `AppShellTest`). Pintasan keyboard bawaan: Ctrl/Cmd + B.
- **Sheet ponsel/tablet:** saat `useIsMobile()` benar, sidebar shadcn dirender sebagai `Sheet` (Radix Dialog) dari kiri dengan state `openMobile`; dibuka lewat `SidebarTrigger`. Batas `useIsMobile` bawaan kit 768px; diubah ke **1024px** (`MOBILE_BREAKPOINT` di `resources/js/hooks/use-mobile.tsx`) sesuai §4 [D-46].
- **Penyesuaian perilaku sheet** (temuan saat test): Radix melewati link saat memilih fokus awal sehingga fokus jatuh ke "Keluar"; fokus awal dipindah ke item menu teratas. Sheet tidak memakai `Dialog.Trigger`, sehingga saat ditutup fokus jatuh ke `<body>`; fokus dikembalikan manual ke tombol "Buka menu". Tooltip item menu hanya dipasang saat sidebar diciutkan, karena tooltip tersembunyi menangkap Esc pertama (sheet butuh dua kali Esc).

## 3. Kerangka pasien ponsel (<1024px) [DL-49]

```
┌─────────────────────────────┐
│ [logo] Beranda       🔔• ◯  │  top bar 56px: nama halaman (h1)
│─────────────────────────────│
│                             │
│   isi halaman (lembar       │
│   penuh layar, padding 16)  │
│                             │
│─────────────────────────────│
│ Beranda Daftar Keluarga     │  bottom nav 56px + safe-area
│         Riwayat Akun        │
└─────────────────────────────┘
```

**Bottom nav**: 5 tujuan, ikon 20px + label 12px/500.

| Label | Halaman |
|---|---|
| Beranda | `patient/dashboard` |
| Daftar | `patient/booking/create` |
| Keluarga | `patient/family-members/index` |
| Riwayat | `patient/visits/index` |
| Akun | `settings/profile` |

- Bar menempel di bawah layar (`fixed`), latar `--card` + garis atas 1px `--border`, **tanpa bayangan**; tinggi 56px di atas `env(safe-area-inset-bottom)` [D-47].
- Item tidak aktif: ikon dan label `--muted-foreground` [D-47].
- Item aktif: ikon dan label `--primary` + garis/penanda 2px `--primary` selebar ikon (20px) di atas ikon; `aria-current="page"` [D-47].
- Target sentuh tiap item ≥ 56×48px.
- Fokus keyboard: cincin `--ring` 2px [D-47].
- Bar menghormati `env(safe-area-inset-bottom)`. Isi halaman diberi ruang bawah setinggi bar + safe-area agar tidak tertutup.
- Hanya tujuan yang halamannya sudah ada yang ditampilkan; tujuan lain ditambahkan di tiket yang membuat halamannya, urutan tetap seperti tabel di atas [D-47].

**Akses ke halaman lain:**

- "Kontrol" (`patient/follow-ups/index`) dicapai dari tab di halaman Riwayat (`Kunjungan | Kontrol`) dan dari kartu pengingat di Beranda.
- Notifikasi dibuka dari lonceng di top bar sebagai panel di tempat (`04-components.md` §8.3).

Top bar ponsel 56px berlatar `--background` memuat **h1 nama halaman** 20px/600 (judul breadcrumb terakhir [D-46]) + lonceng (T5.6) + avatar (membuka menu akun). **Tanpa merek/logo** di top bar ponsel pasien [D-47]. Halaman detail menampilkan tombol kembali (chevron) di kiri h1.

Pada layar ≥1024px pasien memakai kerangka aplikasi §2 dengan grup menu "Pasien".

### 3.1 Implementasi (MT-T0.9-07, 7 Nov 2026) [D-47]

- `resources/js/layouts/patient-layout.tsx` (`PatientLayout`): memilih `layouts/patient/patient-mobile-layout.tsx` saat `useIsMobile()` benar (<1024px), selain itu `AppSidebarLayout` (§2). Komponen: `layouts/patient/patient-top-bar.tsx`, `layouts/patient/patient-bottom-nav.tsx`.
- **Dipasang sejak MT-T1.9-02 [D-71]** untuk semua halaman `patient/*` lewat `resources/js/app.tsx`; halaman pertama `patient/family-members/index`. Penentuan kerangka untuk `settings/*` bagi pasien masih menunggu (tetap `AppLayout` + `SettingsLayout`).
- Isi bottom nav saat ini: "Daftar" (`patient/booking/create`, ikon lucide `CalendarPlus`, ditambahkan MT-T4.2-04 [D-118]), "Keluarga" (`patient/family-members/index`, ikon lucide `UsersRound`) dan "Akun" (`settings/profile`, ikon lucide `CircleUserRound`); **Beranda** (ikon lucide `House`, `/dashboard`, `patient/dashboard`) ditambahkan di MT-T4.9-01 bagian B [D-137] paling kiri, sehingga urutan Beranda, Daftar, Keluarga, Akun; Riwayat ditambahkan di tiket yang membuat halamannya. Bar memakai `data-test="patient-bottom-nav"`.
- Grup sidebar "Pasien (desktop)" (§2.1) **dipasang di MT-T1.10-02** [DL-57 a, D-73]: `components/app-sidebar.tsx` menampilkan grup "Pasien" bila `auth.user.roles` memuat `patient` **dan** `auth.user.permissions` memuat `appointments.book-own` (data dari `UserResource`, MT-T1.10-01). Isinya "Daftar" (`patient/booking/create`, ikon `CalendarPlus`, MT-T4.2-04 [D-118]) lalu "Keluarga" (`patient/family-members/index`, ikon `UsersRound` seperti bottom nav); **Beranda** (ikon `House`, `data-test="nav-patient-home"`, `/dashboard`) ditambahkan di MT-T4.9-01 bagian B [D-137] sebagai item pertama grup, hanya bila pengguna tidak memiliki `appointments.manage` (pemilik izin itu dialihkan `/dashboard` ke `staff.dashboard` [D-124]); Riwayat ditambahkan di tiket yang membuat halamannya. **Kontrol [D-190, MT-T6.8-02 bagian B]:** item "Kontrol" (`patient/follow-ups/index`, `/follow-ups`, ikon `CalendarClock`, `data-test="nav-patient-follow-ups"`) sesudah "Keluarga" dengan syarat tampil sama (Riwayat nanti disisipkan sebelum Kontrol); **tanpa** item bottom nav — di ponsel Kontrol dicapai dari kartu "Kontrol berikutnya" Beranda (selalu tampil) dan nanti tab Riwayat (MT-T6.9-02). Hanya untuk visibilitas menu; server tetap memeriksa Policy.
- **Tombol Kembali [D-139, MT-T4.9-02]:** `PatientTopBar` menerima prop opsional `backHref` (diteruskan lewat `AppLayoutProps.backHref` → `PatientLayout` → `PatientMobileLayout`); bila ada, tampil tautan ikon `ChevronLeft` (`aria-label="Kembali"`, 44×44px, `data-test="patient-top-bar-back"`, cincin fokus D-114) di kiri h1. Hanya `patient/appointments/show` yang mengisinya (ke Beranda); halaman lain tanpa tombol.
- **Judul ponsel detail pendaftaran [Keputusan USER 11 Nov 2026, D-144]:** di `patient/appointments/show` judul top bar (<1024px) cukup **"Pendaftaran"** (judul breadcrumb terakhir "Beranda › Pendaftaran"); **nomor BK lengkap** tampil di badan halaman tepat di bawah judul sebagai paragraf (bukan heading, `data-test="appointment-reference"`, tanpa dipotong, hanya <1024px); ≥1024px h1 "Pendaftaran BK-…" di badan halaman. Sama dengan `staff/appointments/show` [D-142]. `<title>` halaman tetap "Pendaftaran BK-…".
- **Riwayat [D-192, MT-T6.9-02]:** bottom nav lengkap lima tujuan — "Riwayat" (`patient/visits/index`, `/visits`, ikon lucide `History`) antara Keluarga dan Akun, aktif di `/visits`, `/visits/*`, dan `/follow-ups` (Kontrol dicapai lewat tab Riwayat). Sidebar grup "Pasien": "Riwayat" (`data-test="nav-patient-visits"`, ikon `History`, syarat tampil sama Keluarga) sesudah "Keluarga" sebelum "Kontrol", aktif juga di `/visits/{id}` (field opsional `NavItem.activePrefixes`). Tab tautan `Kunjungan | Kontrol` di `patient/visits/index` dan `patient/follow-ups/index`.
- Asersi browser bottom nav (`tests/Browser/PatientShellTest.php`): tampil di 390/768px, hilang di 1440px, tinggi bar 56px, item ≥ 56×48px, aturan CSS `env(safe-area-inset-bottom)` + ruang bawah isi 56px, item aktif `aria-current="page"`.
- Struktur diuji Vitest (`resources/js/layouts/patient-layout.test.tsx`, `resources/js/layouts/patient/patient-bottom-nav.test.tsx`).

## 4. Petugas/Admin di ponsel dan tablet (<1024px)

- Sidebar menjadi **sheet dari kiri** selebar 248px [D-46], dibuka tombol menu (ikon tiga garis, `aria-label` + tooltip "Buka menu") di top bar. Judul sheet tersembunyi untuk pembaca layar: "Menu" [D-46]. Perilaku ini bawaan sidebar shadcn kit (hasil VERIFIKASI §2.4).
- Top bar 56px: tombol menu, h1 nama halaman (20px/600 = judul breadcrumb terakhir yang dikirim halaman ke layout [D-46]), lonceng, avatar.
- Ponsel bukan perangkat utama petugas, tetapi **semua halaman tetap bisa dipakai** di 390px:
  - tidak ada scroll horizontal halaman;
  - tabel menjadi daftar (§6);
  - odontogram minimal dapat dibaca di ponsel [PRD ODONTO-08].

## 5. Pola header halaman (PNG P6–P8)

```
Beranda › Pasien › Siti Aminah                         (breadcrumb, 14px abu)
[▢] Siti Aminah  [RM-2026-00012]                      Kunjungan terakhir
    ⌖ Cabang Utama · 34 th · Perempuan                12 Okt 2026
                                                       [ Buat kunjungan ]
```

Isi header, dari atas:

1. **Breadcrumb**: hanya pada halaman yang kedalamannya ≥ 2 (detail). 14px `--muted-foreground`; item terakhir `--foreground` dan tidak berupa link.
2. **Baris judul**:
   - kotak ikon netral (opsional, untuk objek: pasien, sesi, dokter);
   - `h1` 24px/600;
   - badge netral opsional (No. RM, kode sesi).
3. **Baris meta** (opsional): satu baris 14px `--muted-foreground` dengan ikon 16px. Berisi fakta tentang objek, **bukan** instruksi cara memakai halaman.
4. **Kanan**: maksimal **satu** angka penting (label 14px abu + nilai 20–24px 700 `tabular-nums`) dan **satu** tombol utama.
   - Aksi sekunder: tombol outline/ghost di sebelah kiri tombol utama.
   - Bila aksi > 2: menu "Lainnya" (ikon titik tiga).
5. **Ponsel**:
   - angka dan tombol utama pindah ke bawah judul;
   - tombol utama melebar penuh;
   - aksi lain masuk menu "Lainnya".

Aturan judul [TASTE §4.3]:

- `h1` berupa **kata benda** ("Persetujuan pendaftaran", "Antrean", nama pasien), bukan sapaan ("Selamat datang, …").
- Pengecualian: Beranda pasien boleh menyapa dengan nama pemilik akun **tanpa emoji**, karena halaman itu rumah pribadi pasien.

## 6. Tabel ↔ daftar di layar kecil

- **≥768px**: tabel (spesifikasi `04-components.md` §7).
- **<768px**: setiap baris menjadi kartu baris dua baris:
  - **baris 1**: identitas + angka/status kunci;
  - **baris 2**: field lain 14px abu dipisah " · ";
  - aksi satu tombol di kanan atau menu titik tiga.

  Field **tidak boleh hilang**, hanya pindah ke baris 2 [TASTE §12].
- Tabel yang harus tetap tabel (laporan) bergulir horizontal **di dalam bingkainya sendiri**, kolom pertama menempel. Halaman tidak pernah bergulir horizontal.

## 7. Tab

Pola tab (PNG P9):

- Satu baris tab berikon 16px di bawah header.
- Tab aktif: *pill* `--tab-active` berteks putih 14px/500.
- Tab lain: teks `--muted-foreground`, hover `--accent`.
- Tinggi 40px, jarak antartab 4px.
- Di ponsel baris tab **bergulir horizontal di dalam barisnya sendiri**.

Kapan tab dipakai vs halaman terpisah:

- **Tab** = beberapa sisi dari **satu objek** (detail pasien: Ringkasan | Kunjungan | Lampiran | Kontrol — odontogram dilihat di detail kunjungan [D-36]).
- **Halaman terpisah** = tujuan berbeda (menu).
- Tab tidak dipakai untuk menggantikan menu.
- Setiap tab punya URL sendiri (query `?tab=`) agar bisa dibuka langsung dan tombol kembali browser berfungsi.

**Hasil VERIFIKASI pola tab ber-URL (MT-T3.1-03, 9 Nov 2026, Inertia React 3.11.0, D-91):**

- Tiap tab adalah `<Link>` Inertia biasa (kunjungan GET) ke URL halaman yang sama dengan query, mis. `index({ query: { tab: 'exceptions' } })` dari Wayfinder, ditambah `preserveScroll`. Sumber: dokumentasi resmi Inertia v3 [Links](https://inertiajs.com/docs/v3/the-basics/links) dan [Manual visits](https://inertiajs.com/docs/v3/the-basics/manual-visits): kunjungan menambah entri riwayat browser secara bawaan (`replace: false`); kunjungan ke URL yang sama otomatis `replace`.
- Tab aktif dibaca dari URL halaman (`usePage().url`, query `tab`); nilai kosong/tak dikenal jatuh ke tab pertama. Server tidak perlu membaca `tab` (props sama untuk semua tab, D-90).
- Markup: `<nav aria-label="…">` berisi link dengan `aria-current="page"` pada tab aktif (bukan `role="tablist"`, karena tiap tab adalah URL/kunjungan sendiri).
- Dokumentasi Inertia tidak menjelaskan pemulihan halaman saat tombol Kembali; perilakunya **dibuktikan** oleh Browser test `tests/Browser/ScheduleManagementFlowTest.php`: buka tab kedua → URL memuat `?tab=exceptions` → tombol Kembali browser memulihkan tab pertama; membuka URL ber-`?tab=` langsung menampilkan tab itu.
- Bila server mengalihkan ke URL tanpa `?tab=` setelah simpan (mis. `staff.schedules.index`, D-90), halaman memulihkan URL tab dengan `router.replace({ url, preserveScroll: true, preserveState: true })` (kunjungan sisi klien tanpa permintaan server, Inertia v3 "Manual visits"); dibuktikan oleh test yang sama (URL tetap `?tab=exceptions` setelah simpan pengecualian).

## 8. Keadaan halaman global

| Keadaan | Tampilan |
|---|---|
| Wajib ganti password sementara [PRD AUTH-07] | Kerangka auth; menu dan bottom nav tidak tampil |
| Wajib setujui teks persetujuan baru | Kerangka auth; idem |
| Onboarding asisten belum selesai | Kerangka aplikasi dengan sidebar hanya "Onboarding" + "Keluar" |
| Halaman 403/404/419/500/503 | Kerangka sesuai login; lembar rata tengah berisi kode status kecil, judul (h1), satu kalimat, dan satu tombol utama "Kembali ke Beranda" (ke `/`: tamu → login, pengguna login → beranda sesuai perannya lewat rute masuk yang ada). **Dibuat MT-T11.5-01 [OQ-35, D-239, D-245]** (halaman `errors/show`; teks di `design/07` §4). Kerangka aplikasi bila login, kerangka publik bila tamu. **Keterbatasan:** alamat yang tidak punya rute tidak melewati middleware `web`, sehingga pengguna login melihat kerangka publik (tombol tetap membawa ke beranda perannya; `Route::fallback` tidak dibuat, milik jalur M10). **419 ditambahkan D-251 butir 2 (MT-T11.10-02)** dengan teks "Halaman kedaluwarsa" (`design/07` §4). Status lain (405, 429, 401) masih halaman bawaan Laravel berbahasa Inggris. [Hasil VERIFIKASI 16 Nov 2026 "belum dibuat" digantikan] |
