# Design 03 — Sidebar dan menu navigasi (bagian 2.1)

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana sidebar disusun (ukuran, item, grup, menu bersarang, badge), menu apa tampil untuk peran apa, dan komponen sidebar mana yang dipakai. |
| Sumber kebenaran | `resources/js/components/{app-sidebar,nav-main}.tsx`, `resources/js/components/{nav-groups,nav-items}.ts`, `resources/js/components/ui/sidebar.tsx`, `resources/js/hooks/use-mobile.tsx`, `app/Http/Middleware/HandleInertiaRequests.php`; penjaga `resources/js/components/app-sidebar-nested.test.tsx`, `tests/Browser/NestedMenuTest.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [03-layout-navigation.md](03-layout-navigation.md) (induk: §Istilah navigasi, kerangka, top bar, kerangka pasien) · [03-layout-navigation-tab.md](03-layout-navigation-tab.md) · [02-design-tokens.md](02-design-tokens.md) · [05-ux-writing.md](05-ux-writing.md) · [06-accessibility.md](06-accessibility.md) · [../domains/02-access-organization/spec.md](../domains/02-access-organization/spec.md) |

Berkas pecahan dari [03-layout-navigation.md](03-layout-navigation.md); nomor bagian (§2.1) tetap. Rujukan "§2.2", "§2.4", "§3" dan "§7" di bawah menunjuk berkas induk atau [03-layout-navigation-tab.md](03-layout-navigation-tab.md). Definisi istilah menu (menu bersarang, induk, anak, badge gabungan, rail, sheet menu) ada di [03-layout-navigation.md](03-layout-navigation.md) §Istilah navigasi.

## 2.1 Sidebar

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
| Admin cabang | Dashboard, Persetujuan, Antrean, Daftar walk-in, Pasien, Jadwal ▸ Sesi, Laporan, Pengguna, Cabang ▸ Dokter, Pengaturan sistem ▸ (Bank tindakan, WhatsApp), Audit log | 11 | 15 | Hari ini, Praktik, Administrasi |
| Superadmin | Dashboard, Pasien ▸ Permintaan perubahan, Laporan, Pengguna, Cabang ▸ Dokter, Pengaturan sistem ▸ (Kondisi gigi, Bank tindakan, Teks persetujuan, WhatsApp), Audit log | 7 | 13 | Administrasi |
| Admin tanpa cabang, akun tanpa role | Dashboard (menuju `/dashboard`, halaman keterangan akun) | 1 | 1 | tanpa judul |
| Asisten saat onboarding | hanya "Onboarding" | 1 | 1 | tanpa judul |

- Admin cabang membuka kuota cabangnya dari Pengaturan sistem. Anak menu itu adalah Bank tindakan dan WhatsApp. Kondisi gigi, Teks persetujuan, menu klinis, Asisten dan Delegasi tidak tampil.
- **Hak Admin cabang untuk WhatsApp.**
  - Admin cabang mengelola nomor cabangnya. Superadmin mengelola semua nomor. Lihat [hak per aksi](../domains/12-whatsapp-service/spec.md) §2.
  - Item WhatsApp tampil bagi pemegang `whatsapp.manage` atau role `admin` dengan `branches.manage` (`resources/js/components/nav-groups.ts:204–229`). Role Admin tetap tidak memegang `whatsapp.manage`.
- Hak Admin cabang di luar WhatsApp (membuat akun dokter dan asisten, menambah dokter dan menghubungkannya ke cabangnya, mengubah zona waktu, status, dan jam buka cabangnya, mengundang asisten) sudah berlaku di kode ([../domains/02-access-organization/spec.md](../domains/02-access-organization/spec.md#43-admin-cabang), D-627, D-628). Hak itu memakai halaman Cabang, Dokter, dan Pengguna yang sudah ada tanpa item menu baru (D-546).
- Dokter dan asisten memegang `audit-log.view` (lingkup praktik), sehingga "Audit log" tampil bagi mereka sebagai item terakhir. Superadmin tidak punya menu kerja harian Persetujuan, Antrean, Daftar walk-in, Jadwal, dan Sesi; "Pasien" dan "Permintaan perubahan" tampil baginya sebagai jalan masuk membaca data pasien.
- **Tanpa prefetch.** Bagi akun ber-role `superadmin`, termasuk yang juga dokter, asisten, atau Admin, "Permintaan perubahan" tidak memuat halamannya sebelum diklik (`prefetch: false` pada item): memuat daftarnya sudah dicatat sebagai pembukaan data medis ([../domains/06-clinical-records/spec.md](../domains/06-clinical-records/spec.md)). "Pasien" tetap prefetch karena daftar pasien tidak dicatat; akun lain tidak berubah.
- Akun ganda mendapat satu item per jalur: dokter dan asisten mendapat satu "Permintaan perubahan" dan satu "Delegasi" (jalur dokter); pasien dan petugas mendapat satu grup "Pasien" berurutan: item pasien-akun lalu "Pasien" petugas; Superadmin yang juga dokter atau asisten mendapat satu "Pasien" dan satu "Permintaan perubahan" (jalur dokter lalu asisten).
- Daftar persis (tertutup dan terbuka) dikunci `app-sidebar-nested.test.tsx`. Jadwal publik `/jadwal` tidak masuk menu pasien login (pasien ke jadwal lewat "Daftar").
- **Keadaan kode ≠ aturan hak:** hak menu berasal dari role dan lingkupnya, bukan dari izin langsung per akun. `auth.user.permissions` dari `UserResource` memakai `getPermissionsViaRoles()`, sehingga menu tidak lagi muncul karena izin langsung (D-439).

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
| | Pasien → `staff/patients/index` | `Users` | `nav-patients` | harian atau role `superadmin`, + `patients.manage` |
| | ▸ Permintaan perubahan → `staff/change-requests/index` | `FilePenLine` | `nav-change-requests` | dokter + `medical-records.view` dan `.edit` (berbadge), atau asisten + `medical-records.view` dan `.request-change` (tanpa badge), atau role `superadmin` + `medical-records.view` (tanpa badge) |
| Praktik | Jadwal → `staff/schedules/index` | `CalendarClock` | `nav-practice-schedules` | harian + `schedules.manage` |
| | ▸ Sesi → `staff/sessions/index` | `CalendarCheck2` | `nav-practice-sessions` | sama dengan Jadwal |
| | Laporan → `staff/reports/index` | `ChartColumn` | `nav-practice-reports` | `reports.view` saja, tanpa syarat role |
| Dokter | Asisten → `staff/assistants/index` | `UserRoundCheck` | `nav-doctor-assistants` | dokter + `assistants.manage` |
| | ▸ Delegasi → `staff/delegations/index` | `KeyRound` | `nav-doctor-delegations` | dokter (jalur Asisten ▸ Delegasi, berbadge; href berisi `?tab=permintaan` hanya bila ada permintaan menunggu; penanda aktif membandingkan path saja); asisten + `medical-records.request-change` melihat Delegasi sebagai item tingkat atas tanpa induk dan tanpa badge |
| Administrasi | Pengguna → `admin/users` | `UserCog` | `nav-admin-users` | `users.manage` |
| | Cabang → `admin/branches` | `Building2` | `nav-admin-branches` | `branches.manage` |
| | ▸ Dokter → `admin/doctors` | `Stethoscope` | `nav-admin-doctors` | `branches.manage` |
| | Pengaturan sistem → `admin/settings` | `SlidersHorizontal` | `nav-admin-settings` | `settings.manage`, atau role `admin` dengan `branches.manage` |
| | ▸ Kondisi gigi → `admin/tooth-conditions` | `Smile` (lucide tidak punya ikon gigi) | `nav-admin-tooth-conditions` | `settings.manage` |
| | ▸ Bank tindakan → `admin/treatments` | `BriefcaseMedical` | `nav-admin-treatments` | `settings.manage`, atau role `admin` dengan `branches.manage` |
| | ▸ Teks persetujuan → `admin/consent-texts` (aktif juga di `/admin/consent-texts/{id}`) | `ScrollText` | `nav-admin-consent-texts` | `consent-texts.manage` |
| | ▸ WhatsApp → `admin/whatsapp` (aktif juga di `/admin/whatsapp/…`) | `MessageCircle` | `nav-admin-whatsapp` | `whatsapp.manage` atau role `admin` dengan `branches.manage` |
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
- Pencopotan bagian kit yang terbukti tidak terpakai (varian `secondary`, `destructive`, `outline` `Badge`; `SidebarRail`) dan test khususnya dikerjakan sebagai pekerjaan kode terpisah (keadaan kode: `components/ui/sidebar.tsx`, `components/ui/badge.tsx`); varian bawaan `Badge` tetap. Varian `secondary` `Button` dipertahankan: [04-components/01-buttons-forms.md](04-components/01-buttons-forms.md) §1 Varian kit yang tak terpakai. Belum diterapkan di kode; pekerjaan terpisah, lihat [09-open-items.md](../09-open-items.md#pekerjaan-kode-terpisah).

## Hal terbuka

| Hal | Rujukan |
|---|---|
| Pencopotan bagian kit tak terpakai (Badge secondary/destructive/outline, SidebarRail) | pekerjaan kode terpisah, [09-open-items.md](../09-open-items.md#pekerjaan-kode-terpisah); §2.1 Komponen sidebar |

## Keputusan & alasan

Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini.

- D-73 — props bersama memuat role dan izin efektif, zona klinik dan keadaan tamu, dan akses menu keluarga mengikuti Policy; alasan tidak tertulis.
- D-77 (butir 5), D-79 (butir 6), D-81 (butir 6), D-109 (butir 2) — item Cabang (`branches.manage`), Dokter (`branches.manage`), Pengguna (`users.manage`) dan Pengaturan sistem (`settings.manage`) berada di grup Administrasi menurut izin masing-masing; letak dan penyarangan akhir ditetapkan D-262; alasan tidak tertulis.
- D-84 (butir 7), D-171 (butir d), D-174 (butir c), D-177 (butir d) — grup "Dokter" memuat "Asisten" (dokter + `assistants.manage`) dan "Delegasi" (dokter, atau asisten dengan `medical-records.request-change`); "Permintaan perubahan" di grup "Pasien" menurut role dan izin, satu item untuk akun ganda, badge hanya jalur dokter; tombol menu diberi ruang agar badge tidak menimpa label; letak dan badge akhir ditetapkan D-262; alasan tidak tertulis.
- D-91 (butir 2), D-102 (butir 2) — grup "Praktik" memuat "Jadwal" dan "Sesi" dengan syarat peran harian (dokter, asisten atau admin) dan `schedules.manage`; alasan tidak tertulis.
- D-112, D-118 (butir 6), D-137 (butir 2) — grup "Pasien" berada di atas "Praktik"; di bottom nav dan grup sidebar "Pasien" urutannya Beranda, Daftar, Keluarga (ikon `CalendarPlus` untuk Daftar); alasan tidak tertulis.
- D-122 (butir 2), D-124 (butir 2), D-129 (butir 3), D-133 (butir 14 dan 15), D-149 (butir 11) — grup "Hari ini" memuat Dashboard (menuju `staff/dashboard` hanya bila `appointments.manage`), Persetujuan, Antrean dan "Daftar walk-in"; item "Pasien" memerlukan `patients.manage`; syarat tampil hanya mengatur visibilitas; alasan tidak tertulis.
- D-136 — Dashboard mengarahkan pengguna menurut kombinasi role, izin dan keadaan akses; alasan tidak tertulis.
- D-203 — item menu "WhatsApp" hanya untuk izin `whatsapp.manage` (keadaan kode; aturan untuk Admin cabang: D-481); isi halamannya milik domain 11; alasan tidak tertulis. Diubah D-891.
- DL-57 (butir menu) — pasien di layar 1024 px atau lebih mendapat grup "Pasien" di sidebar (§2.1); alasan: menyelaraskan aksesibilitas, kontrak form, navigasi dan teks.
- D-94 — selama onboarding sidebar hanya berisi "Onboarding" dan "Pengaturan akun" disembunyikan di menu avatar; alasan tidak tertulis di dokumen sumber.
- D-242, D-250 — paket hak Admin cabang dan hak audit log dokter/asisten (lingkup praktik) menentukan siapa melihat item Administrasi dan Audit log; alasan tidak tertulis di sini (aturan haknya ada di domain 02 dan 10).
- D-259 — menu dikurangi dengan menu bersarang (pasangan topik jadi anak dari satu induk di sidebar, bukan tab di halaman); alasan: agar pengguna tidak kewalahan oleh banyak menu (D-256).
- D-262 — pohon menu bersarang final, tombol "Pengaturan akun" dan "Keluar" di bawah sidebar dihapus, judul grup berisi satu item disembunyikan, badge gabungan di induk tertutup; alasan: mengurangi menu ganda dan pilihan.
- D-266 — dokter murni tidak punya "Daftar walk-in" (syarat `can_walk_in`); alasan tidak tertulis di sini.
- D-422 — bagian kit yang terbukti tak terpakai (Badge secondary/destructive/outline, SidebarRail) akan dicopot beserta test khususnya; varian bawaan Badge tetap. Alasan: terbukti tidak terpakai; pekerjaan kode terpisah.
- D-532 — varian Button secondary dipertahankan karena varian terdaftar di kit dan masih dipakai (penanda pilihan cepat aktif di Pemilih tanggal).
- D-440 — arah user: Admin cabang "seharusnya boleh melakukan apa pun di sistem cabangnya"; dirinci di D-546 dan diterapkan di kode (D-627, D-628) tanpa menu baru; satu-satunya perubahan menu Admin cabang adalah "Pengaturan sistem" tanpa anak (D-625; untuk WhatsApp ada aturan: D-481). Diubah D-891.
- D-625 — Admin cabang melihat "Pengaturan sistem" tanpa anak karena halamannya memuat seksi kuota cabangnya; keputusan lengkap di [../domains/03-schedule-sessions/spec.md](../domains/03-schedule-sessions/spec.md) §7; alasan: Admin cabang mengatur kuota cabangnya sendiri. Diubah D-891.
- D-546 — hak Admin cabang atas cabangnya dimiliki domain 02 dan menu untuknya belum dirancang; alasan: yang disetujui user hanya hak, bukan menu atau layar baru.
- D-439 — hak berasal dari role dan lingkup, izin langsung per akun dihapus (disepakati user di sesi diskusi hak akses); alasan tidak tertulis. Sudah di kode (§2.1 "Keadaan kode ≠ aturan hak").
- D-481 — Admin cabang boleh melihat status, memindai QR, menyambung ulang, menghapus sesi dan melihat antrean pemberitahuan WhatsApp cabangnya, sebagai pengecualian atas "WhatsApp hanya Superadmin"; keputusan ini sendiri tidak memberi hak di luar WhatsApp (hak lain: D-546); alasan: user ingin setiap cabang menyiapkan nomor WhatsApp-nya sendiri.
- D-891 — Admin cabang melihat WhatsApp sebagai satu-satunya anak Pengaturan sistem. User memilih jalur yang sama dengan Superadmin pada 19 Des 2026. Hak halaman kuota tetap. Diubah D-1004.
- D-1004 — Bank tindakan menjadi anak Pengaturan sistem sesudah Kondisi gigi, tampil bagi pemegang `settings.manage` atau role `admin` dengan `branches.manage`, karena keduanya mengelola bank tindakan; ikonnya `BriefcaseMedical` karena `ListChecks` sudah dipakai Persetujuan.
- D-1016 — Superadmin mendapat menu "Pasien" dan "Permintaan perubahan", yang kedua tanpa prefetch bagi akun Superadmin; alasan: keputusan user bahwa Superadmin boleh melihat semua data memerlukan jalan masuk, dan catatan "Buka data medis" harus berarti halaman benar-benar dibuka.
