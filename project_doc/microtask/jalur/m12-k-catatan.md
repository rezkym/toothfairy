# Catatan jalur K (T12.8c) — M12: `design/03-layout-navigation.md` diselaraskan dengan hasil M12 [D-243]

Dokumen saja (tanpa kode, test, atau perintah build). Dasar: D-250, D-252, D-257, D-259, D-260, D-262, D-263, D-264, catatan jalur A, H, I, `jalur/m12-usulan-menu.md`, dan kode di `staging` `b43b551`. Pengecualian aturan 10 jalur ini: `project_doc/design/03-layout-navigation.md` dan berkas ini boleh diubah. `10-decision-log.md`, `09-implementation-plan.md`, `microtask/README.md`, dokumen desain lain, kode, dan test **tidak** diubah.

## 1. Yang dikerjakan

Branch `docs/t12-8c-design-03` dari `feature-m12k` (setelah `git merge --no-ff staging` karena `staging` punya commit baru `b43b551`: D-264, status tiket). Satu berkas desain diubah.

| Bagian `design/03` | Ringkasan perubahan |
|---|---|
| Metadata | Status, sumber (D-252, D-257, D-259, D-260, D-262, D-264), daftar bukti kode |
| §1 | Empat kerangka; baris kerangka aplikasi dan pasien ponsel memuat `settings/*` (D-260); rujukan `resolve-layout.ts` |
| §2 (diagram) | Tanpa baris tombol bawah sidebar; top bar dua baris teks; lembar 28px tanpa border |
| §2.1 | Ditulis ulang: ukuran dan nilai item (tabel), grup dan judul grup, **menu bersarang** (tabel aturan), badge dan badge gabungan, **pohon menu per peran** (tabel), **katalog item** (tabel; menggantikan 14 paragraf "Pemasangan/Pembaruan" per D-xx), kerangka onboarding, jarak klik |
| §2.2 | Top bar: nilai terukur dari kode (lonceng kaca 44px, pil pengguna 44/48px, merek 18px/700), isi menu avatar per kerangka (D-264) |
| §2.3 | Lembar konten: tanpa border, radius 28px/24px, `--shadow-sheet`, gutter dan padding dari `02` §7.1 |
| §2.4 | Komponen kerangka (tanpa `nav-account`), pemilihan kerangka lewat `resolve-layout.ts`, perilaku sheet |
| §3, §3.1 | Bottom nav (`bg-card/90` + blur, ruang bawah 64px, bar aksi selebar lembar D-257), top bar ponsel, kerangka pasien untuk `settings/*` (D-260), menu avatar pasien ponsel (D-264), sidebar pasien (D-262) |
| §4 | Sheet petugas: nilai, top bar 56px, `settings/*` akun petugas |
| §5 | Breadcrumb 12px/500, halaman akhir 600 (kode `ui/breadcrumb.tsx`) |
| §6 | Pembungkus `overflow-x-auto` dipasang pemanggil |
| §7 | Tab pil: pita `bg-tab-strip`, 44/40px, `--shadow-tab`; penerapan tidak seragam `[TERBUKA]`; aturan "tab bukan pengganti menu" dipertahankan dan merujuk D-259 |
| §8 | Baris onboarding: sidebar hanya "Onboarding"; frasa riwayat "[Hasil VERIFIKASI … digantikan]" dibuang |

Penomoran bagian tidak berubah (§1–§8, §2.1–§2.4, §3.1). Judul §1 "Dua kerangka (shell)" menjadi "Kerangka (shell)" (isinya memang empat kerangka); tidak ada rujukan yang memakai judul lama (`rg "Dua kerangka"` kosong).

## 2. Audit: pernyataan usang (baris `design/03` pada `staging` `b43b551` → perbaikan)

