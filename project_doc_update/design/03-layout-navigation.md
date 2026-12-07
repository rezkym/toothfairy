# Design 03 — Layout dan navigasi

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: kerangka halaman apa yang dipakai siapa, bagaimana sidebar, top bar, bottom nav, header halaman, tab dan tabel di layar kecil disusun, menu apa yang tampil untuk peran apa, dan apa arti istilah navigasi. |
| Sumber kebenaran | `resources/js/components/{app-sidebar,nav-main,app-top-bar,user-menu-content}.tsx`, `resources/js/components/{nav-groups,nav-items}.ts`, `resources/js/components/ui/sidebar.tsx`, `resources/js/components/patients/patient-tabs.tsx`, `resources/js/layouts/**`, `resources/js/hooks/use-mobile.tsx`, `resources/js/app.tsx`, `resources/css/app.css`, `app/Http/Middleware/HandleInertiaRequests.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md) · [02-design-tokens.md](02-design-tokens.md) (semua ukuran, warna, bayangan) · [04-components/README.md](04-components/README.md) · [05-ux-writing.md](05-ux-writing.md) · [06-accessibility.md](06-accessibility.md) · [../domains/02-access-organization/spec.md](../domains/02-access-organization/spec.md) (role dan izin) · [../06-testing.md](../06-testing.md) (pola Browser, lebar uji) |

Berkas ini hanya memuat **nilai yang dirujuk ke token**; angka ukuran, warna, bayangan dan radius ada di [02-design-tokens.md](02-design-tokens.md). Penerapan per halaman (isi layar) ada di `ui.md` tiap domain.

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

**Ukuran dan tampilan**

- Lebar **248 px** saat terbuka dan **72 px** saat diciutkan (rail ikon). Nilai di `ui/sidebar.tsx`: `SIDEBAR_WIDTH` = 62 × spasi, `SIDEBAR_WIDTH_ICON` = 18 × spasi.
- Letak: tetap di bawah top bar (`top-16` = 64 px) sampai dasar jendela. Daftar menu menggulir di dalam sidebar bila lebih panjang dari layar; di rail scrollbar disembunyikan.
- Tombol ciutkan ada di kepala sidebar, di atas grup menu, hanya pada 1024 px atau lebih: tombol kaca bulat 44 px (`--glass`, `--shadow-glass`), ikon 20 px, `aria-label` dan tooltip "Ciutkan menu" saat terbuka dan "Lebarkan menu" saat diciutkan. Pintasan Ctrl/Cmd + B.
- Status buka/ciut disimpan per perangkat lewat cookie `sidebar_state` (§2.4).
- Latar transparan (`--sidebar` = `transparent`) di atas `bg-app`, tanpa garis pemisah. Sidebar tidak gelap atau berwarna.

**Item menu** (`ui/sidebar.tsx`, `sidebarMenuButtonVariants`)

| Properti | Nilai |
|---|---|
| Bentuk | pil `rounded-full`, selebar kolom, border 1 px transparan |
| Tinggi | 44 px di bawah 1024 px (sheet), 40 px pada 1024 px atau lebih |
| Ikon | 18 px (`size-4.5`), goresan 2,25, warna `--foreground`, di atas lingkaran kaca `--glass` (36 px di bawah 1024 px, 32 px pada 1024 px atau lebih) |
| Label | 14 px/500; label yang tidak muat terpotong "…" (nama lengkap di `aria-label` dan tooltip) |
| Aktif | latar `--card` dan `--shadow-soft`, label 600 `--foreground`, lingkaran kaca transparan, tanpa border terlihat |
| Hover | latar `--sidebar-hover` |
| Rail (diciutkan) | lingkaran 44 px, ikon di tengah, label disembunyikan; tooltip nama di sisi kanan (hanya saat diciutkan pada 1024 px atau lebih, tidak di sheet) dan `aria-label` wajib |
| Fokus | cincin `--ring` 2 px, offset 2 px |

Item yang tidak diizinkan untuk peran atau hak pengguna **tidak ditampilkan**; server tetap memeriksa hak itu ([../04-security-privacy.md](../04-security-privacy.md) §Otorisasi berlapis). Syarat tampil hanya mengatur visibilitas menu.

**Grup dan judul grup**

- Urutan grup: **Hari ini → Pasien → Praktik → Dokter → Administrasi**. Grup tanpa item untuk pengguna tidak dirender (`nav-groups.ts`, `useNavGroups`).
- Judul grup: 12 px/500 `--muted-foreground`, huruf biasa (bukan kapital), tinggi 32 px; hilang saat rail diciutkan.
- Judul **hanya tampil bila grup punya paling sedikit 2 item tingkat atas** (anak tidak dihitung). Grup berisi satu item tingkat atas tanpa judul, dan daftarnya tetap diberi `aria-label` nama grup. Dikunci `app-sidebar-nested.test.tsx` ("judul grup").

**Menu bersarang (induk ▸ anak)**

| Aturan | Perilaku |
|---|---|
| Induk | Tautan ke halamannya sendiri **dan** tombol chevron di kanan (lingkaran 32 px, `aria-expanded`, `aria-label` "Buka submenu <nama>" / "Tutup submenu <nama>", `data-test="<testId>-toggle"`). Klik tautan membuka halaman induk dan anaknya; klik chevron membuka atau menutup tanpa pindah halaman |
| Anak | Dirender **hanya saat induk terbuka**, di bawah induk dengan garis kiri 1 px `--sidebar-border` dan indentasi 16 px. Bentuk sama dengan item tingkat atas (pil, 44/40 px, label 14 px/500), ikon 16 px; aktif = `--card` dan `--shadow-soft` dan label 600 |
| Terbuka | Awalnya terbuka bila induk atau salah satu anaknya sedang aktif; pengguna dapat membuka atau menutup sendiri. Status buka/tutup adalah state komponen, tidak disimpan ke cookie |
| Aktif | Hanya **satu** item `data-active="true"`: saat anak aktif, induknya terbuka tetapi tidak aktif |
| Izin | Izin induk dan anak dievaluasi terpisah. Induk tampil bila halamannya boleh **atau** minimal satu anaknya boleh. Bila halaman induk tidak boleh tetapi ada anak yang boleh, induk menjadi tombol pembuka tanpa tautan (`type="button"`, `aria-expanded`). Tanpa anak yang boleh, induk menjadi item biasa |
| Rail diciutkan | Anak, chevron dan badge disembunyikan; induk tetap satu lingkaran 44 px dengan tooltip |
| Sheet (di bawah 1024 px) | Isinya sama dengan sidebar terbuka. Memilih tautan (induk atau anak) menutup sheet; chevron tidak menutup |
| Tanpa tab | Anak adalah tujuan di menu; halaman tidak diberi tab baru |

Dikunci `app-sidebar-nested.test.tsx` (pohon, buka-tutup, aktif, izin) dan `tests/Browser/NestedMenuTest.php`.

**Badge hitungan** (antrean pekerjaan): angka di kanan label, badge bulat latar `--muted`, teks `--neutral-foreground` 12 px/500 `tabular-nums`, tinggi 20 px; **netral, bukan merah**. Tidak tampil bila 0 dan tidak tampil saat rail diciutkan. Tautan berbadge mendapat `aria-label` "<nama>, N menunggu" dan ruang kanan agar label tidak tertimpa. Sumber angka: shared prop dari `HandleInertiaRequests`.

| Item | Angka | Prop | Syarat badge |
|---|---|---|---|
| Persetujuan | `pending_approval` dalam lingkup pengguna | `pendingApprovalsCount` | selalu untuk yang melihat item |
| Permintaan perubahan | `pending` milik dokter | `pendingMedicalChangeRequestsCount` | hanya jalur dokter (asisten tanpa badge) |
| Delegasi | permintaan delegasi `pending` milik dokter | `pendingDelegationRequestsCount` | hanya dokter (Asisten ▸ Delegasi); Delegasi milik asisten tanpa badge |

**Badge gabungan:** saat induk **tertutup**, badge induk = jumlah badge anaknya ("Pasien" dari Permintaan perubahan, "Asisten" dari Delegasi; `data-test="<testId-induk>-badge"`, `aria-label` "<induk>, N menunggu"). Saat induk **terbuka**, induk tanpa badge dan badge tampil di anak (`data-test="<testId-anak>-badge"`). Penjumlahan dilakukan di frontend; backend tidak berubah. Prop persetujuan dimiliki [../domains/04-booking/backend.md](../domains/04-booking/backend.md) §5; prop perubahan klinis dan delegasi dimiliki [../domains/06-clinical-records/backend.md](../domains/06-clinical-records/backend.md) §5.

**Pohon menu per peran** (item tingkat atas; ▸ = anak):

| Peran | Item tingkat atas | Tingkat atas | Dengan anak | Judul grup yang tampil |
|---|---|---|---|---|
| Pasien | Beranda, Daftar, Keluarga, Riwayat ▸ Kontrol | 4 | 5 | Pasien |
| Asisten | Dashboard, Persetujuan, Antrean, Daftar walk-in, Pasien ▸ Permintaan perubahan, Jadwal ▸ Sesi, Laporan, Delegasi, Audit log | 9 | 11 | Hari ini, Praktik |
| Dokter (tanpa Daftar walk-in) | Dashboard, Persetujuan, Antrean, Pasien ▸ Permintaan perubahan, Jadwal ▸ Sesi, Laporan, Asisten ▸ Delegasi, Audit log | 8 | 11 | Hari ini, Praktik |
| Admin cabang | Dashboard, Persetujuan, Antrean, Daftar walk-in, Pasien, Jadwal ▸ Sesi, Laporan, Pengguna, Cabang ▸ Dokter, Audit log | 10 | 12 | Hari ini, Praktik, Administrasi |
| Superadmin | Dashboard, Laporan, Pengguna, Cabang ▸ Dokter, Pengaturan sistem ▸ (Kondisi gigi, Teks persetujuan, WhatsApp), Audit log | 6 | 10 | Administrasi |
| Admin tanpa cabang, akun tanpa role | Dashboard (menuju `/dashboard`, halaman keterangan akun) | 1 | 1 | tanpa judul |
| Asisten saat onboarding | hanya "Onboarding" | 1 | 1 | tanpa judul |

- Admin cabang tidak punya menu klinis, Pengaturan sistem, Kondisi gigi, Teks persetujuan, WhatsApp, Asisten dan Delegasi. Paket hak tiap role: [../domains/02-access-organization/spec.md](../domains/02-access-organization/spec.md) §2 dan §4.
- Dokter dan asisten memegang `audit-log.view` (lingkup praktik), sehingga "Audit log" tampil bagi mereka sebagai item terakhir. Superadmin tidak punya menu kerja harian (Persetujuan, Antrean dan seterusnya).
- Akun ganda mendapat satu item per jalur: dokter dan asisten mendapat satu "Permintaan perubahan" dan satu "Delegasi" (jalur dokter); pasien dan petugas mendapat satu grup "Pasien" berurutan: item pasien-akun lalu "Pasien" petugas.
- Daftar persis (tertutup dan terbuka) dikunci `app-sidebar-nested.test.tsx`. Jadwal publik `/jadwal` tidak masuk menu pasien login (pasien ke jadwal lewat "Daftar").
- **Keadaan kode ≠ aturan hak:** hak menu berasal dari role dan lingkupnya, bukan dari izin langsung per akun. `auth.user.permissions` dari `app/Http/Resources/UserResource.php:27` masih memakai `getAllPermissions()` (termasuk izin langsung), sehingga menu masih bisa tampil karena izin langsung. Pekerjaan kode terpisah belum dikerjakan; dokumen ini tidak ditulis ulang menunggu kode.

**Katalog item** (definisi: `nav-items.ts`; syarat dan susunan: `nav-groups.ts`). "Harian" = role doctor, assistant atau admin. Kolom "Tampil bila" hanya mengatur visibilitas; pemeriksaan di server tetap berlaku.

| Grup | Item → halaman | Ikon | `data-test` | Tampil bila |
|---|---|---|---|---|
| Hari ini | Dashboard → `staff/dashboard` (`/staff/dashboard`); selain itu `/dashboard` | `LayoutGrid` | `nav-dashboard` | menuju `staff/dashboard` bila punya `appointments.manage`; pasien tanpa `appointments.manage` tidak melihatnya |
| | Persetujuan → `staff/approvals/index` | `ListChecks` | `nav-approvals` | harian + `appointments.manage`; berbadge |
| | Antrean → `staff/queue/show` (sesi yang berjalan atau akan berjalan hari ini; sesi dipilih di header bila lebih dari satu) | `ListOrdered` | `nav-queue` | harian + `queue.manage` |
| | Daftar walk-in → `staff/walk-in/create` | `UserPlus` | `nav-walk-in` | harian + `can_walk_in` (prop server `auth.user.can_walk_in` = `appointments.manage` + `patients.manage`, bukan dokter murni; dokter tidak melihatnya; Superadmin tanpa menu karena bukan peran harian) |
| Pasien | Beranda → `patient/dashboard` (`/dashboard`) | `House` | `nav-patient-home` | role patient + `appointments.book-own`, tanpa `appointments.manage` |
| | Daftar → `patient/booking/create` | `CalendarPlus` | `nav-booking` | role patient + `appointments.book-own` |
| | Keluarga → `patient/family-members/index` | `UsersRound` | `nav-family-members` | idem |
| | Riwayat → `patient/visits/index` (aktif juga di `/visits/…`) | `History` | `nav-patient-visits` | idem |
| | ▸ Kontrol → `patient/follow-ups/index` | `CalendarClock` | `nav-patient-follow-ups` | idem |
| | Pasien → `staff/patients/index` | `Users` | `nav-patients` | harian + `patients.manage` |
| | ▸ Permintaan perubahan → `staff/change-requests/index` | `FilePenLine` | `nav-change-requests` | dokter + `medical-records.view` dan `.edit` (berbadge), atau asisten + `medical-records.view` dan `.request-change` (tanpa badge) |
| Praktik | Jadwal → `staff/schedules/index` | `CalendarClock` | `nav-practice-schedules` | harian + `schedules.manage` |
| | ▸ Sesi → `staff/sessions/index` | `CalendarCheck2` | `nav-practice-sessions` | sama dengan Jadwal |
| | Laporan → `staff/reports/index` | `ChartColumn` | `nav-practice-reports` | `reports.view` saja, tanpa syarat role |
| Dokter | Asisten → `staff/assistants/index` | `UserRoundCheck` | `nav-doctor-assistants` | dokter + `assistants.manage` |
| | ▸ Delegasi → `staff/delegations/index` | `KeyRound` | `nav-doctor-delegations` | dokter (jalur Asisten ▸ Delegasi, berbadge; href berisi `?tab=permintaan` hanya bila ada permintaan menunggu; penanda aktif membandingkan path saja); asisten + `medical-records.request-change` melihat Delegasi sebagai item tingkat atas tanpa induk dan tanpa badge |
| Administrasi | Pengguna → `admin/users` | `UserCog` | `nav-admin-users` | `users.manage` |
| | Cabang → `admin/branches` | `Building2` | `nav-admin-branches` | `branches.manage` |
| | ▸ Dokter → `admin/doctors` | `Stethoscope` | `nav-admin-doctors` | `branches.manage` |
| | Pengaturan sistem → `admin/settings` | `SlidersHorizontal` | `nav-admin-settings` | `settings.manage` |
| | ▸ Kondisi gigi → `admin/tooth-conditions` | `Smile` (lucide tidak punya ikon gigi) | `nav-admin-tooth-conditions` | `settings.manage` |
| | ▸ Teks persetujuan → `admin/consent-texts` (aktif juga di `/admin/consent-texts/{id}`) | `ScrollText` | `nav-admin-consent-texts` | `consent-texts.manage` |
| | ▸ WhatsApp → `admin/whatsapp` | `MessageCircle` | `nav-admin-whatsapp` | `whatsapp.manage` |
| | Audit log → `admin/audit-log` | `FileClock` | `nav-admin-audit-log` | `audit-log.view`, tanpa syarat role |
| (tanpa judul) | Onboarding → `staff/onboarding/index` (mengalihkan ke `staff/onboarding/show` bila ada penugasan menunggu), didefinisikan di `app-sidebar.tsx` (`OnboardingNav`), bukan di `nav-items.ts` | `ClipboardCheck` | `nav-onboarding` | hanya selama halaman `staff/onboarding/show`; selalu aktif |

Item Administrasi dan Laporan hanya memeriksa hak pada `auth.user.permissions`. Server tetap memeriksa Policy dan Gate masing-masing.

**Kerangka onboarding:** selama penugasan berstatus `pending_configuration`, sidebar hanya berisi "Onboarding" (tanpa judul grup). "Keluar" lewat menu avatar; "Pengaturan akun" disembunyikan di sana (§2.2). `staff/onboarding/show` tidak ada di menu selain kerangka onboarding: pengguna diarahkan ke sana otomatis. `staff/appointments/show` tidak ada di menu: dibuka dari baris antrean dan persetujuan.

**Jarak klik:** anak menu = 2 klik di desktop (1 bila induk sudah terbuka) dan 3 klik di ponsel petugas (Buka menu → induk atau chevron → anak). Delegasi asisten dan item tingkat atas lain tetap 1 klik di desktop. Pengaturan akun dan Keluar = 2 klik lewat avatar.

**Komponen sidebar**

| Komponen | Berkas | Tugas |
|---|---|---|
| `Sidebar`, `SidebarContent`, `SidebarGroup`, `SidebarGroupLabel`, `SidebarMenu`, `SidebarMenuItem` | `components/ui/sidebar.tsx` (kit, diubah) | Wadah sidebar (1024 px atau lebih) atau `Sheet` (di bawah 1024 px), grup, judul grup, daftar item |
| `SidebarMenuButton` | idem | Item tingkat atas dan tombol induk. Dipakai `asChild` di atas `Link` (item biasa dan induk bertautan) atau sebagai `button` (induk tanpa tautan) |
| `SidebarMenuAction` | idem | Tombol chevron pembuka submenu: lingkaran 32 px di kanan baris induk (area sentuh diperluas 8 px di bawah 768 px), `ChevronRight` berputar 90° saat terbuka |
| `SidebarMenuSub`, `SidebarMenuSubItem`, `SidebarMenuSubButton` | idem | Daftar anak: indentasi 16 px, garis kiri 1 px `--sidebar-border`, item pil 44/40 px, ikon 16 px |
| `SidebarMenuBadge` | idem | Badge hitungan (lewat `NavBadge` di `nav-main.tsx`) |
| `NavMain` (diekspor); `NavLeafItem`, `NavParentItem`, `NavChildItem`, `NavBadge` (internal) | `components/nav-main.tsx` | Merender satu grup: item biasa, induk dengan anak, anak, badge; mengelola state buka/tutup induk dan badge gabungan |
| `useNavGroups`, `nest` | `components/nav-groups.ts` | Menyusun grup dan induk-anak dari peran dan hak pengguna |
| `NavLeaf`, `NavParent`, `NavEntry` (tipe) | `components/nav-main.tsx` | Item biasa; induk (`children`, `href` opsional); gabungan keduanya |
| `SidebarRail` | `components/ui/sidebar.tsx` | Ada di berkas kit tetapi tidak dipakai di aplikasi; rencana pencopotan bersama bagian kit lain yang tidak terpakai |

- Induk berisi dua kontrol terpisah: tautan ke halamannya (`SidebarMenuButton` `asChild` + `Link`) dan tombol chevron (`SidebarMenuAction`). Induk tanpa hak halaman memakai `SidebarMenuButton` sebagai `button` (`aria-expanded`) dan chevron keluar dari urutan Tab.
- Anak hanya dirender saat induk terbuka; saat sidebar diciutkan, anak, chevron dan badge disembunyikan lewat `group-data-[collapsible=icon]:hidden`.
- State buka/tutup induk ada di komponen (`useState`), awalnya mengikuti item aktif; tidak ada cookie atau paket baru.
- State yang wajib ada: default, hover (`--sidebar-hover`), fokus keyboard, aktif, diciutkan (rail), terbuka/tertutup (induk). Teks label dan aksesibilitas menu bersarang: [05-ux-writing.md](05-ux-writing.md) dan [06-accessibility.md](06-accessibility.md).
- Pencopotan bagian kit yang terbukti tidak terpakai (varian `secondary` `Button`; varian `secondary`, `destructive`, `outline` `Badge`; `SidebarRail`) dan test khususnya dikerjakan sebagai pekerjaan kode terpisah (keadaan kode: `components/ui/sidebar.tsx`, `components/ui/badge.tsx`, `components/ui/button.tsx`); varian bawaan `Badge` tetap.

### 2.2 Top bar

- Tinggi 64 px, latar `bg-app`, tanpa garis; menempel di atas saat halaman bergulir (`sticky`). Padding samping 20 px.
- Kiri: nama klinik berupa **teks saja**, tanpa logo gambar, **satu baris** (18 px/700) dari shared prop `name` (= `APP_NAME`, bawaan "Klinik Gigi Dr. Edrizal"). Bukan tautan.
- Kanan, jarak 12 px antarelemen:
  1. **Lonceng notifikasi:** tombol ikon bulat **kaca** 44 px di semua lebar (`--glass`, `--glass-border`, `--shadow-glass`), ikon `Bell` 20 px. Bila ada yang belum dibaca, tampil titik 10 px `--danger-solid` bercincin 2 px `--glass-border` dan angka di `aria-label` ("Notifikasi, 3 belum dibaca"). Jumlah diambil dari `/polling/notifications/unread-count` tiap 10 detik ([../02-architecture.md](../02-architecture.md) §Polling). Klik membuka **panel daftar notifikasi langsung di bawah lonceng**, tanpa pindah halaman, untuk semua role. Isi dan perilaku panel: [../domains/09-notifications/ui.md](../domains/09-notifications/ui.md) §3.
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
- Gutter lembar ke tepi jendela dan padding lembar mengikuti [02-design-tokens.md](02-design-tokens.md) §7.1: kanan dan bawah 20 px, kiri 4 px dari sidebar (1024 px atau lebih); 16 px (768–1023 px); 8 px (di bawah 768 px). Padding dalam 32 / 24 / 16 px. Jarak antarseksi di dalam lembar 32 px (768 px atau lebih) atau 24 px (di bawah 768 px).
- Lembar langsung di bawah top bar (tanpa gutter atas) dan **ikut bergulir** bersama halaman; tidak ada scroll di dalam scroll, kecuali tabel lebar (§6). Halaman tidak pernah bergulir horizontal (`overflow-x-clip`).
- Lebar isi: tabel dan daftar memakai lebar penuh lembar. Teks panjang dibatasi `max-w-prose`. Batas lebar form: tiap halaman form memakai pembatasnya sendiri (mis. `settings/layout.tsx`: `max-w-xl`); aturan umum "maksimum 720 px" tidak ditemukan di kode `[TERBUKA OQ baru: batas form umum 720 px belum terverifikasi]`.

### 2.4 Hasil verifikasi kerangka aplikasi

- **Nama layout:** `resources/js/layouts/app/app-sidebar-layout.tsx`, default export `AppSidebarLayout`. Dipasang lewat `layouts/app-layout.tsx` dan dipilih `resources/js/layouts/resolve-layout.ts` (dipakai `resources/js/app.tsx`): `auth/*` → `AuthLayout`, `patient/*` → `PatientLayout`, `public/*` → `PublicLayout`, `settings/*` → kerangka pasien atau aplikasi + `SettingsLayout` (§3.1), halaman lain → `AppLayout`. Komponen kerangka: `app-shell` (SidebarProvider), `app-top-bar`, `app-sidebar` + `nav-main` + `nav-groups` + `nav-items` (sidebar), `app-content` (SidebarInset).
- **Cookie sidebar:** `components/ui/sidebar.tsx` menulis cookie `sidebar_state` (`true`/`false`, `path=/`, umur 7 hari) setiap kali sidebar desktop dibuka atau diciutkan. `HandleInertiaRequests` mengirim prop `sidebarOpen` dari cookie itu, dan `bootstrap/app.php` mengecualikannya dari enkripsi cookie. Status bertahan setelah halaman dimuat ulang (dibuktikan `tests/Browser/AppShellTest.php`). Pintasan bawaan: Ctrl/Cmd + B.
- **Sheet ponsel dan tablet:** saat `useIsMobile()` benar, sidebar dirender sebagai `Sheet` (Radix Dialog) dari kiri dengan state `openMobile`, dibuka lewat `SidebarTrigger`. Batas `useIsMobile` bawaan kit 768 px diubah ke **1024 px** (`MOBILE_BREAKPOINT` di `resources/js/hooks/use-mobile.tsx`).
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
- Item aktif: ikon dan label `--primary` dan penanda 2 px `--primary` selebar ikon (20 px) di atas ikon (`data-test="bottom-nav-active-marker"`); `aria-current="page"`. "Akun" aktif hanya di `/settings/profile`; halaman Keamanan (`/settings/security`) tidak menandai item mana pun `[TERBUKA OQ baru: penanda aktif bottom nav di Keamanan]`.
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

## Petugas/Admin di ponsel dan tablet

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
5. **Ponsel:** angka dan tombol utama pindah ke bawah judul; tombol utama melebar penuh; aksi lain masuk menu "Lainnya".

Aturan judul:

- `h1` berupa **kata benda** ("Persetujuan pendaftaran", "Antrean", nama pasien), bukan sapaan ("Selamat datang, …").
- Pengecualian: Beranda pasien boleh menyapa dengan nama pemilik akun **tanpa emoji**, karena halaman itu rumah pribadi pasien.
- Pola halaman (judul, satu aksi utama, keadaan, badge status, zona waktu, gulir) mengikuti aturan bersama: [05-ux-writing.md](05-ux-writing.md) §Judul halaman dan label aksi dan [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) §Keadaan halaman. Susunan isi tiap halaman ada di `ui.md` domain pemilik.

## 6. Tabel di layar kecil

- **768 px atau lebih:** tabel (spesifikasi [04-components/03-tables-lists.md](04-components/03-tables-lists.md) dan [04-components/04-data-table.md](04-components/04-data-table.md)).
- **Di bawah 768 px:** setiap baris menjadi kartu baris dua baris: **baris 1** identitas dan angka/status kunci; **baris 2** field lain 14 px abu dipisah " · "; aksi satu tombol di kanan atau menu titik tiga. Field **tidak boleh hilang**, hanya pindah ke baris 2.
- **Data Table (semua tabel daftar):** hanya Persetujuan dan Antrean yang punya kotak pilih; di keduanya kotak pilih baris berada di **kolom kanan tambahan** (area sentuh 44 px, `max-md:-col-start-2`, menempati dua baris kartu) sehingga penempatan `col-start-1`/`col-start-2` milik halaman tidak bergeser; judul kolom disembunyikan dan urut kolom lewat `Select` "Urutkan menurut" di atas daftar ([04-components/04-data-table.md](04-components/04-data-table.md)). Halaman dengan grid sendiri dan kotak pilih menambah satu kolom `auto` (antrean: tiga baris per pendaftaran); halaman tanpa kotak pilih memakai grid bawaan dua kolom; audit log tiga kolom `grid-cols-[auto_minmax(0,1fr)_auto]`.
- **Dua tabel berdampingan:** di `staff/assistants` (768 px atau lebih) bentuk daftar dua baris atau tabel mengikuti **lebar kolom**, bukan lebar layar: opsi `layout="container"` di Data Table; kolom di bawah 560 px = daftar dua baris dengan "Urutkan menurut" di kiri dan "Baris per halaman" di kanan, kolom 560 px atau lebih = tabel ("Baris per halaman" di kiri). Token ambang: `--container-table` ([02-design-tokens.md](02-design-tokens.md) §11). `staff/delegations` (dokter dan asisten) memakai pola yang sama untuk Delegasi (kiri) dan Permintaan (kanan); segmen ponsel `?tab=permintaan`.
- Tabel yang harus tetap tabel (laporan) bergulir horizontal **di dalam bingkainya sendiri**, kolom pertama menempel. Bingkai gulir ada di `ui/table` (`div[data-slot="table-frame"]`, `overflow-x-auto`); `reports/report-table` tidak memasang pembungkus `overflow-x-auto` kedua. Halaman tidak pernah bergulir horizontal. Filter laporan di ponsel: [../domains/10-reports-audit/ui.md](../domains/10-reports-audit/ui.md) §6.

## 7. Tab

### Tab pil

- Satu baris tab berikon 16 px di bawah header.
- Pita tab: `bg-tab-strip` dan `rounded-tab-strip` (22 px), daftar `gap-1 p-1.5` ([02-design-tokens.md](02-design-tokens.md) §7.3 dan §8; [04-components/01-buttons-forms.md](04-components/01-buttons-forms.md)).
- Item: *pill* `rounded-full`, 14 px/500, tinggi 44 px di bawah 768 px dan 40 px pada 768 px atau lebih.
- Tab aktif: `bg-tab-active` berteks putih dan `--shadow-tab`. Tab lain: teks `--muted-foreground`, hover `--card`.
- Di ponsel baris tab **bergulir horizontal di dalam barisnya sendiri**.
- **Penerapan belum seragam** `[TERBUKA OQ baru: penyeragaman tinggi tab ponsel 44/40 px dan satu komponen tab bersama]`. Pemakai saat ini:
  - `staff/visits/show` (di bawah 1024 px) dan `staff/patients/show` (di bawah 1280 px) memakai pita dan tinggi 44/40 px.
  - `change-request-status-tabs` dan `staff/schedules` memakai tinggi 40 px tanpa pita (aktif tanpa `--shadow-tab`, hover `--accent`).
  - `patient-history-tabs` memakai 44/40 px tanpa pita.
  - `patient-tabs` memakai menu tegak mulai 1280 px (§7a).
  Sampai ada keputusan, tiap layar memakai pola dan ukuran yang sudah dipakainya; tidak ada komponen tab bersama.

### Tab bergaris

- **Komponen:** `components/ui/tabs.tsx` (`Tabs`, `TabsList`, `TabsTrigger`, `TabsContent`) di atas `@radix-ui/react-tabs`. `TabsList`: `flex items-end gap-8 border-b border-border`, tanpa latar. `TabsTrigger`: `inline-flex items-center gap-1.5`, teks `text-base font-medium`; **aktif** `text-foreground` dengan garis bawah tebal 3 px (`after:h-0.75 bg-foreground`, menimpa garis `border-b` daftar); **tidak aktif** `text-muted-foreground`, hover `text-foreground`; berat huruf sama di dua keadaan agar lebar tab tidak berubah. Tinggi `h-11` (44 px) di ponsel, `md:h-10` (40 px) pada 768 px atau lebih. `TabsContent` memakai `tabIndex={-1}`: panel selalu diawali kolom cari atau kontrol, jadi urutan Tab = tab aktif → isi panel. Fokus: `focus-visible:outline-2 outline-offset-2 outline-ring`.
- **Pengendalian:** tab dikendalikan URL (`value` = `pending ?? view`, `view` dari `readListView`; `onValueChange` → `router.get` dengan `listViewQuery`, `preserveState`, `preserveScroll`) dengan **state optimistis** `pending`: tab terpilih berpindah seketika dan dilepas di `onFinish`. Satu klik tidak boleh mengirim dua kunjungan: Radix memanggil `onValueChange` dua kali dalam satu event (mouseDown memanggil `focus()`, lalu `onFocus` memilih lagi), sehingga penolak sinkron `chosen` (`useRef`) menyertai state. Panel tab tidak aktif dirender kosong dan tersembunyi.
- **Pil perhatian** (angka yang perlu ditindaklanjuti di dalam tab): komponen milik [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md) §Pil perhatian.
- **Dipakai:** `staff/delegations` (`components/delegations/delegations-layout.tsx`); pemicunya ber-`data-test` `delegations-tab-delegasi` dan `delegations-tab-permintaan`. Halaman lain belum memakai tab bergaris ini (`staff/assistants` memakai segmen `ListViewSwitch`; `staff/schedules` memakai tab sendiri).

### Tab ber-URL

Kapan tab dipakai dan kapan halaman terpisah:

- **Tab** = beberapa sisi dari **satu objek** (detail pasien: Ringkasan, Kunjungan, Lampiran, Kontrol; odontogram dilihat di detail kunjungan).
- **Halaman terpisah** = tujuan berbeda (menu). Tab tidak dipakai untuk menggantikan menu; tujuan yang berkaitan dikelompokkan sebagai induk ▸ anak di sidebar (§2.1).
- Setiap tab punya URL sendiri (query `?tab=`) agar bisa dibuka langsung dan tombol kembali browser berfungsi.

Mekanisme yang terverifikasi (Inertia React 3.11.0):

- Tiap tab adalah `<Link>` Inertia biasa (kunjungan GET) ke URL halaman yang sama dengan query, mis. `index({ query: { tab: 'exceptions' } })` dari Wayfinder, ditambah `preserveScroll`. Kunjungan menambah entri riwayat browser secara bawaan (`replace: false`); kunjungan ke URL yang sama otomatis `replace` (dokumentasi Inertia v3: [Links](https://inertiajs.com/docs/v3/the-basics/links) dan [Manual visits](https://inertiajs.com/docs/v3/the-basics/manual-visits)).
- Tab aktif dibaca dari URL halaman (`usePage().url`, query `tab`); nilai kosong atau tak dikenal jatuh ke tab pertama. Server tidak perlu membaca `tab` (props sama untuk semua tab).
- Markup: `<nav aria-label="…">` berisi tautan dengan `aria-current="page"` pada tab aktif (bukan `role="tablist"`, karena tiap tab adalah URL atau kunjungan sendiri). Aturan semantik navigasi: [06-accessibility.md](06-accessibility.md) §Semantik navigasi.
- Dokumentasi Inertia tidak menjelaskan pemulihan halaman saat tombol Kembali; perilakunya dibuktikan Browser test `tests/Browser/ScheduleManagementFlowTest.php`: buka tab kedua → URL memuat `?tab=exceptions` → tombol Kembali memulihkan tab pertama; membuka URL ber-`?tab=` langsung menampilkan tab itu.
- Bila server mengalihkan ke URL tanpa `?tab=` setelah simpan (mis. `staff.schedules.index`), halaman memulihkan URL tab dengan `router.replace({ url, preserveScroll: true, preserveState: true })` (kunjungan sisi klien tanpa permintaan server); dibuktikan test yang sama (URL tetap `?tab=exceptions` setelah simpan pengecualian). Pemakaian di jadwal: [../domains/03-schedule-sessions/ui.md](../domains/03-schedule-sessions/ui.md) §3.

### 7a. `staff/patients/show` dua kolom: panel profil dan menu tegak

Ambang lebar dirujuk ke komponen: `resources/js/components/patients/patient-tabs.tsx` (komentar baris 66–67 dan kelas `xl:` baris 94–96 dan di bawahnya). Nilainya **1280 px (`xl`)**.

- **1280 px atau lebih:** dua kolom berdampingan, atas sejajar. Kiri = **panel profil** (satu `Card`, lebar 320 px, `xl:w-80`); kanan = isi bagian yang dipilih (`data-test="patient-content"`, `min-w-0 flex-1`). Wadah flex memakai `gap-3 md:gap-4`. Pada 1024 px kolom isi hanya sekitar 384 px (panel 288 px + sidebar 248 px) sehingga tabel Kunjungan terpotong di bingkainya dan "Lihat kunjungan" tertutup; karena itu ambangnya bukan 1024 px.
- **Di bawah 1280 px (termasuk 1024–1279 px):** satu kolom. Panel di atas isi, selebar kolom yang sama; menu bagian menjadi **satu baris yang bergulir horizontal di dalam barisnya sendiri** (pola tab pil, tanpa menambah scroll halaman). Saat halaman dibuka di bagian selain Ringkasan, pita digulir lewat `scrollLeft` pitanya (bukan `scrollIntoView`, yang bisa ikut menggulir halaman; tanpa animasi) sehingga pil `aria-current="page"` terlihat penuh di tengah pita; mulai 1280 px tidak ada efek.
- **Isi panel, berurutan (urutan DOM = urutan visual, tanpa `order-*`):**
  1. avatar inisial 56 px (`size-14`, hiasan, `aria-hidden`), nama, meta "umur · jenis kelamin" (bagian kosong dibuang; akun keluarga ada di blok "Kontak & akun"), badge No. RM. Nama sebagai h1 hanya pada 1024 px atau lebih (di bawah 1024 px h1 ada di top bar; tetap `lg:block` walau dua kolom baru mulai 1280 px). Di bawah 1024 px nama lengkap juga tampil di kotak profil, di samping avatar, sebagai paragraf `<p>` (bukan heading) `text-xl font-semibold break-words lg:hidden`: boleh turun baris dan tidak terpotong; salinan ini `aria-hidden` agar pembaca layar tidak mendengar nama dua kali (nama yang sama sudah dibaca h1 top bar). Mulai 1280 px avatar ditumpuk di atas nama (`xl:flex-col`) agar nama panjang tidak pecah di tengah kata; di bawah 1280 px avatar di samping nama;
  2. aksi: menu "Lainnya" lalu tombol utama "Daftarkan ke sesi" (satu tombol utama per panel; hanya bila `auth.user.can_walk_in`; "Lainnya" tetap di kiri untuk semua peran agar posisinya konsisten, tanpa `justify-end` bagi dokter);
  3. **menu bagian** `Ringkasan | Kunjungan | Lampiran | Kontrol` (`<nav aria-label="Bagian pasien">`);
  4. blok "Identitas" (NIK, Tanggal lahir, Jenis kelamin) lalu "Kontak & akun" (Nomor HP, Alamat, Akun keluarga): daftar label–nilai `dl`, **tidak bisa dilipat**, nilai kosong "—". Kedua blok berdampingan pada 768–1279 px (`md:grid-cols-2 xl:grid-cols-1`) dan bertumpuk di lebar lainnya (di bawah 768 px dan 1280 px atau lebih).
- **Garis seksi selebar kartu:** `Card` panel `gap-0 p-0` (termasuk `md:p-0`); tiap seksi (profil + aksi, menu bagian, blok informasi) memegang padding sendiri `p-4 md:p-5`, dan seksi kedua dan seterusnya memakai `border-t` sehingga garis menyentuh tepi dalam kartu (tiga seksi bergaris penuh pada 1280 px atau lebih). Garis seksi menu bagian hanya ada mulai 1280 px (di bawahnya menu berupa pita pil tanpa garis tambahan). Saat blok informasi berdampingan (768–1279 px) garis ada di **wadah grid**, bukan per blok, agar garis utuh; saat bertumpuk blok "Kontak & akun" membawa `border-t` sendiri.
- **Menu tegak (1280 px atau lebih, `xl:flex-col`):** item setinggi 40 px dengan `rounded-lg px-3 text-sm font-medium`, jarak `gap-3`, ikon dan chevron kanan `size-4`. Bagian aktif memakai `bg-primary-soft font-semibold text-foreground` dan `aria-current="page"`; bagian lain memakai `text-foreground hover:bg-accent`. Di bawah 1280 px, DOM yang sama memakai pita tab pil tanpa chevron. Cincin fokus `--ring`. Tanpa hak klinis (`can_view_clinical` false; Admin, Superadmin) menu tidak dirender sama sekali dan `?tab=` klinis jatuh ke Ringkasan.
- **Isi tab Kunjungan, Lampiran dan Kontrol, urutan judul → cari → tabel:** kolom isi kanan memuat satu `<section>` per tab (`patient-visit-history`, `medical-file-list`, `staff-follow-up-list`) dengan urutan DOM = urutan tampilan di semua lebar: judul tab (h2 "Kunjungan", "Lampiran", "Jadwal kontrol") **paling atas**, lalu bar atas `DataTableToolbar` (di ponsel: kolom cari selebar layar, lalu "Urutkan menurut" dan "Baris per halaman"; mulai 768 px: "Baris per halaman" kiri dan cari kanan dalam satu baris), lalu tabel dan baris bawah paginasi. Hanya tiga tab profil ini yang berurutan demikian; halaman lain yang memakai `DataTableToolbar` (kolom cari di atas tabel) tidak berubah. Isi tab: [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md) §3 (identitas pasien) dan [../domains/06-clinical-records/ui.md](../domains/06-clinical-records/ui.md) §3.
- **Tetap:** URL `?tab=`, izin, data identitas, dialog dan sheet (Ubah identitas, Pindahkan, Tautkan, Reset password), fokus kembali ke "Lainnya" setelah dialog tertutup.

## 8. Keadaan halaman global

| Keadaan | Tampilan |
|---|---|
| Wajib ganti password sementara | Kerangka auth; menu dan bottom nav tidak tampil |
| Wajib setujui teks persetujuan baru | Kerangka auth; idem |
| Onboarding asisten belum selesai | Kerangka aplikasi dengan sidebar hanya "Onboarding"; "Keluar" lewat menu avatar (hanya nama dan "Keluar") |
| Halaman 403/404/419/500/503 | Kerangka sesuai login; lembar rata tengah berisi kode status kecil, judul (h1), satu kalimat dan satu tombol utama "Kembali ke Beranda" (ke `/`: tamu → login, pengguna login → beranda sesuai perannya). Halaman `errors/show`; teks di [05-ux-writing.md](05-ux-writing.md) §Galat global dan keadaan galat di [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) §Keadaan galat |

- Aturan umum akses: tanpa izin atau peran = **403**; di luar lingkup data yang tidak berhak diketahui keberadaannya = **404** ([../04-security-privacy.md](../04-security-privacy.md) §Otorisasi berlapis).
- Kerangka aplikasi bila login, kerangka publik bila tamu.
- **Keterbatasan:** alamat yang tidak punya rute tidak melewati middleware `web`, sehingga pengguna login melihat kerangka publik (tombol tetap membawa ke beranda perannya). `Route::fallback` tidak dibuat (keadaan kode: `routes/web.php`; pekerjaan terpisah bila diputuskan).
- Status lain (405, 429, 401) masih halaman bawaan Laravel berbahasa Inggris.
- Halaman 403 tanpa peran atau izin diselaraskan dengan aturan umum akses di atas; pekerjaan kode terpisah bila ada selisih (keadaan kode: `resources/js/pages/errors/show.tsx`, `bootstrap/app.php`).

## Hal terbuka

| Hal | Rujukan |
|---|---|
| Batas lebar form umum "maksimum 720 px" belum terverifikasi di kode | OQ baru, nomor diberikan saat [../09-open-items.md](../09-open-items.md) ditulis; §2.3 |
| Penanda aktif bottom nav di halaman Keamanan | OQ baru; §3 |
| Penyeragaman tinggi tab ponsel (44/40 px per pemakai) dan satu komponen tab bersama | OQ baru; §7 Tab pil |
| Izin langsung per akun masih memengaruhi `auth.user.permissions` di kode | pekerjaan kode terpisah; §2.1 Pohon menu |
| Pencopotan bagian kit tak terpakai (Button secondary, Badge secondary/destructive/outline, SidebarRail) | pekerjaan kode terpisah; §2.1 Komponen sidebar |

## Keputusan & alasan

Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini.

- D-16 — keterbacaan menang atas kemiripan dengan gambar acuan bila keduanya bertentangan; susunan kerangka mengambil bentuk komponen acuan (sidebar ikon dan tulisan yang bisa diciutkan) dengan prioritas keterbacaan.
- D-17 — hanya mode terang; tidak ada pengaturan tampilan atau varian gelap di kerangka.
- D-46 — logo kerangka aplikasi berupa teks nama klinik saja, ikon Laravel kit dibuang; sheet sidebar di bawah 1024 px selebar 248 px sama dengan desktop; h1 top bar di bawah 1024 px = judul breadcrumb terakhir; teks tombol menu: "Ciutkan menu"/"Lebarkan menu" (desktop), "Buka menu" (ponsel), judul sheet tersembunyi "Menu"; batas sheet 1024 px lewat `MOBILE_BREAKPOINT`. Alasan: keputusan user untuk melengkapi detail kerangka yang tidak tertulis di dokumen desain.
- D-47 — bottom nav pasien `fixed` dengan latar `--card`, garis atas, tanpa bayangan, penanda aktif 2 px; top bar ponsel pasien tanpa merek; kerangka auth berkartu dengan merek teks; bottom nav tampil di bawah 1024 px dan hilang pada 1024 px atau lebih. Alasan: detail kerangka pasien dan auth yang tidak tertulis di dokumen desain, ditetapkan user.
- D-94 — selama onboarding sidebar hanya berisi "Onboarding" dan "Pengaturan akun" disembunyikan di menu avatar; alasan tidak tertulis di dokumen sumber.
- D-107 — kerangka publik memakai `main` tanpa lembar putih; alasan tidak tertulis.
- D-114 — cincin fokus keyboard memakai outline penuh 2 px offset 2 px (jarak transparan, mengikuti latar apa pun); alasan tidak tertulis selain bahwa jarak transparan membuat cincin cocok di semua latar.
- D-139 — tombol Kembali opsional di top bar pasien untuk halaman detail; alasan tidak tertulis.
- D-144 — judul ponsel detail pendaftaran cukup "Pendaftaran" dan nomor BK lengkap di badan halaman (keputusan user 11 Nov 2026); alasan tidak tertulis, hasilnya nomor tampil penuh tanpa dipotong.
- D-190, D-192 — "Kontrol" dicapai lewat tab Riwayat dan kartu Beranda; "Riwayat" aktif juga di `/visits/*` dan `/follow-ups`; alasan tidak tertulis.
- D-242, D-250 — paket hak Admin cabang dan hak audit log dokter/asisten (lingkup praktik) menentukan siapa melihat item Administrasi dan Audit log; alasan tidak tertulis di sini (aturan haknya ada di domain 02 dan 10).
- D-252 — tampilan hasil eksperimen (lembar putih, sidebar transparan, top bar berlatar aplikasi, tombol kaca) menjadi acuan dan menggantikan aturan lama yang bertentangan; aturan keterbacaan (kontras, 44 px di ponsel, fokus keyboard, status = teks + warna) tetap. Alasan: keputusan user setelah memeriksa tampilan sendiri.
- D-257 — lembar inset membuat tombol dan bar aksi di ponsel selebar lembar, bukan selebar layar; alasan: user menyatakan tampilan itu sudah sesuai.
- D-259 — menu dikurangi dengan menu bersarang (pasangan topik jadi anak dari satu induk di sidebar, bukan tab di halaman); alasan: agar pengguna tidak kewalahan oleh banyak menu (D-256).
- D-260 — halaman Pengaturan akun pasien di ponsel memakai kerangka pasien agar bottom nav tidak hilang setelah mengetuk "Akun".
- D-262 — pohon menu bersarang final, tombol "Pengaturan akun" dan "Keluar" di bawah sidebar dihapus, judul grup berisi satu item disembunyikan, badge gabungan di induk tertutup; alasan: mengurangi menu ganda dan pilihan.
- D-264 — menu avatar pasien di ponsel hanya nama dan "Keluar", dan kerangka pasien untuk `settings/*` hanya untuk akun pasien tanpa role petugas; alasan: "Akun" sudah ada di bottom nav, dan petugas ber-akun-ganda tidak boleh kehilangan sidebar di ponsel.
- D-266 — dokter murni tidak punya "Daftar walk-in" (syarat `can_walk_in`); alasan tidak tertulis di sini.
- D-278 — nama klinik di top bar satu baris dari `APP_NAME`; alasan tidak tertulis selain bahwa nama aplikasi memakai satu sumber konfigurasi.
- D-281 — merek kerangka publik memakai teks nama klinik dan area klik 44/40 px tanpa ikon starter kit; alasan: ikon sebelumnya adalah merek bawaan Laravel.
- D-285, D-297, D-304, D-331 — semua tabel daftar memakai Data Table dengan paginasi dan pemilih "Baris per halaman"; alasan tidak tertulis di sini (rincian dan alasan di [04-components/04-data-table.md](04-components/04-data-table.md)).
- D-330, D-332 — tabel berdampingan mengikuti lebar kolom lewat container `table` 560 px; alasan: tabel Asisten dan Undangan butuh 507–546 px dan kolom di layar 1024 px hanya 336 px.
- D-340, D-343, D-344 — detail pasien dua kolom mulai 1280 px (bukan 1024 px) dengan menu tegak; alasan: pada 1024 px kolom isi hanya sekitar 384 px sehingga tabel Kunjungan terpotong dan tombol "Lihat kunjungan" tertutup.
- D-392 — nama pasien juga di kotak profil di bawah 1024 px dan urutan judul → cari → tabel di tab riwayat pasien; alasan tidak tertulis selain urutan DOM = urutan tampilan di semua lebar.
- D-422 — bagian kit yang terbukti tak terpakai (Button secondary, Badge secondary/destructive/outline, SidebarRail) akan dicopot beserta test khususnya; varian bawaan Badge tetap. Alasan: terbukti tidak terpakai; pekerjaan kode terpisah.
- D-439 — hak berasal dari role dan lingkup, izin langsung per akun dihapus; alasan: model hak akses yang disepakati user di sesi diskusi RBAC. Pekerjaan kode terpisah (lihat §2.1 "Keadaan kode ≠ aturan hak").
- D-444 — tanpa izin atau peran = 403; di luar lingkup data yang tidak berhak diketahui keberadaannya = 404; alasan: pola Policy yang dipakai aplikasi dan praktik OWASP.
- D-468 — ambang 1280 px menu bagian pasien dirujuk ke komponen (`patient-tabs.tsx:66–67,94–96`), bukan diulang sebagai angka mandiri; alasan: satu sumber kebenaran untuk ambang.
- D-473 — batas form umum 720 px, penyeragaman tab ponsel dan penanda aktif bottom nav di Keamanan dicatat sebagai hal terbuka (12.19, 12.20); alasan: belum terverifikasi atau belum diputuskan.
- D-474 — satu pemilik per topik: istilah navigasi dan kerangka dimiliki berkas ini; bila dokumen lain bertentangan, berhenti dan lapor, tidak ada urutan menang otomatis.
