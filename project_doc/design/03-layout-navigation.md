# Design 03 — Layout & Navigasi

| Metadata | Nilai |
|---|---|
| Status | Diselaraskan dengan kode `staging` `b43b551` — 22 November 2026 (T12.8c, M12); 24 November 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276]; 4 Desember 2026 — §7a nama pasien juga di kotak profil di bawah 1024px, kalimat kosong yang berakhir nama pasien, dan urutan judul → kolom cari → tabel di tab riwayat pasien [D-392] |
| Sumber | `[PNG]` P1–P9, `[D-16]`, `[D-17]`, `[D-252]`, `[D-257]`, `[D-259]`, `[D-260]`, `[D-262]`, `[D-264]`, `[DL-49]`, tasteskill *app screens* §3–4, §12 `[TASTE]`, pohon halaman `03-system-design.md` §2.3 |
| Nilai | Semua ukuran/warna merujuk `02-design-tokens.md` |
| Bukti kode | `components/{app-sidebar,nav-main,nav-groups,nav-items,app-top-bar,user-menu-content}.tsx`, `components/ui/sidebar.tsx`, `layouts/**`, `app.tsx`, `css/app.css`; tes `components/app-sidebar.test.tsx`, `components/app-sidebar-nested.test.tsx`, `layouts/resolve-layout.test.tsx` |

## 1. Kerangka (shell)

| Kerangka | Dipakai oleh | Layout kit yang diubah [KIT] |
|---|---|---|
| **Kerangka aplikasi** | Petugas (asisten, dokter), Admin, Superadmin (termasuk halaman `settings/*` mereka di semua lebar), dan pasien di layar ≥1024px | `AppSidebarLayout` di `resources/js/layouts/app/app-sidebar-layout.tsx` (hasil VERIFIKASI §2.4) |
| **Kerangka pasien ponsel** | Pasien di layar <1024px: halaman `patient/*` dan `settings/*` akun berperan pasien tanpa role petugas [D-260, D-264] | `PatientLayout`: top bar + bottom nav menggantikan sidebar [DL-49] |
| **Kerangka auth** | Login, daftar akun, lupa password/OTP, kode reset dari klinik [D-36], ganti password sementara, persetujuan data | `AuthCardLayout` (kartu di tengah, latar `bg-app`; merek teks nama klinik berupa tautan ke beranda dengan area sentuh minimal 44px di <768px dan 40px di atasnya, `design/07` §5, D-281) |
| **Kerangka publik** | Jadwal & sisa kuota tanpa login [DL-43] | `PublicLayout`: top bar sederhana (`AppLogo`: **teks nama aplikasi saja** dari shared prop `name` (= `config('app.name')`), 14px/600, tanpa kotak atau ikon logo [D-281; ikon bawaan starter kit dibuang seperti di kerangka aplikasi, D-46], tautan ke beranda dengan area sentuh minimal 44px tingginya di <768px dan 40px di atasnya (`min-h-11 md:min-h-10`, teks tetap di tengah, tinggi bar tidak berubah; `design/07` §5, D-281); nama tidak dipotong dan boleh turun ke baris kedua bila kurang tempat (di 360px; di 390px, 768px, dan 1440px satu baris); tombol "Masuk" + "Daftar akun" tidak berubah) + `main` tanpa lembar putih [D-107] |

Pemilihan kerangka per nama halaman: `resources/js/layouts/resolve-layout.ts` (§3.1).

## 2. Kerangka aplikasi (desktop ≥1024px)

```
┌───────────────────────────────────────────────────────────────────────┐
│ Klinik Gigi Dr. Edrizal     (latar bg-app)          (🔔•) (◯ Nama ▾)  │  top bar 64px
│ ┌──────────┐ ┌───────────────────────────────────────────────────────┐│
│ │ (◧)      │ │ lembar konten putih, radius 28, tanpa border, bayangan││
│ │ ◯ Dashb. │ │  breadcrumb (kedalaman ≥ 2)                           ││
│ │ ◯ Jadwal▸│ │  header halaman (h1, meta, angka penting, 1 aksi)     ││
│ │   ◯ Sesi │ │  tab pil (bila ada)                                   ││
│ │ ◯ Lapor. │ │  isi                                                  ││
│ │ sidebar  │ │                                                       ││
│ │ 248px    │ │                                                       ││
│ └──────────┘ └───────────────────────────────────────────────────────┘│
└───────────────────────────────────────────────────────────────────────┘
```

Tidak ada tombol di bawah sidebar: "Pengaturan akun" dan "Keluar" hanya ada di menu avatar (§2.2) [D-262].

### 2.1 Sidebar [D-16, D-252, D-262]

**Ukuran dan tampilan**

- Lebar **248px** saat terbuka, **72px** saat diciutkan (rail ikon, seperti PNG P2) [D-46]. Nilai: `ui/sidebar.tsx` (`SIDEBAR_WIDTH` = 62 × spasi, `SIDEBAR_WIDTH_ICON` = 18 × spasi).
- Letak: tetap di bawah top bar (`top-16` = 64px) sampai dasar jendela. Daftar menu menggulir di dalam sidebar bila lebih panjang dari layar; di rail scrollbar disembunyikan.
- Tombol ciutkan ada di kepala sidebar, di atas grup menu (hanya ≥1024px): tombol kaca bulat 44px (`--glass`, `--shadow-glass`), ikon 20px, `aria-label` + tooltip "Ciutkan menu" saat terbuka dan "Lebarkan menu" saat diciutkan [D-46]. Pintasan Ctrl/Cmd + B.
- Status buka/ciut disimpan per perangkat (cookie `sidebar_state`; hasil VERIFIKASI §2.4).
- Latar transparan (`--sidebar` = `transparent`) di atas `bg-app`, **tanpa** garis pemisah. Sidebar tidak boleh gelap atau berwarna [TASTE §3.2].

**Item menu** (`ui/sidebar.tsx`, `sidebarMenuButtonVariants`)