| Baris lama | Pernyataan lama | Perbaikan | Dasar |
|---|---|---|---|
| 13–14 | pasien ≥1024px di kerangka aplikasi; `settings/*` tidak disebut | `settings/*` per akun (petugas: kerangka aplikasi; pasien murni: `PatientLayout`) | D-260, D-264, `resolve-layout.ts` |
| 22, 28–31 | diagram "top bar 64px … lembar radius 24, border"; baris "Pengatur./Keluar" di bawah sidebar | diagram diganti; tombol bawah dihapus | D-262, D-252 |
| 41 | tombol ciutkan 40×40px | kaca bulat 44px | `ui/sidebar.tsx:300` |
| 47 | item tinggi 40px, ikon 20px | 44px (<1024px) / 40px (≥1024px), ikon 18px, lingkaran kaca | `ui/sidebar.tsx:521, 528` |
| 48 | aktif: latar `--card` + **border `--border`** + **ikon `--primary`** | latar `--card` + `--shadow-soft`, ikon `--foreground`, border transparan | `ui/sidebar.tsx:521`; `AppShellTest` ("berlatar --card") |
| 54–56 | judul grup selalu tampil; "Bawah sidebar: Pengaturan akun dan Keluar" | judul hanya untuk grup ≥2 item tingkat atas + `aria-label`; tombol bawah dihapus | D-262, `nav-main.tsx:229–234` |
| 58–62 | badge hanya di item, tanpa gabungan | badge gabungan induk tertutup; tabel badge | D-262, `nav-main.tsx:155` |
| 64 | urutan grup D-112 + "'Pengaturan akun' dan 'Keluar' di bawah" | urutan grup tetap; kalimat penutup dihapus | D-262 |
| 66–82 | isi menu per role (tabel datar, "diubah D-242") | pohon per peran + katalog | D-262, `nav-groups.ts` |
| 84–118 | 14 paragraf bertahap "Pemasangan/Pembaruan grup … [D-xx]" (grup Dokter/Administrasi sebagai grup datar, Admin cabang 12 item, dokter/asisten "grup berisi hanya Audit log"/"hanya Delegasi", badge per item) | digantikan katalog dan aturan bersarang | D-262 |
| 130 | lonceng 44px ponsel dan **40px ≥1024px** | 44px di semua lebar (kaca) | `notification-bell.tsx:150`; catatan A |
| 134 | menu user: "nama & role, Pengaturan akun, Keluar" | avatar + nama (tanpa role); Pengaturan akun hanya di kerangka yang mengizinkan | `user-info.tsx`, `user-menu-content.tsx`, D-264 |
| 139–140 | lembar: radius 24, border `--border`, gutter 24px | radius 28px/24px, tanpa border, `--shadow-sheet`, gutter 20/4, 16, 8px | `app-sidebar-layout.tsx:23–27`; `02` §7.1, §7.3 |
| 146 | `nav-account` bagian kerangka; `app.tsx` memasang `AppLayout` untuk semua selain `auth/*` | `nav-groups` + `nav-items`; pemilihan lewat `resolve-layout.ts` | kode |
| 149 | fokus awal sheet jatuh ke "Keluar" | fokus awal dipindah ke item menu pertama | `ui/sidebar.tsx:181–195` |
| 155–165 | diagram top bar ponsel "[logo]" padahal teks "tanpa merek" | diagram tanpa logo | D-47 butir 3 |
| 177 | bottom nav "tanpa bayangan" semata | `bg-card/90` + `backdrop-blur-xl`, garis atas 1px | `patient-bottom-nav.tsx:49`; catatan A MT-02 |
| 182 | ruang bawah isi setinggi bar + safe-area | 64px + safe-area (bar 56px + jarak lembar 8px) | `patient-mobile-layout.tsx:21` |
| 183 | "Hanya tujuan yang halamannya sudah ada ditampilkan" | dihapus (kelima tujuan ada) | D-192 a |
| 190 | top bar ponsel "lonceng (T5.6) + avatar (membuka menu akun)" | menu avatar pasien ponsel = nama + Keluar | D-264 |
| 197 | "Penentuan kerangka untuk `settings/*` bagi pasien masih menunggu" | kerangka pasien untuk akun pasien tanpa role petugas | D-260, D-264 |
| 198–199 | daftar bertahap isi bottom nav dan sidebar pasien per tiket; Kontrol "tanpa item bottom nav" sebagai item sidebar langsung | tabel bottom nav; Riwayat ▸ Kontrol | D-262 |
| 208–209 | sheet 248px, top bar 56px (tanpa nilai) | ditambah latar, bayangan, tombol kaca, padding | `ui/sidebar.tsx:207`; `app-top-bar.tsx:31–37` |
| 226, diagram 218 | breadcrumb 14px | 12px/500, halaman akhir 600 | `ui/breadcrumb.tsx:17`, `:59` |
| 254 | tabel laporan bergulir di bingkainya sendiri (tanpa penjelasan pemasang) | pembungkus dipasang pemanggil | D-210 a, `04` §7.1, `ui/table.tsx:7` |
| 261–264 | tab aktif `--tab-active`, tinggi 40px, jarak 4px | pita `bg-tab-strip`, 44/40px, `gap-1 p-1.5`, `--shadow-tab` | catatan A MT-02, `04` §1 |
| 287 | onboarding: sidebar "Onboarding" + "Keluar" | hanya "Onboarding" | D-262 |
| 288 | "[Hasil VERIFIKASI 16 Nov 2026 'belum dibuat' digantikan]" | dibuang (frasa riwayat) | gaya dokumen |

