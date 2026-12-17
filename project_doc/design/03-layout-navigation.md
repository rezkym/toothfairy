# Design 03 — Layout dan navigasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: kerangka halaman apa yang dipakai siapa, bagaimana sidebar, top bar, bottom nav, header halaman, tab dan tabel di layar kecil disusun, menu apa yang tampil untuk peran apa, dan apa arti istilah navigasi. |
| Sumber kebenaran | `resources/js/components/{app-sidebar,nav-main,app-top-bar,user-menu-content}.tsx`, `resources/js/components/{nav-groups,nav-items}.ts`, `resources/js/components/ui/sidebar.tsx`, `resources/js/components/patients/patient-tabs.tsx`, `resources/js/layouts/**`, `resources/js/hooks/use-mobile.tsx`, `resources/js/app.tsx`, `resources/css/app.css`, `app/Http/Middleware/HandleInertiaRequests.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md) · [03-layout-navigation-sidebar.md](03-layout-navigation-sidebar.md) · [03-layout-navigation-tab.md](03-layout-navigation-tab.md) · [02-design-tokens.md](02-design-tokens.md) (semua ukuran, warna, bayangan) · [04-components/README.md](04-components/README.md) · [05-ux-writing.md](05-ux-writing.md) · [06-accessibility.md](06-accessibility.md) · [../domains/02-access-organization/spec.md](../domains/02-access-organization/spec.md) (role dan izin) · [../06-testing.md](../06-testing.md) (pola Browser, lebar uji) |

Berkas ini hanya memuat **nilai yang dirujuk ke token**; angka ukuran, warna, bayangan dan radius ada di [02-design-tokens.md](02-design-tokens.md). Penerapan per halaman (isi layar) ada di `ui.md` tiap domain.

**Pembagian berkas (batas ukuran):** nomor bagian tetap sama di tiga berkas. §2.1 (sidebar) ada di [03-layout-navigation-sidebar.md](03-layout-navigation-sidebar.md); §7 dan §7a (tab dan menu bagian pasien) ada di [03-layout-navigation-tab.md](03-layout-navigation-tab.md); bagian lain (istilah, kerangka, top bar, kerangka pasien, breakpoint, header, tabel, keadaan global) di berkas ini. Rujukan "§2.1" dan "§7" di berkas ini menunjuk berkas pecahan tersebut.

## Istilah navigasi

Definisi istilah menu di bawah ini dimiliki berkas ini; berkas lain menautkan ke sini. Nama di kode ada di `resources/js/components/{nav-main.tsx,nav-groups.ts,nav-items.ts,ui/sidebar.tsx}` dan `resources/js/layouts/**`.

| Istilah | Nama di kode | Arti |
|---|---|---|
| Menu bersarang | `NavParent` (`children`), `nest()` di `nav-groups.ts` | Item menu yang memuat anak; anak tampil saat induk terbuka |
| Induk menu | `NavParent`, `NavParentItem` | Item tingkat atas yang punya anak: tautan ke halamannya (tombol pembuka bila halamannya tidak boleh dibuka) ditambah tombol chevron |
| Anak menu | `NavLeaf` di `children`, `NavChildItem`, `SidebarMenuSub*` | Item di bawah induk; izin anak dievaluasi terpisah dari induk |
| Item tingkat atas | `NavEntry` (`NavLeaf` atau `NavParent`) | Item langsung di grup, anak tidak dihitung; dasar aturan judul grup |
| Grup menu / judul grup | `NavGroup` (`label`), `SidebarGroupLabel` | Hari ini, Pasien, Praktik, Dokter, Administrasi; judul tampil hanya bila grup punya paling sedikit 2 item tingkat atas, selain itu daftar diberi `aria-label` nama grup |
| Tombol pembuka submenu | `SidebarMenuAction`, `data-test="<testId-induk>-toggle"` | Tombol chevron di kanan baris induk, `aria-expanded` |
| Badge hitungan | `badge` pada `NavLeaf`, `NavBadge`, `SidebarMenuBadge`, `data-test="<testId>-badge"` | Angka antrean pekerjaan di item (Persetujuan, Permintaan perubahan, Delegasi) |
| Badge gabungan | jumlah `badge` anak pada `NavParentItem` | Angka di induk saat induk tertutup = jumlah badge anaknya; saat terbuka angka ada di anak |
| Rail | `collapsible="icon"`, `SIDEBAR_WIDTH_ICON` | Sidebar diciutkan (72 px), hanya ikon bulat; anak dan badge tersembunyi |
| Sheet menu | `Sidebar` saat `isMobile` (`Sheet`, judul tersembunyi "Menu") | Sidebar di bawah 1024 px: panel dari kiri, dibuka tombol "Buka menu" |
| Menu avatar | `UserMenuContent` (`showSettings`) | Menu pil pengguna di top bar: nama, Pengaturan akun, Keluar; kerangka pasien ponsel dan onboarding menyembunyikan "Pengaturan akun" |
| Bottom nav pasien | `PatientBottomNav` (`data-test="patient-bottom-nav"`) | Lima tujuan di dasar layar pasien di bawah 1024 px: Beranda, Daftar, Keluarga, Riwayat, Akun |
| Lembar konten | `data-test="content-sheet"`, `rounded-sheet`, `shadow-sheet` | Lembar putih berisi halaman di kerangka aplikasi dan kerangka pasien |
| Tab bergaris | `Tabs`, `TabsList`, `TabsTrigger`, `TabsContent` (`components/ui/tabs.tsx`, Radix) | Tab bergaris bawah dengan satu tab aktif (teks `--foreground` dan garis bawah tebal), bukan kotak atau segmen; lihat §7 Tab bergaris |

## 1. Kerangka (shell)

| Kerangka | Dipakai oleh | Komponen |
|---|---|---|
| **Kerangka aplikasi** | Petugas (asisten, dokter), Admin, Superadmin (termasuk halaman `settings/*` mereka di semua lebar), dan pasien di layar 1024 px atau lebih | `AppSidebarLayout` (`layouts/app/app-sidebar-layout.tsx`) |
| **Kerangka pasien ponsel** | Pasien di layar di bawah 1024 px: halaman `patient/*` dan `settings/*` untuk akun berperan pasien tanpa role petugas | `PatientLayout`: top bar dan bottom nav menggantikan sidebar |
| **Kerangka auth** | Login, daftar akun, lupa password dan OTP, kode reset dari klinik, ganti password sementara, persetujuan data | `AuthCardLayout` (kartu di tengah, latar `bg-app`, §Kerangka auth) |
| **Kerangka publik** | Jadwal dan sisa kuota tanpa login | `PublicLayout`: top bar sederhana + `main` tanpa lembar putih (§Kerangka publik) |

Pemilihan kerangka per nama halaman Inertia ada di `resources/js/layouts/resolve-layout.ts` (dipakai `app.tsx`; §3.1).

### Kerangka auth

- Kartu `--card` di tengah layar di atas latar `bg-app`, lebar maksimum 440 px (`max-w-110`), `rounded-2xl`, border `--border`, tanpa bayangan; padding 20 px (ponsel 16 px); gutter layar 16 px.
- Merek: nama klinik berupa teks (`AppLogo`) di tengah atas kartu, tanpa ikon, berupa tautan ke beranda; area sentuh minimal 44 px tinggi di bawah 768 px dan 40 px di atasnya.
- Judul h1 24 px/600 (ponsel 20 px) dan deskripsi 14 px `--muted-foreground`.
- Layout `auth-simple-layout` dan `auth-split-layout` bawaan kit tidak dipakai.

### Kerangka publik

- Top bar: `AppLogo` berupa **teks nama aplikasi saja** dari shared prop `name` (= `config('app.name')`), 14 px/600, tanpa kotak atau ikon logo. Tautan ke beranda dengan area sentuh minimal 44 px tinggi di bawah 768 px dan 40 px di atasnya (`min-h-11 md:min-h-10`; teks tetap di tengah, tinggi bar tidak berubah). Nama tidak dipotong dan boleh turun ke baris kedua bila kurang tempat (360 px); di 390, 768 dan 1440 px satu baris.
- Tombol "Masuk" dan "Daftar akun" di kanan. `main` tanpa lembar putih; lebar isi maksimum `max-w-7xl`.

## 2. Kerangka aplikasi (1024 px atau lebih)

```
┌───────────────────────────────────────────────────────────────────────┐
│ Nama klinik                 (latar bg-app)          (🔔•) (◯ Nama ▾)  │  top bar 64 px
│ ┌──────────┐ ┌───────────────────────────────────────────────────────┐│
│ │ (◧)      │ │ lembar konten putih, radius 28, tanpa border, bayangan││
│ │ ◯ Dashb. │ │  breadcrumb (kedalaman ≥ 2)                           ││
│ │ ◯ Jadwal▸│ │  header halaman (h1, meta, angka penting, 1 aksi)     ││
│ │   ◯ Sesi │ │  tab pil (bila ada)                                   ││
│ │ ◯ Lapor. │ │  isi                                                  ││
│ │ sidebar  │ │                                                       ││
│ │ 248 px   │ │                                                       ││
│ └──────────┘ └───────────────────────────────────────────────────────┘│
└───────────────────────────────────────────────────────────────────────┘
```

Tidak ada tombol di bawah sidebar: "Pengaturan akun" dan "Keluar" hanya ada di menu avatar (§2.2).

### 2.1 Sidebar

Ukuran dan tampilan, item menu, grup dan judul grup, menu bersarang, badge hitungan, pohon menu per peran, katalog item dan komponen sidebar ada di [03-layout-navigation-sidebar.md](03-layout-navigation-sidebar.md) (nomor bagian §2.1 tetap).

### 2.2 Top bar

- Tinggi 64 px, latar `bg-app`, tanpa garis; menempel di atas saat halaman bergulir (`sticky`). Padding samping 20 px.
- Kiri: nama klinik berupa **teks saja**, tanpa logo gambar, **satu baris** (18 px/700) dari shared prop `name` (= `APP_NAME`, bawaan "Klinik Gigi Dr. Edrizal"). Bukan tautan.
- Kanan, jarak 12 px antarelemen:
  1. **Lonceng notifikasi:** tombol ikon bulat **kaca** 44 px di semua lebar (`--glass`, `--glass-border`, `--shadow-glass`), ikon `Bell` 20 px. Bila ada yang belum dibaca, tampil titik tanpa angka berwarna `--danger-solid` bercincin 2 px `--glass-border`, dan angka ada di `aria-label` ("Notifikasi, 3 belum dibaca"). Ukuran titik 10 px adalah keadaan kode (`size-2.5`, `resources/js/components/notifications/notification-bell.tsx:157`); ukuran yang berlaku belum diputuskan, selisih 8 px dan 10 px dicatat di [OQ-132](../09-open-items.md#oq-132) dan [../domains/09-notifications/spec.md](../domains/09-notifications/spec.md) §8. Jumlah diambil dari `/polling/notifications/unread-count` tiap 10 detik ([../02-architecture.md](../02-architecture.md) §Polling). Klik membuka **panel daftar notifikasi langsung di bawah lonceng**, tanpa pindah halaman, untuk semua role. Isi dan perilaku panel: [../domains/09-notifications/ui.md](../domains/09-notifications/ui.md) §3.
  2. **Menu avatar:** pil putih (`--card`, `--shadow-soft`, bulat) berisi avatar inisial, nama dan chevron; tinggi 44 px (avatar 36 px) di bawah 1024 px dan 48 px (avatar 40 px) pada 1024 px atau lebih. Nama 14 px/700, maksimum 192 px lalu terpotong. Di bawah 1024 px nama hanya untuk pembaca layar dan chevron tidak ada.
- **Isi menu avatar** (`user-menu-content.tsx`): avatar dan nama; "Pengaturan akun" (→ `settings/profile`); "Keluar" (`data-test="logout-button"`). Menu ini satu-satunya jalan ke "Pengaturan akun" dan "Keluar", kecuali item "Akun" di bottom nav pasien (§3). Isi menurut kerangka:

  | Kerangka | Isi menu |
  |---|---|
  | Aplikasi (petugas, Admin, Superadmin, pasien pada 1024 px atau lebih) | nama, Pengaturan akun, Keluar |
  | Pasien ponsel (`PatientTopBar`) | nama, Keluar ("Akun" sudah ada di bottom nav) |
  | Onboarding asisten | nama, Keluar |
- Tombol "pesan/chat" yang ada di gambar acuan **tidak** dipakai (tidak ada fitur chat). Label menu dan tombol: [05-ux-writing.md](05-ux-writing.md).

### 2.3 Lembar konten

- Satu lembar putih (`--card`, `data-test="content-sheet"`), **tanpa border**, bayangan `--shadow-sheet`. Radius: `--radius-sheet` 28 px pada 768 px atau lebih, `rounded-3xl` 24 px di bawah 768 px.
- Gutter lembar ke tepi jendela dan padding lembar mengikuti [02-design-tokens-ukuran.md](02-design-tokens-ukuran.md) §7.1: kanan dan bawah 20 px, kiri 4 px dari sidebar (1024 px atau lebih); 16 px (768–1023 px); 8 px (di bawah 768 px). Padding dalam 32 / 24 / 16 px. Jarak antarseksi di dalam lembar 32 px (768 px atau lebih) atau 24 px (di bawah 768 px).
- Lembar langsung di bawah top bar (tanpa gutter atas) dan **ikut bergulir** bersama halaman; tidak ada scroll di dalam scroll, kecuali tabel lebar (§6). Halaman tidak pernah bergulir horizontal (`overflow-x-clip`).
- Lebar isi: tabel dan daftar memakai lebar penuh lembar. Teks panjang dibatasi `max-w-prose`. Batas lebar form: tiap halaman form memakai pembatasnya sendiri (mis. `settings/layout.tsx`: `max-w-xl`); aturan umum "maksimum 720 px" tidak ditemukan di kode `[TERBUKA OQ-145: batas form umum 720 px belum terverifikasi]` ([OQ-145](../09-open-items.md#oq-145)).

### 2.4 Hasil verifikasi kerangka aplikasi

- **Nama layout:** `resources/js/layouts/app/app-sidebar-layout.tsx`, default export `AppSidebarLayout`. Dipasang lewat `layouts/app-layout.tsx` dan dipilih `resources/js/layouts/resolve-layout.ts` (dipakai `resources/js/app.tsx`): `auth/*` → `AuthLayout`, `patient/*` → `PatientLayout`, `public/*` → `PublicLayout`, `settings/*` → kerangka pasien atau aplikasi + `SettingsLayout` (§3.1), halaman lain → `AppLayout`. Komponen kerangka: `app-shell` (SidebarProvider), `app-top-bar`, `app-sidebar` + `nav-main` + `nav-groups` + `nav-items` (sidebar), `app-content` (SidebarInset).
- **Pohon halaman dan layout:** nama halaman Inertia sama dengan path di `resources/js/pages/`: `auth/`, `patient/`, `public/`, `settings/`, `staff/`, `admin/`, `errors/` dan `dashboard.tsx` di akar. Kerangka dipilih dari awalan nama itu oleh `resolveLayout` (§1); `staff/*`, `admin/*`, `errors/*` dan halaman akar jatuh ke `AppLayout` (cabang `default`). Berkas layout: `layouts/{app-layout,auth-layout,patient-layout,public-layout}.tsx` dan folder `layouts/app/`, `layouts/auth/`, `layouts/patient/`, `layouts/settings/`. Struktur folder frontend umum: [../02-architecture.md](../02-architecture.md) §Struktur folder.
- **Props bersama yang dibaca kerangka** (`HandleInertiaRequests::share()`, `app/Http/Middleware/HandleInertiaRequests.php:48–80`): `name` (= `config('app.name')`), `clinicTimezone`, `notifications` (opsional), `pendingApprovalsCount`, `pendingDelegationRequestsCount`, `pendingMedicalChangeRequestsCount`, `auth.user` (dari `UserResource`: antara lain `roles`, `permissions`, `can_walk_in`, `must_change_password`, `account_status`) dan `sidebarOpen`. Admin tanpa cabang menerima `permissions` kosong sehingga menu berbasis izin tidak tampil (`app/Http/Resources/UserResource.php:27`). Flag menu hanya mengatur visibilitas; server tetap memeriksa Policy dan Gate. Isi dan pemilik props: [../domains/01-auth-account/backend.md](../domains/01-auth-account/backend.md) §5, [../domains/02-access-organization/backend.md](../domains/02-access-organization/backend.md) §5, [../domains/04-booking/backend.md](../domains/04-booking/backend.md) §5.
- **Cookie sidebar:** `components/ui/sidebar.tsx` menulis cookie `sidebar_state` (`true`/`false`, `path=/`, umur 7 hari) setiap kali sidebar desktop dibuka atau diciutkan. `HandleInertiaRequests` mengirim prop `sidebarOpen` dari cookie itu, dan `bootstrap/app.php` mengecualikannya dari enkripsi cookie. Status bertahan setelah halaman dimuat ulang (dibuktikan `tests/Browser/AppShellTest.php`). Pintasan bawaan: Ctrl/Cmd + B.
- **Sheet ponsel dan tablet:** saat `useIsMobile()` benar, sidebar dirender sebagai `Sheet` (Radix Dialog) dari kiri dengan state `openMobile`, dibuka lewat `SidebarTrigger`. Batas `useIsMobile` adalah **1024 px** (`MOBILE_BREAKPOINT` di `resources/js/hooks/use-mobile.tsx:4`).
- **Perilaku sheet:** Radix melewati tautan saat memilih fokus awal, jadi fokus awal dipindah ke item menu pertama (`[data-sidebar="menu-button"]`). Sheet tidak memakai `Dialog.Trigger`, sehingga fokus dikembalikan manual ke elemen yang fokus saat sheet dibuka (tombol "Buka menu"). Tooltip item menu hanya dipasang saat sidebar diciutkan, karena tooltip tersembunyi menangkap Esc pertama (sheet butuh dua kali Esc).

## 3. Kerangka pasien ponsel (di bawah 1024 px)

```
┌─────────────────────────────┐
│ Beranda              🔔• ◯  │  top bar 56 px: nama halaman (h1)
│  ┌───────────────────────┐  │
│  │ isi halaman (lembar   │  │  lembar putih, jarak 8 px dari tepi layar,
│  │ putih, padding 16)    │  │  radius 24 px
│  └───────────────────────┘  │
│─────────────────────────────│
│ Beranda Daftar Keluarga     │  bottom nav 56 px + safe-area
│         Riwayat Akun        │
└─────────────────────────────┘
```

**Bottom nav** (`layouts/patient/patient-bottom-nav.tsx`): lima tujuan, ikon 20 px dan label 12 px/500.

| Label | Halaman | Ikon |
|---|---|---|
| Beranda | `patient/dashboard` (`/dashboard`) | `House` |
| Daftar | `patient/booking/create` | `CalendarPlus` |
| Keluarga | `patient/family-members/index` | `UsersRound` |
| Riwayat | `patient/visits/index` (aktif juga di `/visits/…` dan `/follow-ups`) | `History` |
| Akun | `settings/profile` | `CircleUserRound` |

- Bar menempel di bawah layar (`fixed`), latar `--card` 90% dengan `backdrop-blur-xl`, garis atas 1 px `--border`, tanpa bayangan; tinggi 56 px di atas `env(safe-area-inset-bottom)`. Lima tujuan tetap lima; "Kontrol" tidak ada di bottom nav.
- Item tidak aktif: ikon dan label `--muted-foreground`.
- Item aktif: ikon dan label `--primary` dan penanda 2 px `--primary` selebar ikon (20 px) di atas ikon (`data-test="bottom-nav-active-marker"`); `aria-current="page"`. "Akun" aktif hanya di `/settings/profile`; halaman Keamanan (`/settings/security`) tidak menandai item mana pun `[TERBUKA OQ-146: penanda aktif bottom nav di Keamanan]` ([OQ-146](../09-open-items.md#oq-146)).
- Target sentuh tiap item minimal 56×48 px. Fokus keyboard: cincin `--ring` 2 px ([06-accessibility.md](06-accessibility.md) §Target sentuh dan fokus).
- Isi halaman diberi ruang bawah 64 px + safe-area (bar 56 px + jarak lembar 8 px) agar tidak tertutup.
- Bar aksi `patient/appointments/show` di bawah 768 px menempel tepat di atas bottom nav (`sticky`, 56 px + safe-area dari dasar), latar `--card` dengan garis atas 1 px `--border`, dan selebar **lembar** (`-mx-4` menyeberangi padding lembar 16 px), bukan selebar layar; pada 768 px atau lebih bar menyatu dengan isi tanpa garis (`static`). Susunan halaman: [../domains/04-booking/ui.md](../domains/04-booking/ui.md) §6.

**Akses ke halaman lain**

- "Kontrol" (`patient/follow-ups/index`) dicapai dari tab di halaman Riwayat (`Kunjungan | Kontrol`) dan dari kartu "Kontrol berikutnya" di Beranda. Pada 1024 px atau lebih juga lewat sidebar: Riwayat ▸ Kontrol. Halaman riwayat: [../domains/06-clinical-records/ui.md](../domains/06-clinical-records/ui.md) §1.
- Notifikasi dibuka dari lonceng di top bar sebagai panel di tempat ([../domains/09-notifications/ui.md](../domains/09-notifications/ui.md) §3).

**Top bar ponsel** (`layouts/patient/patient-top-bar.tsx`): tinggi 56 px, latar `bg-app`, padding samping 16 px; memuat **h1 nama halaman** 20 px/600 (judul breadcrumb terakhir yang dikirim halaman ke layout), lonceng (kaca 44 px) dan avatar (tombol bulat 44 px, `--card`, `--shadow-soft`; membuka menu akun: **hanya nama dan "Keluar"**). **Tanpa merek atau logo.** Halaman detail menampilkan tombol kembali (chevron, 44×44 px) di kiri h1. Lembar konten ponsel: `main` `px-2` (8 px; `md:px-4` = 16 px), lembar `rounded-3xl` (24 px; `md:rounded-sheet` = 28 px), padding 16 px (`md:` 24 px), tanpa border, `--shadow-sheet`.

Pada layar 1024 px atau lebih pasien memakai kerangka aplikasi §2 dengan sidebar grup "Pasien".

### 3.1 Implementasi

- `resources/js/layouts/resolve-layout.ts` memilih kerangka dari nama halaman Inertia (§1). Semua halaman `patient/*` memakai `PatientLayout`.
- **`settings/*`:** memakai `PatientLayout` + `SettingsLayout` bila `auth.user.roles` memuat `patient` **dan tidak memuat** role petugas (doctor, assistant, admin, superadmin); selainnya `AppLayout` + `SettingsLayout`. Akibatnya bottom nav tetap tampil setelah pasien mengetuk "Akun", sedangkan petugas yang juga pasien tidak kehilangan sidebar di ponsel. Tanpa pengguna login, `settings/*` jatuh ke kerangka aplikasi. Dikunci `layouts/resolve-layout.test.tsx` dan `tests/Browser/NestedMenuTest.php`. `SettingsLayout` memberi tautan Profil dan Keamanan. Isi halaman pengaturan akun: [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md) §2.
- `PatientLayout` (`layouts/patient-layout.tsx`): `PatientMobileLayout` saat `useIsMobile()` benar (di bawah 1024 px), selain itu `AppSidebarLayout` (§2). Komponen: `patient-top-bar.tsx`, `patient-bottom-nav.tsx`, `patient-mobile-layout.tsx`.
- **Menu avatar pasien ponsel:** `PatientTopBar` memanggil `UserMenuContent` dengan `showSettings={false}`; bawaan `UserMenuContent` menampilkan "Pengaturan akun" (§2.2). Dikunci `patient-top-bar.test.tsx` dan `user-menu-content.test.tsx`.
- **Sidebar pasien (1024 px atau lebih):** grup "Pasien" tampil bila role `patient` **dan** izin `appointments.book-own`: Beranda (hanya tanpa `appointments.manage`), Daftar, Keluarga, Riwayat ▸ Kontrol. Syarat per item: katalog §2.1.
- **Tombol Kembali:** `PatientTopBar` menerima prop opsional `backHref` (diteruskan `AppLayoutProps.backHref` → `PatientLayout` → `PatientMobileLayout`); bila ada, tampil tautan ikon `ChevronLeft` (`aria-label="Kembali"`, 44×44 px, `data-test="patient-top-bar-back"`, cincin fokus `--ring`) di kiri h1. Diisi oleh `patient/appointments/show` (ke Beranda), `patient/visits/show` (ke Riwayat) dan `patient/booking/create` saat ubah jadwal (ke detail pendaftaran lama).
- **Judul ponsel detail pendaftaran:** di `patient/appointments/show` judul top bar (di bawah 1024 px) cukup **"Pendaftaran"**; **nomor BK lengkap** tampil di badan halaman tepat di bawah judul sebagai paragraf (bukan heading, `data-test="appointment-reference"`, tanpa dipotong, hanya di bawah 1024 px); pada 1024 px atau lebih h1 "Pendaftaran BK-…" di badan halaman. Sama dengan `staff/appointments/show`. `<title>` halaman tetap "Pendaftaran BK-…".
- **Riwayat dan Kontrol:** "Riwayat" aktif di `/visits`, `/visits/*` dan `/follow-ups` pada bottom nav; di sidebar Riwayat aktif di `/visits/{id}` (field `NavItem.activePrefixes`) dan Kontrol aktif di `/follow-ups`. Tab tautan `Kunjungan | Kontrol` ada di `patient/visits/index` dan `patient/follow-ups/index`.
- Asersi browser bottom nav (`tests/Browser/PatientShellTest.php`): tampil di 390/768 px, hilang di 1440 px, tinggi bar 56 px, item minimal 56×48 px, aturan CSS `env(safe-area-inset-bottom)` dan ruang bawah isi, item aktif `aria-current="page"`, urutan lima tujuan. Bar aksi selebar lembar: `tests/Browser/PatientAppointmentShowTest.php`.
- Struktur diuji Vitest: `layouts/patient-layout.test.tsx`, `layouts/patient/patient-bottom-nav.test.tsx`, `layouts/patient/patient-top-bar.test.tsx`.

## 3.2 Petugas/Admin di ponsel dan tablet

Berlaku di bawah 1024 px.

- Sidebar menjadi **sheet dari kiri** selebar 248 px, latar `bg-app` dengan bayangan `--shadow-float`, dibuka tombol menu (kaca bulat 44 px, ikon tiga garis, `aria-label` dan tooltip "Buka menu") di top bar. Judul sheet tersembunyi untuk pembaca layar: "Menu". Isi sheet = sidebar terbuka (§2.1), item 44 px. Perilaku ini bawaan sidebar shadcn kit (§2.4).
- Top bar 56 px (padding samping 12 px): tombol menu, h1 nama halaman (20 px/600 = judul breadcrumb terakhir yang dikirim halaman ke layout), lonceng, avatar (nama hanya untuk pembaca layar, tanpa chevron). Tanpa teks merek.
- Ponsel bukan perangkat utama petugas, tetapi **semua halaman tetap bisa dipakai** di 390 px: tidak ada scroll horizontal halaman; tabel menjadi daftar (§6); odontogram minimal dapat dibaca ([../domains/07-odontogram/ui.md](../domains/07-odontogram/ui.md) §6).
- Halaman `settings/*` akun petugas memakai kerangka ini (sidebar sheet, tanpa bottom nav).
- Target sentuh: [06-accessibility.md](06-accessibility.md) §Target sentuh.

## 4. Breakpoint dan lebar uji

Nilai dan perilaku per breakpoint ada di [02-design-tokens.md](02-design-tokens.md) §11. Ringkasan yang dipakai kerangka:

| Lebar | Kerangka |
|---|---|
| di bawah 768 px (ponsel) | satu kolom; kerangka pasien ponsel atau sheet menu petugas; tabel menjadi daftar dua baris |
| 768–1023 px (tablet) | sama dengan ponsel untuk kerangka (bottom nav pasien, sheet petugas); tabel penuh; gutter lembar 16 px |
| 1024 px atau lebih | kerangka aplikasi dengan sidebar 248 px; bottom nav tidak tampil |
| 1280 px atau lebih | menu bagian detail pasien menjadi menu tegak (§7a) |

Tiga lebar uji wajib: **390 px, 768 px dan 1440 px** ([../06-testing.md](../06-testing.md) §Pola Browser).

## 5. Header halaman

```
Beranda › Pasien › Siti Aminah                         (breadcrumb, 12 px abu)
[▢] Siti Aminah  [RM-2026-00012]                      Kunjungan terakhir
    ⌖ Cabang Utama · 34 th · Perempuan                12 Okt 2026
                                                       [ Buat kunjungan ]
```

Isi header, dari atas:

1. **Breadcrumb** (`components/breadcrumbs.tsx`, `ui/breadcrumb`): hanya pada halaman yang kedalamannya 2 atau lebih (detail), di dalam lembar konten kerangka aplikasi. 12 px/500 `--muted-foreground`; pemisah chevron 12 px `--placeholder`; item terakhir `--foreground` 600 dan tidak berupa tautan. Kerangka pasien ponsel tidak menampilkan breadcrumb: h1 top bar mengambil judul terakhir (§3).
2. **Baris judul:** kotak ikon netral (opsional, untuk objek: pasien, sesi, dokter); `h1` 24 px/600; badge netral opsional (No. RM, kode sesi).
3. **Baris meta** (opsional): satu baris 14 px `--muted-foreground` dengan ikon 16 px. Berisi fakta tentang objek, **bukan** instruksi cara memakai halaman.
4. **Kanan:** maksimal **satu** angka penting (label 14 px abu dan nilai 20–24 px 700 `tabular-nums`) dan **satu** tombol utama. Aksi sekunder: tombol outline atau ghost di sebelah kiri tombol utama. Bila aksi lebih dari 2: menu "Lainnya" (ikon titik tiga).
5. **Ponsel:** angka dan tombol utama pindah ke bawah judul; tombol utama melebar penuh; aksi lain masuk menu "Lainnya". Pengecualian hanya di halaman Antrean petugas: "Jadwal mundur" tetap tombol di ponsel, bertumpuk selebar wadah di bawah tombol utama, supaya tombol dan keterangan tidak aktifnya selalu terlihat (susunan di [domains/05-queue/ui.md](../domains/05-queue/ui.md#2-susunan) §2). Halaman lain tidak berubah.

Aturan judul:

- `h1` berupa **kata benda** ("Persetujuan pendaftaran", "Antrean", nama pasien), bukan sapaan ("Selamat datang, …").
- Pengecualian: Beranda pasien boleh menyapa dengan nama pemilik akun **tanpa emoji**, karena halaman itu rumah pribadi pasien.
- Pola halaman (judul, satu aksi utama, keadaan, badge status, zona waktu, gulir) mengikuti aturan bersama: [05-ux-writing.md](05-ux-writing.md) §Judul halaman dan label aksi dan [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) §8 Memuat, kosong, dan galat. Susunan isi tiap halaman ada di `ui.md` domain pemilik.

## 6. Tabel di layar kecil

- **768 px atau lebih:** tabel (spesifikasi [04-components/03-tables-lists.md](04-components/03-tables-lists.md) dan [04-components/04-data-table.md](04-components/04-data-table.md)).
- **Di bawah 768 px:** setiap baris menjadi kartu baris dua baris: **baris 1** identitas dan angka/status kunci; **baris 2** field lain 14 px abu dipisah " · "; aksi satu tombol di kanan atau menu titik tiga. Field **tidak boleh hilang**, hanya pindah ke baris 2.
- **Data Table (semua tabel daftar):** hanya Persetujuan dan Antrean yang punya kotak pilih; di keduanya kotak pilih baris berada di **kolom kanan tambahan** (area sentuh 44 px, `max-md:-col-start-2`, menempati dua baris kartu) sehingga penempatan `col-start-1`/`col-start-2` milik halaman tidak bergeser; judul kolom disembunyikan dan urut kolom lewat `Select` "Urutkan menurut" di atas daftar ([04-components/04-data-table.md](04-components/04-data-table.md)). Halaman dengan grid sendiri dan kotak pilih menambah satu kolom `auto` (antrean: tiga baris per pendaftaran); halaman tanpa kotak pilih memakai grid bawaan dua kolom; audit log tiga kolom `grid-cols-[auto_minmax(0,1fr)_auto]`.
- **Dua tabel berdampingan:** di `staff/assistants` (768 px atau lebih) bentuk daftar dua baris atau tabel mengikuti **lebar kolom**, bukan lebar layar: opsi `layout="container"` di Data Table; kolom di bawah 560 px = daftar dua baris dengan "Urutkan menurut" di kiri dan "Baris per halaman" di kanan, kolom 560 px atau lebih = tabel ("Baris per halaman" di kiri). Token ambang: `--container-table` ([02-design-tokens.md](02-design-tokens.md) §11). `staff/delegations` (dokter dan asisten) memakai pola yang sama untuk Delegasi (kiri) dan Permintaan (kanan); segmen ponsel `?tab=permintaan`.
- Tabel yang harus tetap tabel (laporan) bergulir horizontal **di dalam bingkainya sendiri**, kolom pertama menempel. Bingkai gulir ada di `ui/table` (`div[data-slot="table-frame"]`, `overflow-x-auto`); `reports/report-table` tidak memasang pembungkus `overflow-x-auto` kedua. Halaman tidak pernah bergulir horizontal. Filter laporan di ponsel: [../domains/10-reports-audit/ui.md](../domains/10-reports-audit/ui.md) §6.

## 7. Tab

Tab pil, tab bergaris, tab ber-URL dan `staff/patients/show` dua kolom (§7a) ada di [03-layout-navigation-tab.md](03-layout-navigation-tab.md) (nomor bagian §7 dan §7a tetap).

## 8. Keadaan halaman global

| Keadaan | Tampilan |
|---|---|
| Wajib ganti password sementara | Kerangka auth; menu dan bottom nav tidak tampil |
| Wajib setujui teks persetujuan baru | Kerangka auth; idem |
| Onboarding asisten belum selesai | Kerangka aplikasi dengan sidebar hanya "Onboarding"; "Keluar" lewat menu avatar (hanya nama dan "Keluar") |
| Halaman 403/404/419/500/503 | Kerangka sesuai login; lembar rata tengah berisi kode status kecil, judul (h1), satu kalimat dan satu tombol utama "Kembali ke Beranda" (ke `/`: tamu → login, pengguna login → beranda sesuai perannya). Halaman `errors/show`; teks di [05-ux-writing-galat.md](05-ux-writing-galat.md) §9.2 Galat global dan halaman galat di [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) §9 Halaman galat global |

- Aturan umum akses: tanpa izin atau peran = **403**; di luar lingkup data yang tidak berhak diketahui keberadaannya = **404** ([../04-security-privacy.md](../04-security-privacy.md) §Otorisasi berlapis).
- Kerangka aplikasi bila login, kerangka publik bila tamu.
- **Keterbatasan:** alamat yang tidak punya rute tidak melewati middleware `web`, sehingga pengguna login melihat kerangka publik (tombol tetap membawa ke beranda perannya). `Route::fallback` tidak dibuat (keadaan kode: `routes/web.php`; pekerjaan terpisah bila diputuskan).
- Status lain (405, 429, 401) masih halaman bawaan Laravel berbahasa Inggris.

## Hal terbuka

| Hal | Rujukan |
|---|---|
| Batas lebar form umum "maksimum 720 px" belum terverifikasi di kode | [OQ-145](../09-open-items.md#oq-145); §2.3 |
| Penanda aktif bottom nav di halaman Keamanan | [OQ-146](../09-open-items.md#oq-146); §3 |

## Keputusan & alasan

Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini.

- D-16 — keterbacaan menang atas kemiripan dengan gambar acuan bila keduanya bertentangan; susunan kerangka mengambil bentuk komponen acuan (sidebar ikon dan tulisan yang bisa diciutkan) dengan prioritas keterbacaan.
- D-17 — hanya mode terang; tidak ada pengaturan tampilan atau varian gelap di kerangka.
- D-46 — logo kerangka aplikasi berupa teks nama klinik saja, tanpa ikon starter kit; sheet sidebar di bawah 1024 px selebar 248 px sama dengan desktop; h1 top bar di bawah 1024 px = judul breadcrumb terakhir; teks tombol menu: "Ciutkan menu"/"Lebarkan menu" (desktop), "Buka menu" (ponsel), judul sheet tersembunyi "Menu"; batas sheet 1024 px lewat `MOBILE_BREAKPOINT`. Alasan: keputusan user untuk melengkapi detail kerangka yang tidak tertulis di dokumen desain.
- D-47 — bottom nav pasien `fixed` dengan latar `--card`, garis atas, tanpa bayangan, penanda aktif 2 px; top bar ponsel pasien tanpa merek; kerangka auth berkartu dengan merek teks; bottom nav tampil di bawah 1024 px dan hilang pada 1024 px atau lebih. Alasan: detail kerangka pasien dan auth yang tidak tertulis di dokumen desain, ditetapkan user.
- D-45 — route `/` tetap dipakai dan mengalihkan tamu ke login serta pengguna masuk ke beranda sesuai perannya (§8); bar loading Inertia memakai `--muted-foreground` ([02-design-tokens.md](02-design-tokens.md) §12); alasan tidak tertulis.
- D-71 (butir 7 dan 8) — bottom nav pasien hanya memuat tujuan yang halamannya ada; grup "Pasien" di sidebar desktop bergantung pada role di props bersama (D-73); alasan tidak tertulis.
- D-245 (butir 1) — halaman galat 403, 404, 500 dan 503 berjudul, berpenjelasan dan bertujuan kembali dalam bahasa Indonesia (§8); alasan tidak tertulis.
- D-251 (butir 3), D-278 (butir 3), D-280 — nama klinik di kerangka mengikuti konfigurasi `APP_NAME`; alasan: menghindari dua sumber nama klinik.
- DL-49 — kerangka pasien ponsel memakai top bar dan lima tujuan navigasi bawah; alasan: pasien umumnya memakai ponsel dan sidebar sheet kurang praktis.
- D-107 — kerangka publik memakai `main` tanpa lembar putih; alasan tidak tertulis.
- D-114 — cincin fokus keyboard memakai outline penuh 2 px offset 2 px (jarak transparan, mengikuti latar apa pun); alasan tidak tertulis selain bahwa jarak transparan membuat cincin cocok di semua latar.
- D-139 — tombol Kembali opsional di top bar pasien untuk halaman detail; alasan tidak tertulis.
- D-144 — judul ponsel detail pendaftaran cukup "Pendaftaran" dan nomor BK lengkap di badan halaman; alasan tidak tertulis, hasilnya nomor tampil penuh tanpa dipotong.
- D-190, D-192 — "Kontrol" dicapai lewat tab Riwayat dan kartu Beranda; "Riwayat" aktif juga di `/visits/*` dan `/follow-ups`; alasan tidak tertulis.
- D-252 — tampilan hasil eksperimen (lembar putih, sidebar transparan, top bar berlatar aplikasi, tombol kaca) adalah acuan; aturan keterbacaan (kontras, 44 px di ponsel, fokus keyboard, status = teks + warna) tetap. Alasan: keputusan user setelah memeriksa tampilan sendiri.
- D-257 — lembar inset membuat tombol dan bar aksi di ponsel selebar lembar, bukan selebar layar; alasan: user menyatakan tampilan itu sudah sesuai.
- D-260 — halaman Pengaturan akun pasien di ponsel memakai kerangka pasien agar bottom nav tidak hilang setelah mengetuk "Akun".
- D-264 — menu avatar pasien di ponsel hanya nama dan "Keluar", dan kerangka pasien untuk `settings/*` hanya untuk akun pasien tanpa role petugas; alasan: "Akun" sudah ada di bottom nav, dan petugas ber-akun-ganda tidak boleh kehilangan sidebar di ponsel.
- D-278 — nama klinik di top bar satu baris dari `APP_NAME`; alasan tidak tertulis selain bahwa nama aplikasi memakai satu sumber konfigurasi.
- D-281 — merek kerangka publik memakai teks nama klinik dan area klik 44/40 px tanpa ikon starter kit; alasan: ikon bawaan starter kit adalah merek Laravel, bukan merek klinik.
- D-285, D-297, D-304, D-331 — semua tabel daftar memakai Data Table dengan paginasi dan pemilih "Baris per halaman"; alasan tidak tertulis di sini (rincian dan alasan di [04-components/04-data-table.md](04-components/04-data-table.md)).
- D-330, D-332 — tabel berdampingan mengikuti lebar kolom lewat container `table` 560 px; alasan: tabel Asisten dan Undangan butuh 507–546 px dan kolom di layar 1024 px hanya 336 px.
- D-444 — tanpa izin atau peran = 403; di luar lingkup data yang tidak berhak diketahui keberadaannya = 404; alasan: pola Policy yang dipakai aplikasi dan praktik OWASP.
- D-468 — ambang 1280 px menu bagian pasien dirujuk ke komponen (`patient-tabs.tsx:66–67,94–96`), bukan diulang sebagai angka mandiri; alasan: satu sumber kebenaran untuk ambang.
- D-473 — batas form umum 720 px, penyeragaman tab ponsel dan penanda aktif bottom nav di Keamanan dicatat sebagai hal terbuka (12.19, 12.20); alasan: belum terverifikasi atau belum diputuskan.
- D-474 — satu pemilik per topik: istilah navigasi dan kerangka dimiliki berkas ini; bila dokumen lain bertentangan, berhenti dan lapor, tidak ada urutan menang otomatis; alasan: user menilai dokumen yang tidak sinkron sebagai masalah serius.
- D-719 — keputusan user 17 Des 2026: di halaman Antrean petugas, "Jadwal mundur" tetap tombol di ponsel dan tidak masuk menu "Lainnya" (pengecualian dari §5 butir 5; aturan umum untuk halaman lain tidak berubah); alasan: petugas langsung melihat tombolnya saat dokter terlambat, dan keterangan saat tombol tidak aktif tetap terlihat.