| Properti | Nilai |
|---|---|
| Bentuk | pil `rounded-full`, selebar kolom, border 1px transparan |
| Tinggi | 44px di <1024px (sheet), 40px di ≥1024px |
| Ikon | 18px (`size-4.5`), goresan 2.25, warna `--foreground`, di atas lingkaran kaca `--glass` (36px di <1024px, 32px di ≥1024px) |
| Label | 14px/500; label yang tidak muat terpotong "…" (nama lengkap di `aria-label` dan tooltip) |
| Aktif | latar `--card` + `--shadow-soft`, label 600 `--foreground`, lingkaran kaca transparan, tanpa border terlihat |
| Hover | latar `--sidebar-hover` (putih 55%) |
| Rail (diciutkan) | lingkaran 44px, ikon di tengah, label disembunyikan; tooltip nama di sisi kanan (hanya saat diciutkan di ≥1024px; tidak di sheet) dan `aria-label` wajib |
| Fokus | cincin `--ring` 2px, offset 2px [D-114] |

Item yang tidak diizinkan untuk peran/izin pengguna **tidak ditampilkan** (tetap dicek di server [PRD §4.4 butir 6]). Syarat tampil hanya mengatur visibilitas menu.

**Grup dan judul grup**

- Urutan grup [D-112]: **Hari ini → Pasien → Praktik → Dokter → Administrasi**. Grup tanpa item untuk peran/izin pengguna tidak dirender (`nav-groups.ts`, `useNavGroups`).
- Judul grup: 12px/500 `--muted-foreground`, huruf biasa (bukan kapital), tinggi 32px; hilang saat rail diciutkan.
- Judul **hanya tampil bila grup punya ≥ 2 item tingkat atas** (anak tidak dihitung). Grup berisi satu item tingkat atas tanpa judul, dan daftarnya tetap diberi `aria-label` nama grup agar pembaca layar tahu konteksnya [D-262]. Dikunci `app-sidebar-nested.test.tsx` ("judul grup").

**Menu bersarang (induk ▸ anak) [D-259, D-262]**

| Aturan | Perilaku |
|---|---|
| Induk | Tautan ke halamannya sendiri **dan** tombol chevron di kanan (lingkaran 32px, `aria-expanded`, `aria-label` "Buka submenu <nama>" / "Tutup submenu <nama>", `data-test="<testId>-toggle"`). Klik tautan membuka halaman induk dan anaknya; klik chevron membuka/menutup tanpa pindah halaman |
| Anak | Dirender **hanya saat induk terbuka**, di bawah induk dengan garis kiri 1px `--sidebar-border`, indentasi 16px. Bentuk sama dengan item tingkat atas (pil, 44px/40px, label 14px/500), ikon 16px; aktif = `--card` + `--shadow-soft` + label 600 |
| Terbuka | Awalnya terbuka bila induk atau salah satu anaknya sedang aktif; pengguna dapat membuka/menutup sendiri. Status buka/tutup adalah state komponen (tidak disimpan ke cookie) |
| Aktif | Hanya **satu** item `data-active="true"`: saat anak aktif, induknya terbuka tetapi tidak aktif |
| Izin | Izin induk dan anak dievaluasi terpisah. Induk tampil bila halamannya boleh **atau** minimal satu anaknya boleh. Bila halaman induk tidak boleh tetapi ada anak yang boleh, induk menjadi tombol pembuka tanpa tautan (`type="button"`, `aria-expanded`). Tanpa anak yang boleh, induk menjadi item biasa |
| Rail diciutkan | Anak, chevron, dan badge disembunyikan; induk tetap satu lingkaran 44px dengan tooltip |
| Sheet (<1024px) | Isinya sama dengan sidebar terbuka. Memilih tautan (induk atau anak) menutup sheet; chevron tidak menutup |
| Tanpa tab | Anak adalah tujuan di menu; halaman tidak diberi tab baru [D-259] |

Dikunci `app-sidebar-nested.test.tsx` (pohon, buka-tutup, aktif, izin) dan `tests/Browser/NestedMenuTest.php`.

**Badge hitungan** (antrean pekerjaan): angka di kanan label, badge bulat latar `--muted`, teks `--neutral-foreground` 12px/500 `tabular-nums`, tinggi 20px — **netral, bukan merah**. Tidak tampil bila 0 dan tidak tampil saat rail diciutkan. Link berbadge mendapat `aria-label` "<nama>, N menunggu" dan ruang kanan agar label tidak tertimpa. Sumber angka: shared prop dari `HandleInertiaRequests`.

| Item | Angka | Prop | Syarat badge |
|---|---|---|---|
| Persetujuan | `pending_approval` dalam scope | `pendingApprovalsCount` [D-122] | selalu untuk yang melihat item |
| Permintaan perubahan | `pending` dokter | `pendingMedicalChangeRequestsCount` [D-177] | hanya jalur dokter (asisten tanpa badge) |
| Delegasi | permintaan delegasi `pending` dokter [D-32] | `pendingDelegationRequestsCount` [D-174] | hanya dokter (Asisten ▸ Delegasi); Delegasi milik asisten tanpa badge |

**Badge gabungan [D-262]:** saat induk **tertutup**, badge induk = jumlah badge anaknya ("Pasien" dari Permintaan perubahan, "Asisten" dari Delegasi; `data-test="<testId-induk>-badge"`, `aria-label` "<induk>, N menunggu"); saat induk **terbuka**, induk tanpa badge dan badge tampil di anak (`data-test="<testId-anak>-badge"`). Penjumlahan dilakukan di frontend; backend tidak berubah.

**`data-test`:** nilai di tabel katalog di bawah; toggle induk `<testId-induk>-toggle`; badge `<testId>-badge`.

**Pohon menu per peran [D-262]** — item tingkat atas; ▸ = anak:

| Peran | Item tingkat atas | Tingkat atas | Dengan anak | Judul grup yang tampil |
|---|---|---|---|---|
| Pasien | Beranda, Daftar, Keluarga, Riwayat ▸ Kontrol | 4 | 5 | Pasien |
| Asisten | Dashboard, Persetujuan, Antrean, Daftar walk-in, Pasien ▸ Permintaan perubahan, Jadwal ▸ Sesi, Laporan, Delegasi, Audit log | 9 | 11 | Hari ini, Praktik |
| Dokter [tanpa Daftar walk-in, D-266] | Dashboard, Persetujuan, Antrean, Pasien ▸ Permintaan perubahan, Jadwal ▸ Sesi, Laporan, Asisten ▸ Delegasi, Audit log | 8 | 11 | Hari ini, Praktik |
| Admin cabang | Dashboard, Persetujuan, Antrean, Daftar walk-in, Pasien, Jadwal ▸ Sesi, Laporan, Pengguna, Cabang ▸ Dokter, Audit log | 10 | 12 | Hari ini, Praktik, Administrasi |
| Superadmin | Dashboard, Laporan, Pengguna, Cabang ▸ Dokter, Pengaturan sistem ▸ (Kondisi gigi, Teks persetujuan, WhatsApp), Audit log | 6 | 10 | Administrasi |
| Admin tanpa cabang, akun tanpa role | Dashboard (menuju `/dashboard`, halaman keterangan akun) [D-244 butir 3, D-247] | 1 | 1 | tanpa judul |
| Asisten saat onboarding | hanya "Onboarding" | 1 | 1 | tanpa judul |

Admin cabang = role `admin` + paket izin D-242 butir 2 dan D-244 butir 2; tanpa menu klinis, tanpa Pengaturan sistem, Kondisi gigi, Teks persetujuan, WhatsApp, dan tanpa Asisten/Delegasi [D-242 butir 3–4]. Dokter dan asisten memegang `audit-log.view` (lingkup praktik), sehingga "Audit log" tampil bagi mereka sebagai item terakhir [D-250 butir 3]. Superadmin tidak punya menu kerja harian (Persetujuan, Antrean, dst.). Akun ganda mendapat satu item per jalur: dokter + asisten satu "Permintaan perubahan" dan satu "Delegasi" (jalur dokter); pasien + petugas satu grup "Pasien" berurutan item pasien-akun lalu "Pasien" petugas [D-133]. Daftar persis (tertutup dan terbuka) dikunci `app-sidebar-nested.test.tsx`. Jadwal publik `/jadwal` tidak masuk menu pasien login (pasien ke jadwal lewat "Daftar").

**Katalog item** (definisi: `nav-items.ts`; syarat dan susunan: `nav-groups.ts`). "Harian" = role doctor, assistant, atau admin.

| Grup | Item → halaman | Ikon | `data-test` | Tampil bila |
|---|---|---|---|---|
| Hari ini | Dashboard → `staff/dashboard` (`/staff/dashboard`); selain itu `/dashboard` | `LayoutGrid` | `nav-dashboard` | menuju `staff/dashboard` bila punya `appointments.manage`; pasien tanpa `appointments.manage` tidak melihatnya [D-124, D-137] |
| | Persetujuan → `staff/approvals/index` | `ListChecks` | `nav-approvals` | harian + `appointments.manage`; badge [D-122] |
| | Antrean → `staff/queue/show` (sesi yang berjalan/akan berjalan hari ini; sesi dipilih di header bila lebih dari satu) | `ListOrdered` | `nav-queue` | harian + `queue.manage` [D-148, D-149] |
| | Daftar walk-in → `staff/walk-in/create` | `UserPlus` | `nav-walk-in` | harian + `can_walk_in` (prop server `auth.user.can_walk_in`: `appointments.manage` + `patients.manage`, bukan dokter murni; dokter tidak melihatnya; Superadmin tetap tanpa menu karena bukan peran harian) [D-128, D-129, D-266] |
| Pasien | Beranda → `patient/dashboard` (`/dashboard`) | `House` | `nav-patient-home` | role patient + `appointments.book-own`, tanpa `appointments.manage` [D-73, D-137] |
| | Daftar → `patient/booking/create` | `CalendarPlus` | `nav-booking` | role patient + `appointments.book-own` [D-118] |
| | Keluarga → `patient/family-members/index` | `UsersRound` | `nav-family-members` | idem |
| | Riwayat → `patient/visits/index` (aktif juga di `/visits/…`) | `History` | `nav-patient-visits` | idem [D-192] |
| | ▸ Kontrol → `patient/follow-ups/index` | `CalendarClock` | `nav-patient-follow-ups` | idem [D-190] |
| | Pasien → `staff/patients/index` | `Users` | `nav-patients` | harian + `patients.manage` [D-133] |
| | ▸ Permintaan perubahan → `staff/change-requests/index` | `FilePenLine` | `nav-change-requests` | dokter + `medical-records.view` + `.edit` (badge), atau asisten + `medical-records.view` + `.request-change` (tanpa badge) [D-176, D-177] |
| Praktik | Jadwal → `staff/schedules/index` | `CalendarClock` | `nav-practice-schedules` | harian + `schedules.manage` [D-91] |
| | ▸ Sesi → `staff/sessions/index` | `CalendarCheck2` | `nav-practice-sessions` | sama dengan Jadwal [D-102] |
| | Laporan → `staff/reports/index` | `ChartColumn` | `nav-practice-reports` | `reports.view` saja, tanpa syarat role [D-209, D-210] |
| Dokter | Asisten → `staff/assistants/index` | `UserRoundCheck` | `nav-doctor-assistants` | dokter + `assistants.manage` [D-84] |
| | ▸ Delegasi → `staff/delegations/index` | `KeyRound` | `nav-doctor-delegations` | dokter (jalur Asisten ▸ Delegasi, badge); asisten + `medical-records.request-change` melihat Delegasi sebagai item tingkat atas tanpa induk dan tanpa badge [D-171, D-173, D-174] |
| Administrasi | Pengguna → `admin/users` | `UserCog` | `nav-admin-users` | `users.manage` [D-81] |
| | Cabang → `admin/branches` | `Building2` | `nav-admin-branches` | `branches.manage` [D-77] |
| | ▸ Dokter → `admin/doctors` | `Stethoscope` | `nav-admin-doctors` | `branches.manage` [D-79] |
| | Pengaturan sistem → `admin/settings` | `SlidersHorizontal` | `nav-admin-settings` | `settings.manage` [D-109] |
| | ▸ Kondisi gigi → `admin/tooth-conditions` | `Smile` (lucide tidak punya ikon gigi) | `nav-admin-tooth-conditions` | `settings.manage` [D-215] |
| | ▸ Teks persetujuan → `admin/consent-texts` (aktif juga di `/admin/consent-texts/{id}`) | `ScrollText` | `nav-admin-consent-texts` | `consent-texts.manage` [D-217] |
| | ▸ WhatsApp → `admin/whatsapp` | `MessageCircle` | `nav-admin-whatsapp` | `whatsapp.manage` [D-203] |
| | Audit log → `admin/audit-log` | `FileClock` | `nav-admin-audit-log` | `audit-log.view`, tanpa syarat role [D-219, D-250] |
| (tanpa judul) | Onboarding → `staff/onboarding/index` (mengalihkan ke `staff/onboarding/show` bila ada penugasan menunggu), didefinisikan di `app-sidebar.tsx` (`OnboardingNav`), bukan di `nav-items.ts` | `ClipboardCheck` | `nav-onboarding` | hanya selama halaman `staff/onboarding/show`; selalu aktif |