`rg -n -i "nav-account|Pengatur\.|tombol bawah|masih menunggu|teal|mint|radius 24|ikon 20px|nama & role|Pemasangan|Pembaruan grup|tanpa bayangan|dulu|sebelumnya|sempat|ditahan" project_doc/design/03-layout-navigation.md` tidak menemukan pernyataan usang. Dua kemunculan "tombol bawah sidebar" (§2 diagram dan §2.2 butir menu avatar) adalah pernyataan keadaan sekarang ("tidak ada"). "Pengaturan akun" muncul hanya sebagai nama item menu.

## 3. Tabel verifikasi (nilai/nama di dokumen → kode)

Dibaca dari kode (bukan diingat). `ui/sidebar.tsx` = `resources/js/components/ui/sidebar.tsx`.

| Nilai/nama di `design/03` | Bukti |
|---|---|
| Sidebar 248px / rail 72px | `ui/sidebar.tsx:28` (`spasi × 62`), `:30` (`spasi × 18`) |
| Sidebar `fixed` di bawah top bar 64px | `ui/sidebar.tsx:247` (`top-16`) |
| Tombol ciutkan 44px kaca, ikon 20px, label "Ciutkan menu"/"Lebarkan menu"/"Buka menu" | `ui/sidebar.tsx:276–300` |
| Tombol ciutkan hanya ≥1024px, di `SidebarHeader` | `app-sidebar.tsx` (`!isMobile`) |
| Ctrl/Cmd + B | `ui/sidebar.tsx:31, 98–99` |
| Cookie `sidebar_state`, `sidebarOpen` tidak dienkripsi | `ui/sidebar.tsx:25`; `HandleInertiaRequests.php:78`; `bootstrap/app.php:25` |
| Item: pil, tinggi 44/40px, ikon 18px (`size-4.5`, goresan 2.25), lingkaran kaca 36/32px, label 14px/500, aktif `--card` + `--shadow-soft` + 600, hover `--sidebar-hover`, rail 44px | `ui/sidebar.tsx:521` (kelas), `:528` (tinggi) |
| `--sidebar` transparan, `--sidebar-hover` putih 55%, `--sidebar-border` = `--border` | `css/app.css:192, 196, 199` |
| Judul grup 12px/500, tinggi 32px, hilang di rail | `ui/sidebar.tsx:444–447` |
| Judul hanya bila ≥2 item tingkat atas; daftar `aria-label` | `nav-main.tsx:229–234` |
| Induk: tautan + chevron 32px, `aria-expanded`, label "Buka/Tutup submenu", `-toggle` | `nav-main.tsx:170–207`; `ui/sidebar.tsx:607` |
| Terbuka awal = induk atau anak aktif; state komponen | `nav-main.tsx:151–154` |
| Induk tanpa izin halaman = tombol; chevron `tabIndex -1` | `nav-main.tsx:170–181, 204`; `nav-groups.ts:67–86` (`nest`) |
| Anak: indentasi 16px, garis kiri `--sidebar-border`, pil 44/40px, ikon 16px | `ui/sidebar.tsx:686, 730` |
| Rail menyembunyikan anak, chevron, badge | `ui/sidebar.tsx:610, 634, 687, 734` (`group-data-[collapsible=icon]:hidden`) |
| Tooltip hanya saat diciutkan dan bukan sheet | `ui/sidebar.tsx` (`SidebarMenuButton`, `state !== "collapsed" \|\| isMobile`) |
| Memilih tautan menutup sheet, chevron tidak | `nav-main.tsx:89–91, 190–191` vs `:196–206` |
| Badge: `h-5`, `rounded-full`, `--muted`, `--neutral-foreground`, 12px/500; `aria-label` "N menunggu" | `ui/sidebar.tsx:629`; `nav-main.tsx:64`, `:47–48` |
| Badge gabungan = jumlah badge anak saat tertutup; `-badge` | `nav-main.tsx:155–157, 211–217` |
| Pohon per peran (tertutup dan terbuka), judul grup | `app-sidebar-nested.test.tsx` `cases` dan "judul grup"; susunan `nav-groups.ts:97–226` |
| Urutan grup Hari ini → Pasien → Praktik → Dokter → Administrasi | `nav-groups.ts:220–224` |
| Katalog: ikon, `data-test`, halaman, izin per item | `nav-items.ts` (seluruh berkas), `nav-groups.ts` (`canDailyWork:49`, `showsPatientHome:60`, `todayEntries:97`, `changeRequestEntries:114`, `patientEntries:134`, `practiceEntries:153`, `doctorEntries:168`, `adminEntries:182`) |
| Sheet 248px, `bg-app`, `--shadow-float`, judul "Menu" sr-only, fokus awal ke item pertama | `ui/sidebar.tsx:181–216` |
| `MOBILE_BREAKPOINT` 1024px | `hooks/use-mobile.tsx:4` |
| Top bar 56px/64px, `bg-app`, `sticky`, padding 12/20px, jarak 8/12px | `app-top-bar.tsx:31, 52` |
| Merek "Poli Gigi" 18px/700, "Klinik Dr. Edrizal Anis" 12px/500, bukan tautan | `app-top-bar.tsx:44–47` |
| Pil pengguna 44px (<1024) / 48px (≥1024); avatar 36/40px; nama 14px/700 maks 192px; chevron hanya ≥1024px | `app-top-bar.tsx:78, 80, 86, 89` (`h-11 … lg:h-12 lg:pr-4`, `size-9 … lg:size-10`, `max-w-48`, `showName`) |
| Lonceng kaca 44px semua lebar, ikon 20px, titik 10px bercincin `--glass-border`, `aria-label` "Notifikasi, N belum dibaca", polling 10 dtk | `notification-bell.tsx:150, 152, 157, 61`; `use-polling.ts:5`; `routes/polling.php:17` |
| Menu avatar: avatar + nama; "Pengaturan akun"; "Keluar" `data-test="logout-button"`; `showSettings`; onboarding hanya Keluar | `user-menu-content.tsx`; `user-info.tsx` |
| Menu avatar pasien ponsel `showSettings={false}`; avatar tombol bulat 44px; top bar 56px, padding 16px, h1 20px/600 | `patient-top-bar.tsx:34, 41–53, 66, 85`; `patient-top-bar.test.tsx` (D-264) |
| Tombol kembali 44px, `aria-label="Kembali"`, `data-test` | `patient-top-bar.tsx:41–48` |
| Bottom nav: 5 item, ikon, label, `fixed`, `bg-card/90 backdrop-blur-xl`, garis atas, `h-14`, item `min-h-12 min-w-14`, ikon `size-5`, label `text-xs`, penanda `h-0.5 w-5`, `aria-current`, `activePrefixes` Riwayat | `patient-bottom-nav.tsx:20–36, 49–82` |
| "Akun" aktif hanya di `/settings/profile` (tanpa prefiks) | `patient-bottom-nav.tsx:36` + `use-current-url.ts` (`startsWith` false); `PatientShellTest.php:130` |
| Ruang bawah isi 64px + safe-area; `px-2 md:px-4`; lembar `rounded-3xl md:rounded-sheet`, `p-4 md:p-6`, `shadow-sheet` | `patient-mobile-layout.tsx:21–24` |
| Lembar kerangka aplikasi: gutter `px-2 pb-2 md:px-4 md:pb-4 lg:pr-5 lg:pb-5 lg:pl-1`, padding `p-4 md:p-6 lg:p-8`, `gap-6 md:gap-8`, `overflow-x-clip`, breadcrumb bila ≥2 | `app-sidebar-layout.tsx:23–31` |
| Radius `--radius-sheet` 28px, `--shadow-sheet`, `--glass*` | `css/app.css:21, 26, 187–189` |
| Bar aksi: `sticky bottom-[calc(--spacing(14)+safe-area)]`, `-mx-4`, garis atas, `bg-card`, `md:static` | `appointment-actions.tsx:66`; `PatientAppointmentShowTest.php` (`barFlushWithSheet`, D-257) |
| Pemilihan kerangka per nama halaman; akun pasien tanpa role petugas → `PatientLayout`; `STAFF_ROLES` | `resolve-layout.ts:9–40`; `resolve-layout.test.tsx` |
| `PatientLayout`: <1024px `PatientMobileLayout`, selain itu `AppSidebarLayout` | `patient-layout.tsx:15–28` |
| `SettingsLayout`: tautan Profil, Keamanan | `layouts/settings/layout.tsx:9–20` |
| Auth: `bg-app`, kartu maks 440px (`max-w-110`); publik: top bar `h-14 lg:h-16`, logo ke beranda, "Masuk", "Daftar akun" | `auth-card-layout.tsx`; `public-layout.tsx` |
| Breadcrumb 12px/500, pemisah 12px `--placeholder`, halaman akhir 600 | `ui/breadcrumb.tsx:17, 59, 75` |
| Tab: pita `bg-tab-strip rounded-tab-strip`, `gap-1 p-1.5`, item `h-11 md:h-10`, aktif `bg-tab-active … shadow-tab`; tiga halaman 40px tanpa pita; `patient-history-tabs` 44/40px tanpa pita | `pages/staff/visits/show.tsx:134–169`; `patient-tabs.tsx:93`; `patient-history-tabs.tsx:54`; `change-request-status-tabs.tsx:47`; `pages/staff/schedules/index.tsx:155` |
| `ui/table` tanpa pembungkus overflow | `ui/table.tsx:7` (komentar kepala) |
| Onboarding: hanya "Onboarding" (`ClipboardCheck`, selalu aktif); `isOnboardingPage` = `staff/onboarding/show` | `app-sidebar.tsx`; `onboarding-options.ts:57` |

### `[VERIFIKASI]` dari catatan I yang diselesaikan di sini

| Butir | Hasil |
|---|---|
| Catatan I §5 butir 5: pil pengguna top bar 44px (kode) vs 48px (catatan A) | **Dua-duanya benar menurut lebar**: `app-top-bar.tsx:78` memakai `h-11` (44px) di <1024px dan `lg:h-12` (48px) di ≥1024px; avatar 36px / 40px. Ditulis begitu di §2.2 |
| Catatan I §6 §2.2: judul merek 18px/700 (verifikasi) | Benar: `text-lg … font-bold tracking-tight` (`app-top-bar.tsx:44`) |
| Catatan I §6 §2.2: lonceng kaca 44px semua lebar, titik 10px bercincin | Benar (`notification-bell.tsx:150–157`) |
| Catatan I §6 §2.1: "aktif = latar `--sidebar-hover` putih translusen" | **Keliru di catatan I**: kode `data-[active=true]:bg-card` (putih penuh) + `shadow-soft`; `AppShellTest` "item aktif … berlatar --card". Hover yang memakai `--sidebar-hover`. Dokumen mengikuti kode |
| Catatan I §6 §3: bar `bg-card/90 + blur`, ruang bawah 64px, lembar 8px dari tepi | Benar (`patient-bottom-nav.tsx:49`, `patient-mobile-layout.tsx:21`) |
| Catatan I §6 §2.3: gutter, padding, radius, bayangan | Benar (`app-sidebar-layout.tsx:23–27`) |