Item Administrasi dan Laporan hanya memeriksa izin pada `auth.user.permissions`. Server tetap memeriksa Policy/Gate masing-masing.

**Kerangka onboarding [D-94 A1, D-262]:** selama assignment `pending_configuration` sidebar hanya berisi "Onboarding" (tanpa judul grup). "Keluar" lewat menu avatar; "Pengaturan akun" disembunyikan di sana [D-94 A3] (§2.2).

`staff/onboarding/show` **tidak** ada di menu selain kerangka onboarding: pengguna diarahkan ke sana otomatis [PRD §11.2]. `staff/appointments/show` **tidak** ada di menu: dibuka dari baris antrean dan persetujuan [D-28].

**Jarak klik** (catatan jalur H §4): anak menu = 2 klik di desktop (1 bila induk sudah terbuka) dan 3 klik di ponsel petugas (Buka menu → induk/chevron → anak). Delegasi asisten dan item tingkat atas lain tetap 1 klik di desktop. Pengaturan akun dan Keluar = 2 klik lewat avatar.

### 2.2 Top bar [D-46, D-252]

- Tinggi 64px, latar `bg-app` (gradien latar, §8 `02`), tanpa garis; menempel di atas saat halaman bergulir (`sticky`). Padding samping 20px.
- Kiri: nama klinik berupa **teks saja**, tanpa logo gambar [D-46], **satu baris** (18px/700) dari shared prop `name` (= `APP_NAME`, bawaan "Klinik Gigi Dr. Edrizal") [D-278 butir 3; dulu dua baris "Poli Gigi" dan "Klinik Dr. Edrizal Anis"]. Bukan tautan.
- Kanan, jarak 12px antarelemen:
  1. **Lonceng notifikasi** [D-19]:
     - tombol ikon bulat **kaca** 44px di semua lebar (`--glass`, `--glass-border`, `--shadow-glass`), ikon `Bell` 20px;
     - bila ada yang belum dibaca, tampil titik 10px `--danger-solid` bercincin 2px `--glass-border` + angka di `aria-label` ("Notifikasi, 3 belum dibaca");
     - jumlah diambil dari `/polling/notifications/unread-count` tiap 10 dtk;
     - klik membuka **panel daftar notifikasi langsung di bawah lonceng** — tidak pindah halaman, untuk semua role. Spesifikasi panel: `04-components.md` §8.3.
  2. **Menu avatar**: *pill* putih (`--card`, `--shadow-soft`, bulat) berisi avatar inisial + nama + chevron; tinggi 44px (avatar 36px) di <1024px dan 48px (avatar 40px) di ≥1024px. Nama 14px/700, maks 192px lalu terpotong. Di <1024px nama hanya untuk pembaca layar dan chevron tidak ada.
- **Isi menu avatar** (`user-menu-content.tsx`): avatar + nama; "Pengaturan akun" (→ `settings/profile`); "Keluar" (`data-test="logout-button"`). Menu ini satu-satunya jalan ke "Pengaturan akun" dan "Keluar", karena tombol bawah sidebar tidak ada [D-262]; satu-satunya jalan lain adalah item "Akun" di bottom nav pasien (§3). Isi menurut kerangka:

  | Kerangka | Isi menu |
  |---|---|
  | Aplikasi (petugas, Admin, Superadmin, pasien ≥1024px) | nama, Pengaturan akun, Keluar |
  | Pasien ponsel (`PatientTopBar`) | nama, Keluar — "Akun" sudah ada di bottom nav [D-264] |
  | Onboarding asisten | nama, Keluar [D-94 A3] |
- Tombol "pesan/chat" di PNG **tidak** dipakai (tidak ada fitur chat).

### 2.3 Lembar konten [D-252, D-257]

- Satu lembar putih (`--card`, `data-test="content-sheet"`), **tanpa border**, bayangan `--shadow-sheet`. Radius: `--radius-sheet` 28px di ≥768px, `rounded-3xl` 24px di <768px (`02` §7.3).
- Gutter lembar ke tepi jendela dan padding lembar mengikuti `02` §7.1: kanan dan bawah 20px, kiri 4px dari sidebar (≥1024px); 16px (768–1023px); 8px (<768px). Padding dalam 32 / 24 / 16px. Jarak antarseksi di dalam lembar 32px (≥768px) atau 24px (<768px).
- Lembar langsung di bawah top bar (tanpa gutter atas) dan **ikut bergulir** bersama halaman; tidak ada scroll di dalam scroll, kecuali tabel lebar (§6). Halaman tidak pernah bergulir horizontal (`overflow-x-clip`).
- Lebar isi: tabel dan daftar memakai lebar penuh lembar. Teks panjang dibatasi `max-w-prose`. `[VERIFIKASI]` Batas lebar form (aturan lama "maks 720px") tidak ditemukan di kode; tiap halaman form memakai pembatasnya sendiri (mis. `settings/layout.tsx`: `max-w-xl`).

### 2.4 Hasil VERIFIKASI (MT-T0.9-06, 7 Nov 2026; diperbarui T12.8c)

- **Nama layout kit:** file `resources/js/layouts/app/app-sidebar-layout.tsx`, default export `AppSidebarLayout`. Dipasang lewat `layouts/app-layout.tsx` dan dipilih oleh `resources/js/layouts/resolve-layout.ts` (dipakai `resources/js/app.tsx`): `auth/*` → `AuthLayout`, `patient/*` → `PatientLayout`, `public/*` → `PublicLayout`, `settings/*` → kerangka pasien atau aplikasi + `SettingsLayout` (§3.1), halaman lain → `AppLayout`. Komponen kerangka: `app-shell` (SidebarProvider), `app-top-bar` (top bar), `app-sidebar` + `nav-main` + `nav-groups` + `nav-items` (sidebar), `app-content` (SidebarInset).
- **Cookie sidebar shadcn:** `components/ui/sidebar.tsx` menulis cookie `sidebar_state` (`true`/`false`, `path=/`, umur 7 hari) setiap kali sidebar desktop dibuka/diciutkan. `HandleInertiaRequests` mengirim prop `sidebarOpen` dari cookie itu, dan `bootstrap/app.php` mengecualikannya dari enkripsi cookie. Jadi status bertahan setelah halaman dimuat ulang (dibuktikan `AppShellTest`). Pintasan keyboard bawaan: Ctrl/Cmd + B.
- **Sheet ponsel/tablet:** saat `useIsMobile()` benar, sidebar shadcn dirender sebagai `Sheet` (Radix Dialog) dari kiri dengan state `openMobile`; dibuka lewat `SidebarTrigger`. Batas `useIsMobile` bawaan kit 768px; diubah ke **1024px** (`MOBILE_BREAKPOINT` di `resources/js/hooks/use-mobile.tsx`) sesuai §4 [D-46].
- **Perilaku sheet:** Radix melewati tautan saat memilih fokus awal, jadi fokus awal dipindah ke item menu pertama (`[data-sidebar="menu-button"]`). Sheet tidak memakai `Dialog.Trigger`, sehingga fokus dikembalikan manual ke elemen yang fokus saat sheet dibuka (tombol "Buka menu"). Tooltip item menu hanya dipasang saat sidebar diciutkan, karena tooltip tersembunyi menangkap Esc pertama (sheet butuh dua kali Esc).

## 3. Kerangka pasien ponsel (<1024px) [DL-49]

```
┌─────────────────────────────┐
│ Beranda              🔔• ◯  │  top bar 56px: nama halaman (h1)
│  ┌───────────────────────┐  │
│  │ isi halaman (lembar   │  │  lembar putih, jarak 8px dari tepi layar,
│  │ putih, padding 16)    │  │  radius 24px
│  └───────────────────────┘  │
│─────────────────────────────│
│ Beranda Daftar Keluarga     │  bottom nav 56px + safe-area
│         Riwayat Akun        │
└─────────────────────────────┘
```

**Bottom nav**: 5 tujuan, ikon 20px + label 12px/500 (`layouts/patient/patient-bottom-nav.tsx`).

| Label | Halaman | Ikon |
|---|---|---|
| Beranda | `patient/dashboard` (`/dashboard`) | `House` |
| Daftar | `patient/booking/create` | `CalendarPlus` |
| Keluarga | `patient/family-members/index` | `UsersRound` |
| Riwayat | `patient/visits/index` (aktif juga di `/visits/…` dan `/follow-ups`) | `History` |
| Akun | `settings/profile` | `CircleUserRound` |

- Bar menempel di bawah layar (`fixed`), latar `--card` 90% + `backdrop-blur-xl`, garis atas 1px `--border`; tinggi 56px di atas `env(safe-area-inset-bottom)` [D-47]. Lima tujuan tetap lima [D-262]; "Kontrol" tidak ada di bottom nav.
- Item tidak aktif: ikon dan label `--muted-foreground` [D-47].
- Item aktif: ikon dan label `--primary` + penanda 2px `--primary` selebar ikon (20px) di atas ikon (`data-test="bottom-nav-active-marker"`); `aria-current="page"` [D-47]. "Akun" aktif hanya di `/settings/profile`; halaman Keamanan (`/settings/security`) tidak menandai item mana pun `[TERBUKA]`.
- Target sentuh tiap item ≥ 56×48px.
- Fokus keyboard: cincin `--ring` 2px [D-47].
- Isi halaman diberi ruang bawah 64px + safe-area (bar 56px + jarak lembar 8px) agar tidak tertutup.
- Bar aksi `patient/appointments/show` di <768px menempel tepat di atas bottom nav (`sticky`, 56px + safe-area dari dasar), latar `--card` dengan garis atas 1px `--border`, dan selebar **lembar** (`-mx-4` menyeberangi padding lembar 16px), bukan selebar layar; di ≥768px bar menyatu dengan isi tanpa garis (`static`) [D-257].

**Akses ke halaman lain:**

- "Kontrol" (`patient/follow-ups/index`) dicapai dari tab di halaman Riwayat (`Kunjungan | Kontrol`) dan dari kartu "Kontrol berikutnya" di Beranda. Di ≥1024px juga lewat sidebar: Riwayat ▸ Kontrol [D-190, D-192, D-262].
- Notifikasi dibuka dari lonceng di top bar sebagai panel di tempat (`04-components.md` §8.3).

**Top bar ponsel** (`layouts/patient/patient-top-bar.tsx`) 56px berlatar `bg-app`, padding samping 16px, memuat **h1 nama halaman** 20px/600 (judul breadcrumb terakhir [D-46]) + lonceng (kaca 44px) + avatar (tombol bulat 44px, `--card`, `--shadow-soft`; membuka menu akun: **hanya nama dan "Keluar"** [D-264]). **Tanpa merek/logo** [D-47]. Halaman detail menampilkan tombol kembali (chevron, 44×44px) di kiri h1. Lembar konten ponsel: `main` `px-2` (8px; `md:px-4` = 16px), lembar `rounded-3xl` (24px; `md:rounded-sheet` = 28px), padding 16px (`md:` 24px), tanpa border, `--shadow-sheet` (§2.3).