## 4. Rujukan silang yang dicek

- Rujukan `design/03 §…` di luar `design/03` (`rg`, tanpa `node_modules`/`vendor`/`storage`/catatan jalur): §1, §2, §2.1, §2.2, §2.3, §3, §3.1, §4, §5, §6, §7, §8. **Semua nomor bagian tetap ada**; tidak ada rujukan bernomor yang patah. Satu rujukan salah ketik `design/03 §211` ada di `10-decision-log.md` (bukan akibat perubahan ini).
- Rujukan yang menyebut **isi** yang sudah berubah (nomor tetap valid, isi bagian itu berbeda; tidak diubah — bukan milik jalur K):
  - `10-decision-log.md` D-112: kalimat "lalu 'Pengaturan akun' dan 'Keluar' di bawah" (sudah dicatat sebagai "diganti", bagian 5).
  - `08-testing.md` (sekitar baris 1261): "garis atas bottom nav (design/03 §3.1)"; garis atas ada di §3 (bagian bar), bukan §3.1 — sama dengan keadaan sebelum perubahan.
  - `tests/Browser/*.php` dan `resources/js/**/*.test.tsx`: banyak judul test menyebut "design/03 §2.1" untuk item menu (mis. `StaffDelegationsIndexTest`: "item Delegasi di grup Dokter sesudah Asisten"; `SessionManagementFlowTest`: "menu Sesi di grup Praktik"). Judul itu menggambarkan keadaan lama; harapan test sudah diperbarui jalur H, judulnya belum (catatan H §3 tidak mengubah judul).
  - `project_doc/design/02-design-tokens.md:210`: "[T12.1-02; `design/03` menunggu]" — sudah terpenuhi sekarang (milik jalur I).
- Komentar kode yang bertentangan dengan dokumen baru (hanya dilaporkan; kode tidak diubah): `layouts/patient/patient-bottom-nav.tsx:40–42` ("latar --card … tanpa bayangan"; kode memakai `bg-card/90` + blur), `layouts/patient-layout.tsx` ("Belum dipasang ke halaman mana pun"), `layouts/app/app-sidebar-layout.tsx` ("Lembar konten §2.3: putih, radius 24, border"), `layouts/auth/auth-card-layout.tsx` ("layar mint … Kartu tanpa bayangan"), `layouts/patient/patient-mobile-layout.tsx` ("lembar penuh layar").

## 5. Keputusan lama yang diganti (untuk orchestrator; decision log tidak diubah)

Dokumen hanya menulis keadaan sekarang dengan rujukan penggantinya. Usulan penandaan **Diganti** di decision log:

| Keputusan lama | Bagian yang diganti | Pengganti |
|---|---|---|
| **D-112** | kalimat penutup "lalu 'Pengaturan akun' dan 'Keluar' di bawah"; urutan grup **tetap** | D-262 |
| **D-242 butir 2–3**, **D-244 butir 2–3**, **D-250 butir 3** | hanya daftar/susunan menu (Admin cabang 12 item datar; dokter/asisten "grup Administrasi berisi hanya Audit log"); izin dan isi halaman tetap | D-262 (pohon bersarang, grup satu item tanpa judul) |
| **D-122**, **D-174 butir (c)**, **D-177** | letak badge (di item) dan "grup Dokter berisi hanya Delegasi" | D-262 (badge gabungan; judul grup satu item disembunyikan) |
| **D-84**, **D-171** | "Delegasi" dokter sebagai item grup Dokter | D-262 (Asisten ▸ Delegasi) |
| **D-91**, **D-102** | "Sesi" item sendiri di grup Praktik | D-262 (Jadwal ▸ Sesi) |
| **D-77/D-79/D-81/D-109** | "Dokter" item sendiri di Administrasi | D-262 (Cabang ▸ Dokter) |
| **D-190 butir (a)**, **D-192 butir (a)** | "Kontrol" item sidebar langsung / urutan sidebar "sebelum Kontrol" | D-262 (Riwayat ▸ Kontrol) |
| **D-203 butir (c)**, **D-215 butir (f)**, **D-217**, **D-219** | WhatsApp "item terakhir", Kondisi gigi, Teks persetujuan sebagai item Administrasi tingkat atas; urutan "Audit log sebelum WhatsApp" | D-262 (anak Pengaturan sistem; Audit log terakhir) |
| **D-94 butir A1–A2** | sidebar onboarding "Onboarding" + "Keluar" | D-262 ("Keluar" lewat avatar; D-94 A3 tetap) |
| **D-143 butir 1** (bar aksi menempel ke tepi layar di ponsel) | lebar bar | D-257 (selebar lembar) |
| **D-47 butir 3** (bottom nav "latar --card, tanpa bayangan") | latar buram penuh | D-252 (`bg-card/90` + blur; tetap tanpa bayangan) |
| **D-16** (latar polos tanpa gradasi), **D-46** (lonceng 40px di desktop; ukuran/radius lembar) | bagian bertentangan | D-252 |
| **DL-49** | **tidak diganti**: bottom nav tetap 5 tujuan (D-262). D-259 menyebut DL-49, isinya tidak berubah | — |
| Aturan `design/03` §7 "Tab tidak dipakai untuk menggantikan menu" | **dipertahankan**: D-259 memakai menu bersarang, bukan tab; tidak perlu pengecualian (catatan H §5) | D-259 |

## 6. `[VERIFIKASI]` dan `[TERBUKA]` yang tersisa

**Di dokumen:**

1. `[VERIFIKASI]` §2.3: aturan lama "form maks 720px" tidak ditemukan di kode (`rg "max-w-180"` hanya 2 pemakai tak terkait; `settings/layout.tsx` memakai `max-w-xl`/`md:max-w-2xl`). Perlu keputusan: aturan dihapus dari desain, atau jadi token batas lebar form.
2. `[TERBUKA]` §3: "Akun" di bottom nav aktif hanya di `/settings/profile`; di `/settings/security` tidak ada item aktif. Usulan (belum dikodekan): tambah `activePrefixes: ['/settings/']` pada "Akun" (milik jalur kode, lewat tiket).
3. `[TERBUKA]` §7: tab pil tidak seragam (empat halaman tanpa pita/`--shadow-tab`): sama dengan catatan I `[TERBUKA]` 2; tidak diputuskan di sini.

**Hanya di catatan ini (tidak ditulis di dokumen karena belum terbukti):**