Pada layar ≥1024px pasien memakai kerangka aplikasi §2 dengan sidebar grup "Pasien".

### 3.1 Implementasi [D-47, D-71, D-260, D-264]

- `resources/js/layouts/resolve-layout.ts` (dipakai `app.tsx`) memilih kerangka dari nama halaman Inertia (§1). Semua halaman `patient/*` memakai `PatientLayout` [D-71].
- **`settings/*` [D-260, D-264]:** memakai `PatientLayout` + `SettingsLayout` bila `auth.user.roles` memuat `patient` **dan tidak memuat** role petugas (doctor, assistant, admin, superadmin); selainnya `AppLayout` + `SettingsLayout`. Akibatnya bottom nav tetap tampil setelah pasien mengetuk "Akun", sedangkan petugas yang juga pasien tidak kehilangan sidebar di ponsel. Tanpa pengguna login, `settings/*` jatuh ke kerangka aplikasi. Dikunci `layouts/resolve-layout.test.tsx` dan `tests/Browser/NestedMenuTest.php` (D-260, D-264). `SettingsLayout` memberi tautan Profil dan Keamanan.
- `PatientLayout` (`layouts/patient-layout.tsx`): `PatientMobileLayout` saat `useIsMobile()` benar (<1024px), selain itu `AppSidebarLayout` (§2). Komponen: `patient-top-bar.tsx`, `patient-bottom-nav.tsx`, `patient-mobile-layout.tsx`.
- **Menu avatar pasien ponsel [D-264]:** `PatientTopBar` memanggil `UserMenuContent` dengan `showSettings={false}`; `UserMenuContent` bawaannya menampilkan "Pengaturan akun" (§2.2). Dikunci `patient-top-bar.test.tsx`, `user-menu-content.test.tsx`.
- **Sidebar pasien (≥1024px)** [D-73, D-262]: grup "Pasien" tampil bila role `patient` **dan** izin `appointments.book-own`: Beranda (hanya tanpa `appointments.manage`, D-137), Daftar, Keluarga, Riwayat ▸ Kontrol. Syarat per item: katalog §2.1.
- **Tombol Kembali [D-139]:** `PatientTopBar` menerima prop opsional `backHref` (diteruskan `AppLayoutProps.backHref` → `PatientLayout` → `PatientMobileLayout`); bila ada, tampil tautan ikon `ChevronLeft` (`aria-label="Kembali"`, 44×44px, `data-test="patient-top-bar-back"`, cincin fokus D-114) di kiri h1. Diisi oleh `patient/appointments/show` (ke Beranda), `patient/visits/show` (ke Riwayat), dan `patient/booking/create` saat ubah jadwal (ke detail pendaftaran lama).
- **Judul ponsel detail pendaftaran [Keputusan USER 11 Nov 2026, D-144]:** di `patient/appointments/show` judul top bar (<1024px) cukup **"Pendaftaran"**; **nomor BK lengkap** tampil di badan halaman tepat di bawah judul sebagai paragraf (bukan heading, `data-test="appointment-reference"`, tanpa dipotong, hanya <1024px); ≥1024px h1 "Pendaftaran BK-…" di badan halaman. Sama dengan `staff/appointments/show` [D-142]. `<title>` halaman tetap "Pendaftaran BK-…".
- **Riwayat dan Kontrol [D-192]:** "Riwayat" aktif di `/visits`, `/visits/*`, dan `/follow-ups` pada bottom nav; di sidebar Riwayat aktif di `/visits/{id}` (field `NavItem.activePrefixes`) dan Kontrol aktif di `/follow-ups`. Tab tautan `Kunjungan | Kontrol` ada di `patient/visits/index` dan `patient/follow-ups/index`.
- Asersi browser bottom nav (`tests/Browser/PatientShellTest.php`): tampil di 390/768px, hilang di 1440px, tinggi bar 56px, item ≥ 56×48px, aturan CSS `env(safe-area-inset-bottom)` + ruang bawah isi, item aktif `aria-current="page"`, urutan lima tujuan. Bar aksi selebar lembar: `tests/Browser/PatientAppointmentShowTest.php` [D-257].
- Struktur diuji Vitest (`layouts/patient-layout.test.tsx`, `layouts/patient/patient-bottom-nav.test.tsx`, `layouts/patient/patient-top-bar.test.tsx`).

## 4. Petugas/Admin di ponsel dan tablet (<1024px)

- Sidebar menjadi **sheet dari kiri** selebar 248px [D-46], latar `bg-app` dengan bayangan `--shadow-float`, dibuka tombol menu (kaca bulat 44px, ikon tiga garis, `aria-label` + tooltip "Buka menu") di top bar. Judul sheet tersembunyi untuk pembaca layar: "Menu" [D-46]. Isi sheet = sidebar terbuka (§2.1), item 44px. Perilaku ini bawaan sidebar shadcn kit (hasil VERIFIKASI §2.4).
- Top bar 56px (padding samping 12px): tombol menu, h1 nama halaman (20px/600 = judul breadcrumb terakhir yang dikirim halaman ke layout [D-46]), lonceng, avatar (nama hanya untuk pembaca layar, tanpa chevron). Tanpa teks merek.
- Ponsel bukan perangkat utama petugas, tetapi **semua halaman tetap bisa dipakai** di 390px:
  - tidak ada scroll horizontal halaman;
  - tabel menjadi daftar (§6);
  - odontogram minimal dapat dibaca di ponsel [PRD ODONTO-08].
- Halaman `settings/*` akun petugas memakai kerangka ini (sidebar sheet, tanpa bottom nav) [D-260, D-264].

## 5. Pola header halaman (PNG P6–P8)