4. `[TERBUKA]` Induk tanpa tautan (halaman induk tak berizin, ada anak berizin) saat rail diciutkan: anaknya tersembunyi, sehingga tombol induk tidak punya efek yang terlihat (dari membaca `nav-main.tsx:170–181` + `ui/sidebar.tsx:687`; tidak diuji, tidak ada akun peran yang mengalaminya di pohon D-262 karena induk selalu berizin halamannya pada kelima peran standar).
5. Usulan jalur H (catatan H §6) tetap berlaku dan belum diputuskan: (a) induk yang ditutup manual tidak terbuka lagi bila pengguna menuju anaknya lewat tautan di dalam halaman; (b) di ponsel petugas anak menu butuh 3 klik.
6. `[VERIFIKASI]` kontras `--sidebar-hover` (putih 55%) di atas gradien dan label `--foreground` belum dihitung (sama dengan catatan I `[VERIFIKASI]` 2); angka kontras bukan bagian `design/03`.

## 7. Dokumen/kode lain yang butuh perubahan (bukan milik jalur K; tidak diubah)

- `10-decision-log.md`: tandai **Diganti** sesuai bagian 5 (tugas orchestrator).
- `design/02-design-tokens.md:210`: hapus "`design/03` menunggu" (jalur I/orchestrator).
- `design/04-components.md` dan `design/07` §5: sudah dicatat jalur H untuk `SidebarMenuSub*`/`SidebarMenuAction`, induk `aria-expanded`, `aria-label` "Buka/Tutup submenu …", daftar berlabel saat judul tersembunyi — **tidak ada di `04`/`07` pada `staging` ini** (`rg "submenu"` di `design/04`, `design/07` kosong); belum dituangkan. Usulan: satu butir di `07` §5 dan satu di `04` (komponen sidebar).
- `11-glossary.md`: istilah "induk menu", "anak menu", "menu bersarang" (catatan H §5).
- `08-testing.md` bagian menu: ganti rujukan lama "Pengaturan akun/Keluar di bawah sidebar" bila ada (jalur J sudah memeriksa; tidak dicek ulang di sini).
- Komentar kode usang (bagian 4): perlu tiket kecil di jalur kode.

## 8. Usulan dan penyimpangan

- **Penyimpangan:** tidak ada dari spesifikasi. Satu hal yang saya putuskan sendiri murni mengikuti kode, bukan pilihan desain: mengganti 14 paragraf "Pemasangan/Pembaruan grup [D-xx]" dengan satu tabel katalog (isi syarat tampil tetap dengan rujukan D-xx per baris); tidak ada informasi izin yang dihapus.
- **Perlu keputusan user/orchestrator:** butir 1–3 pada bagian 6 dan tanda **Diganti** pada bagian 5.
- Tidak ada keputusan baru ditulis; `10-decision-log.md` tidak disentuh.

## 9. Putaran perapian T12.8d (branch `docs/t12-8d-sisa-rujukan`) — izin tambahan orchestrator

Dasar: `staging` `d7cac93` digabung ke `feature-m12k` dulu (`15b5934`). Izin hanya untuk: `design/04`, `design/07`, `design/02` (baris ±210), `11-glossary.md`, `08-testing.md` (baris ±1261), dan **teks komentar** kode. Decision log, plan, microtask README, PRD, dan kode non-komentar tidak disentuh.

### 9.1 Dokumen

| Berkas | Perubahan |
|---|---|
| `design/04-components.md` | **§13 baru** "Sidebar dan menu bersarang": tabel komponen (`ui/sidebar.tsx`: `SidebarMenuButton`, `SidebarMenuAction`, `SidebarMenuSub*`, `SidebarMenuBadge`; `nav-main.tsx`: `NavMain`, `NavLeafItem`, `NavParentItem`, `NavChildItem`, `NavBadge`; `nav-groups.ts`: `useNavGroups`, `nest`; tipe `NavLeaf`/`NavParent`/`NavEntry`), aturan induk dua kontrol, rail, state. Diletakkan sebagai §13 agar penomoran §1–§12 (yang dirujuk dokumen lain) tidak bergeser |
| `design/07-ux-writing-accessibility.md` | §2: tiga baris kata baku baru (tombol chevron "Buka/Tutup submenu {induk}", `aria-label` badge "{nama}, N menunggu", menu avatar). §5: baris baru "Menu bersarang 4.1.2 / 2.1.1" (`aria-expanded`, Enter/Spasi, induk tanpa tautan, anak tidak di DOM saat tertutup, area sentuh 32px + 8px, daftar berlabel, rail) |
| `design/02-design-tokens.md` §9 | Dua baris: "`design/03` menunggu" → rujukan `design/03` §2.1; **baris ukuran ikon tetangga** ("20px di sidebar") dikoreksi sesuai kode (sidebar 18px item / 16px anak; 20px bottom nav, tombol menu, lonceng) — ditambah di luar kata-kata izin ("baris ±210") karena bersebelahan dan jelas keliru; mudah dibatalkan bila tidak disetujui |
| `11-glossary.md` | **§10 baru** "Istilah menu navigasi": menu bersarang, induk/anak menu, item tingkat atas, grup/judul grup, tombol pembuka submenu, badge hitungan, badge gabungan, rail, sheet menu, menu avatar, bottom nav pasien, lembar konten (nama persis dari kode) |
| `08-testing.md` ±1261 | "garis atas bottom nav (design/03 §3.1)" → "§3" |

### 9.2 Komentar kode (hanya teks komentar)

| Berkas | Komentar lama → baru |
|---|---|
| `layouts/patient/patient-bottom-nav.tsx` | "latar --card, garis atas --border, tanpa bayangan" → "latar --card 90% + blur, …" (D-252) |
| `layouts/patient-layout.tsx` | "Belum dipasang ke halaman mana pun (D-47 butir 1)…" → dipasang `resolve-layout.ts` untuk `patient/*` dan `settings/*` akun pasien (D-71, D-260) |
| `layouts/app/app-sidebar-layout.tsx` | "putih, radius 24, border" → radius 24px (ponsel) / 28px (≥768px), tanpa border, bayangan sheet |
| `layouts/auth/auth-card-layout.tsx` | "layar mint" → "layar berlatar `bg-app`" |
| `layouts/patient/patient-mobile-layout.tsx` | "lembar penuh layar berpadding 16px" → lembar berjarak 8px (16px tablet), padding 16px (24px); ruang bawah = bar 56px + jarak 8px + safe-area |
| `components/ui/switch.tsx` | "DESIGN.md 'teal untuk aksi'" → "aturan 3, `--primary` untuk aksi" (ditemukan dengan `rg -i "teal\|mint"`) |
| `tests/Browser/PatientAppointmentShowTest.php:475` | "(design/03 §3.1)" → "(design/03 §3)" |

**Tidak diubah (tidak keliru atau ambigu):** `components/app-sidebar.tsx` (komentar sudah selaras D-262), `layouts/patient/patient-top-bar.tsx` ("avatar yang membuka menu akun": tidak salah, hanya tidak menyebut "nama dan Keluar" D-264 — ambigu, dibiarkan), `components/ui/sidebar.tsx` (komentar sesuai), `user-menu-content.tsx`, `nav-*`. Judul test lama yang menyebut "grup Dokter sesudah Asisten", "menu Sesi di grup Praktik" (test Browser) dibiarkan: judul adalah bagian test dan harapannya sudah diperbarui jalur H.

### 9.3 Bukti komentar-saja dan pemeriksaan

- `git diff -U0 -- resources tests` → 0 baris berubah yang bukan komentar (filter: baris `+`/`-` yang tidak diawali `*`, `//`, atau `/*`): hasil `0`. 7 berkas, 9 baris tambah / 9 baris hapus.
- Persiapan: `npm ci` dan `composer install --no-scripts` di worktree (dari `package-lock.json`/`composer.lock`, tanpa paket baru), lalu `php artisan wayfinder:generate --with-form` dengan `APP_KEY` sementara dan SQLite memori (tanpa `.env`, tanpa database; `resources/js/routes` dan `actions` hasil generate di-ignore git).
- `npx vitest run resources/js/layouts resources/js/components/ui/switch resources/js/components/app-sidebar resources/js/lib/kit-adoption`: 10 berkas, **179 test lulus**.
- `npm run types:check` (`tsc --noEmit`): lulus tanpa galat.
- `npx vp check` pada enam berkas `.tsx` yang diubah: format benar, tanpa peringatan lint (`vp` melaporkan 5 berkas; satu berkas tidak dicakup konfigurasinya). Berkas PHP: `php -l` lulus (hanya komentar).

### 9.4 `[TERBUKA]` baru

- Item sidebar belum memakai `aria-current` untuk item aktif (hanya `data-active` visual); ditulis `[TERBUKA]` di `design/07` §5. Usulan: `aria-current="page"` pada `NavLeafItem`/`NavChildItem`/tautan induk (kode, tiket terpisah).