```
Beranda › Pasien › Siti Aminah                         (breadcrumb, 12px abu)
[▢] Siti Aminah  [RM-2026-00012]                      Kunjungan terakhir
    ⌖ Cabang Utama · 34 th · Perempuan                12 Okt 2026
                                                       [ Buat kunjungan ]
```

Isi header, dari atas:

1. **Breadcrumb** (`components/breadcrumbs.tsx`, `ui/breadcrumb`): hanya pada halaman yang kedalamannya ≥ 2 (detail), di dalam lembar konten kerangka aplikasi. 12px/500 `--muted-foreground`; pemisah chevron 12px `--placeholder`; item terakhir `--foreground` 600 dan tidak berupa link. Kerangka pasien ponsel tidak menampilkan breadcrumb: h1 top bar mengambil judul terakhir (§3).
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
- **Data Table (delapan daftar asal [D-265], kini semua tabel daftar [D-285]):** hanya Persetujuan dan Antrean yang punya kotak pilih [D-271 (4)]; di keduanya kotak pilih baris berada di **kolom kanan tambahan** (area sentuh 44px, `max-md:-col-start-2`, menempati dua baris kartu) sehingga penempatan `col-start-1`/`col-start-2` milik halaman tidak bergeser; judul kolom disembunyikan dan urut kolom lewat `Select` "Urutkan menurut" di atas daftar (`04` §7.1a). Halaman dengan grid sendiri dan kotak pilih menambah satu kolom `auto` (antrean: tiga baris per pendaftaran, `04` §7.3); halaman tanpa kotak pilih memakai grid bawaan dua kolom, audit log tiga kolom `grid-cols-[auto_minmax(0,1fr)_auto]`.
- **Dua tabel berdampingan [D-330]:** di `staff/assistants` (≥768px) bentuk daftar dua baris atau tabel mengikuti **lebar kolom**, bukan lebar layar: opsi `layout="container"` di Data Table (`04` §7.1a); kolom <560px = daftar dua baris dengan "Urutkan menurut" di kiri dan "Baris per halaman" di kanan [D-331 (11)], kolom ≥560px = tabel ("Baris per halaman" di kiri). Tabel lain tetap mengikuti layar 768px. **[D-332]** `staff/delegations` (dokter dan asisten) memakai pola yang sama untuk Delegasi (kiri) dan Permintaan (kanan); segmen ponsel `?tab=permintaan`. Item menu Delegasi dokter berhref `?tab=permintaan` hanya bila ada permintaan menunggu (badge > 0), polos bila tidak; penanda aktif membandingkan path saja.
- Tabel yang harus tetap tabel (laporan) bergulir horizontal **di dalam bingkainya sendiri**, kolom pertama menempel. Bingkai gulir ada di `ui/table` (`div[data-slot="table-frame"]`, `overflow-x-auto`) [D-273]; `reports/report-table` tidak memasang pembungkus `overflow-x-auto` kedua [D-210 a, `04-components.md` §7.1]. Halaman tidak pernah bergulir horizontal.

## 7. Tab

Pola tab (PNG P9):

- Satu baris tab berikon 16px di bawah header.
- Pita tab: `bg-tab-strip` + `rounded-tab-strip` (22px), daftar `gap-1 p-1.5` (`02` §7.3, §8; `04-components.md` §1).
- Item: *pill* `rounded-full`, 14px/500, tinggi 44px di <768px dan 40px di ≥768px.
- Tab aktif: `bg-tab-active` berteks putih + `--shadow-tab`.
- Tab lain: teks `--muted-foreground`, hover `--card`.
- Di ponsel baris tab **bergulir horizontal di dalam barisnya sendiri**.
- `[TERBUKA]` Penerapan belum seragam: `staff/visits/show` (di bawah 1024px) dan `staff/patients/show` (di bawah 1280px [D-343]) memakai pita dan tinggi 44/40px. `change-request-status-tabs`, dan `staff/schedules` memakai tinggi 40px tanpa pita (aktif tanpa `--shadow-tab`, hover `--accent`); `patient-history-tabs` 44/40px tanpa pita. Keputusan satu komponen belum ada (catatan jalur I butir [TERBUKA] 2). `patient-tabs` memakai menu tegak mulai 1280px [D-340, D-343, §7a].

### 7a. `staff/patients/show` dua kolom: panel profil + menu tegak [D-340]

- **≥1280px (`xl`) [D-343, mengubah D-340 butir (1); dulu 1024px]:** dua kolom berdampingan, atas sejajar. Kiri = **panel profil** (satu `Card`, lebar 320px (`xl:w-80`)); kanan = isi bagian yang dipilih (`data-test="patient-content"`, `min-w-0 flex-1`). Wadah flex memakai `gap-3 md:gap-4`. Batas dipindah ke 1280px karena pada 1024px kolom isi hanya ±384px (panel 288px + sidebar 248px) sehingga tabel Kunjungan terpotong 81px di bingkainya dan "Lihat kunjungan" tertutup (temuan W4 W-1, §6).
- **<1280px (termasuk 1024–1279px) [D-343]:** satu kolom. Panel di atas isi, selebar kolom yang sama; menu bagian menjadi **satu baris yang bergulir horizontal di dalam barisnya sendiri** (sama seperti pola tab di atas), tanpa menambah scroll halaman. Saat halaman dibuka di bagian selain Ringkasan, pita digulir lewat `scrollLeft` pitanya (bukan `scrollIntoView`, yang bisa ikut menggulir halaman; tanpa animasi) sehingga pil `aria-current="page"` terlihat penuh di tengah pita [D-344 butir 3]; mulai 1280px tidak ada efek.
- **Isi panel, berurutan (urutan DOM = urutan visual, tanpa `order-*`):** (1) avatar inisial 56px (`size-14`) (hiasan, `aria-hidden`), nama (h1, hanya ≥1024px; <1024px h1 ada di top bar [D-46]; tetap `lg:block` walau dua kolom baru mulai 1280px [D-343]), **[D-392 (S4)] di bawah 1024px nama lengkap juga tampil di kotak profil, di samping avatar, sebagai paragraf `<p>` (bukan heading) `text-xl font-semibold break-words lg:hidden`: boleh turun baris dan tidak terpotong; top bar tetap memuat nama seperti sebelumnya (D-46), jadi salinan di kotak profil `aria-hidden` agar pembaca layar tidak mendengar nama dua kali (nama yang sama sudah dibaca h1 top bar dan tidak ada informasi yang hilang); mulai 1024px paragraf tersembunyi dan h1 panel tampil seperti sebelumnya, layar lebar tidak berubah;** meta "umur · jenis kelamin" (bagian kosong dibuang; tanpa akun keluarga, yang pindah ke blok "Kontak & akun"), badge No. RM; **mulai 1280px avatar ditumpuk di atas nama** (`xl:flex-col`, seperti referensi) agar nama panjang tidak pecah di tengah kata; di bawah 1280px avatar di samping nama [D-344 butir 2]; (2) aksi: menu "Lainnya" lalu tombol utama "Daftarkan ke sesi" (satu tombol utama per panel; hanya bila `auth.user.can_walk_in`; "Lainnya" tetap di kiri untuk semua peran agar posisinya konsisten, tanpa `justify-end` bagi dokter [D-344 butir 4]); (3) **menu bagian** `Ringkasan | Kunjungan | Lampiran | Kontrol` (`<nav aria-label="Bagian pasien">`); (4) blok "Identitas" (NIK, Tanggal lahir, Jenis kelamin) lalu "Kontak & akun" (Nomor HP, Alamat, Akun keluarga): daftar label–nilai `dl`, **tidak bisa dilipat**, nilai kosong "—". Kedua blok berdampingan pada 768–1279px (`md:grid-cols-2 xl:grid-cols-1`) dan bertumpuk di lebar lainnya (<768px dan ≥1280px).
- **Garis seksi selebar kartu [D-344 butir 1]:** `Card` panel `gap-0 p-0` (termasuk `md:p-0`); tiap seksi — (a) profil + aksi, (b) menu bagian, (c) blok informasi — memegang padding sendiri `p-4 md:p-5`, dan seksi kedua dst memakai `border-t` sehingga garis menyentuh tepi dalam kartu (tiga seksi bergaris penuh di ≥1280px, mengikuti referensi). Garis seksi (b) hanya ada mulai 1280px (di bawahnya menu berupa pita pil tanpa garis tambahan). Saat blok informasi berdampingan (768–1279px) garis ada di **wadah grid**, bukan per blok, agar garis utuh; saat bertumpuk (<768px dan ≥1280px) blok "Kontak & akun" membawa `border-t` sendiri.
- **Menu tegak (≥1280px, `xl:flex-col`):** item setinggi 40px dengan `rounded-lg px-3 text-sm font-medium`, jarak `gap-3`, ikon dan chevron kanan `size-4`. Bagian aktif memakai `bg-primary-soft font-semibold text-foreground` dan `aria-current="page"`; bagian lain memakai `text-foreground hover:bg-accent`. Di bawah 1280px, DOM yang sama memakai pita tab pil `04` §1 tanpa chevron. Cincin fokus D-114. Tanpa hak klinis (`can_view_clinical` false; Admin, Superadmin) menu tidak dirender sama sekali dan `?tab=` klinis jatuh ke Ringkasan [D-242 butir 2].
- **Isi tab Kunjungan, Lampiran, Kontrol: urutan judul → cari → tabel [D-392 (S5); dulu di ponsel kolom cari berada di atas judul]:** kolom isi kanan memuat satu `<section>` per tab (`patient-visit-history`, `medical-file-list`, `staff-follow-up-list`) dengan urutan DOM = urutan tampilan di semua lebar: judul tab (h2 "Kunjungan", "Lampiran", "Jadwal kontrol") **paling atas**, lalu bar atas `DataTableToolbar` (di ponsel: kolom cari selebar layar, lalu "Urutkan menurut" dan "Baris per halaman"; mulai 768px: "Baris per halaman" kiri dan cari kanan dalam satu baris, D-331), lalu tabel dan baris bawah paginasi. Layar lebar (≥768px) **tidak berubah**. Hanya tiga tab profil ini yang diubah; halaman lain yang memakai `DataTableToolbar` (kolom cari di atas tabel) tidak berubah.
- **Tidak berubah:** URL `?tab=`, izin, data identitas, dialog/sheet (Ubah identitas, Pindahkan, Tautkan, Reset password), fokus kembali ke "Lainnya" setelah dialog tertutup.

Kapan tab dipakai vs halaman terpisah:

- **Tab** = beberapa sisi dari **satu objek** (detail pasien: Ringkasan | Kunjungan | Lampiran | Kontrol — odontogram dilihat di detail kunjungan [D-36]).
- **Halaman terpisah** = tujuan berbeda (menu).
- Tab tidak dipakai untuk menggantikan menu. Tujuan yang berkaitan dikelompokkan sebagai induk ▸ anak di sidebar (§2.1) [D-259].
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
| Onboarding asisten belum selesai | Kerangka aplikasi dengan sidebar hanya "Onboarding"; "Keluar" lewat menu avatar (hanya nama + "Keluar") [D-94, D-262] |
| Halaman 403/404/419/500/503 | Kerangka sesuai login; lembar rata tengah berisi kode status kecil, judul (h1), satu kalimat, dan satu tombol utama "Kembali ke Beranda" (ke `/`: tamu → login, pengguna login → beranda sesuai perannya lewat rute masuk yang ada). **Dibuat MT-T11.5-01 [OQ-35, D-239, D-245]** (halaman `errors/show`; teks di `design/07` §4). Kerangka aplikasi bila login, kerangka publik bila tamu. **Keterbatasan:** alamat yang tidak punya rute tidak melewati middleware `web`, sehingga pengguna login melihat kerangka publik (tombol tetap membawa ke beranda perannya; `Route::fallback` tidak dibuat, milik jalur M10). **419 ditambahkan D-251 butir 2 (MT-T11.10-02)** dengan teks "Halaman kedaluwarsa" (`design/07` §4). Status lain (405, 429, 401) masih halaman bawaan Laravel berbahasa Inggris |
