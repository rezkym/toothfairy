# Design 02 — Token desain (satu-satunya sumber nilai)

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: berapa nilai warna, huruf, spasi, tinggi kontrol, radius, bayangan, gerak, breakpoint dan kontrak cetak PDF, dan apa nama token-nya. |
| Sumber kebenaran | `resources/css/app.css` (tema umum, 331 baris), `resources/css/odontogram.css` (token `--odo-*`), `resources/views/pdf/visit-summary.blade.php`, `resources/views/pdf/operational-report.blade.php`; penjaga `resources/js/lib/design-tokens.test.tsx`, `tests/Browser/DesignTokenTest.php` (38 token warna hex), `resources/js/components/assistant-calendar/calendar-source.test.tsx`, `calendar-geometry.test.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md) · [02-design-tokens-ukuran.md](02-design-tokens-ukuran.md) · [02-design-tokens-khusus.md](02-design-tokens-khusus.md) · [01-principles-brand.md](01-principles-brand.md) · [03-layout-navigation.md](03-layout-navigation.md) · [04-components/README.md](04-components/README.md) · [06-accessibility.md](06-accessibility.md) · [../05-code-style.md](../05-code-style.md) (atribut `style`) · [../06-testing.md](../06-testing.md) §Konvensi · [../domains/07-odontogram/ui.md](../domains/07-odontogram/ui.md) · [../domains/08-assistant-calendar/ui.md](../domains/08-assistant-calendar/ui.md) |

**Pembagian berkas (batas ukuran):** nomor bagian tetap sama di tiga berkas. §7 ada di [02-design-tokens-ukuran.md](02-design-tokens-ukuran.md); §13, §14 dan §15 ada di [02-design-tokens-khusus.md](02-design-tokens-khusus.md); §1 sampai §6 dan §8 sampai §12 di berkas ini. Satu pemilik nilai tetap: berkas ini dan dua pecahannya bersama-sama adalah pemilik nilai token.

**Aturan:** nilai warna, ukuran huruf, radius dan bayangan hanya boleh ditulis di berkas ini dan di dua berkas CSS tema: `resources/css/app.css` (tema umum) dan `resources/css/odontogram.css` (token `--odo-*`, §13). Komponen memakai kelas Tailwind atau variabel CSS, **tidak pernah** hex mentah.

Angka kontras dihitung dengan rumus WCAG 2.1 (relative luminance), dibulatkan 2 desimal, dari hex yang dibuktikan di browser oleh `tests/Browser/DesignTokenTest.php`. Batas ([06-accessibility.md](06-accessibility.md) §Kontras):

- **Teks:** minimal 4.5:1.
- **Elemen UI dan ikon yang membawa arti** (border kontrol, cincin fokus, ikon status): minimal 3:1. Pengecualian tercatat: titik pink dekoratif "belum dibaca" dan "Hari ini" (1.96) karena artinya juga disampaikan tanpa warna.
- Pasangan di bawah batas ditandai ✘ dan `[TERBUKA]` di tabel; berkas ini tidak memilih perbaikannya (§Hal terbuka).

Tautan standar kontras: WCAG 2.1 AA dipertahankan; empat kriteria WCAG 2.2 (2.4.11, 2.5.7, 2.5.8, 3.3.8) hanya usulan di [../09-open-items.md](../09-open-items.md).

## 1. Mode tampilan

**Hanya mode terang.** Tidak ada variabel `.dark`, tidak ada halaman pengaturan tampilan, tidak ada toggle tema, tidak ada kelas `dark:` di komponen (dijaga `design-tokens.test.tsx`).

## 2. Warna brand dan aksi

Nilai di `app.css` `:root`; kolom Hex memakai hex yang diverifikasi `DesignTokenTest`.

| Token | Hex | Peran | Boleh | Dilarang | Kontras |
|---|---|---|---|---|---|
| `--primary` (= `--ring`, `--sidebar-primary`) | `#C94500` | Warna aksi utama | Isi tombol utama (lewat `--primary-gradient`, §8), tautan `Button` varian `link`, cincin fokus, tab/pil/ikon terpilih, titik indikator | Latar area luas | Putih di atasnya **4.84** ✔. Di atas putih **4.84** ✔, di atas `--muted` **4.52** ✔. Teks `--primary` di atas `--background` **3.67** ✘, di atas `--primary-soft` **4.35** ✘, di atas `--secondary` **4.36** ✘ `[TERBUKA OQ-147: kontras teks --primary]` ([OQ-147](../09-open-items.md#oq-147)) |
| `--background` | `#DBE2DA` | Warna rujukan latar aplikasi; latar yang tampil adalah `--app-gradient` (§8) di `<html>` | Latar halaman, latar sidebar (`--sidebar` transparan) | Teks berwarna `--background` | `--foreground` di atasnya **12.87** ✔, `--muted-foreground` **5.61** ✔. Di ujung gradien (`#CFDFDB`…`#EEE3D5`): `--foreground` **12.33–13.43**, `--muted-foreground` **5.38–5.85** ✔; teks `--primary` **3.51–3.83** ✘ `[TERBUKA OQ-147: kontras teks --primary]` ([OQ-147](../09-open-items.md#oq-147)) |
| `--brand-pink` | `#F3A2BE` | Aksen sekunder kecil | **Isian** bertuliskan teks gelap `--foreground`: penanda "Hari ini" di strip tanggal, titik notifikasi belum dibaca di panel lonceng (titik kecil tanpa teks = **pengecualian kontras**: selalu disertai penanda non-warna, yaitu huruf tebal dan teks tersembunyi "Belum dibaca", atau `aria-label` "Hari ini" dan label tanggal) | Warna teks di atas putih (**1.96** ✘). Teks putih di atasnya (**1.96** ✘). Tombol | `--foreground` di atasnya **8.68** ✔ |
| `--brand-pink-soft` | `#FCE7EF` | Versi pucat pink | Latar kartu "Antrean hari ini" di portal pasien, badge "Baru", sorot kotak janji temu sempit dengan ikon ([kalender asisten §3.4](../domains/08-assistant-calendar/ui-calendar-grid.md#34-kotak-janji-temu)), ujung gradien avatar (`from-primary-soft to-brand-pink-soft`), penanda permukaan bergalat di layar detail gigi, **penanda hari ini di kalender pemilih tanggal** (`components/ui/calendar.tsx:115`, `rounded-md bg-brand-pink-soft text-foreground`; isian bertuliskan teks gelap) | Sebagai latar luas halaman | `--foreground` **14.42** ✔, `--muted-foreground` **6.29** ✔ |

- **Merek:** teks nama klinik saja, tanpa kotak atau ikon logo di kerangka mana pun. Kerangka publik (`layouts/public-layout.tsx`, `components/app-logo.tsx`) memakai teks `text-sm font-semibold` berwarna teks biasa. Pink tidak dipakai di merek. Prinsip merek: [01-principles-brand.md](01-principles-brand.md); kerangka: [03-layout-navigation.md](03-layout-navigation.md) §1.
- **Pembagian porsi:** latar aplikasi mendominasi, putih (lembar dan kartu) kedua, `--primary` dan pink bersama paling banyak sekitar 5% (aksi dan penanda). Bila satu layar tampak "penuh oranye" atau "penuh pink", itu salah. `[VERIFIKASI]` persentase 5% adalah acuan lama dan belum diukur ulang pada tema ini `[TERBUKA OQ-141: porsi aksen 5% belum diukur ulang]` ([OQ-141](../09-open-items.md#oq-141)).
- Hover tombol utama = `hover:brightness-95`, ditekan `active:brightness-90`.

## 3. Warna aksi turunan (status interaksi)

| Token | Hex | Pemakaian | Kontras |
|---|---|---|---|
| `--primary-active` | `#9A3400` | Titik gelap gradien tombol utama dan bayangan oranye (`--shadow-primary`) | Putih **7.33** ✔ |
| `--primary-soft` | `#FFF0E6` | Latar elemen terpilih yang bukan tombol utama: baris antrean "Sedang Diperiksa", badge `brand`, ujung gradien avatar, tengah rentang terpilih di kalender pemilih tanggal (teks `--foreground`, bukan teks `--primary` yang di bawah 4.5:1; `components/ui/calendar.tsx`) | `--foreground` **15.27** ✔, `--muted-foreground` **6.66** ✔, teks/ikon `--primary` **4.35** ✘ untuk teks, ✔ untuk ikon (≥3) `[TERBUKA OQ-147: kontras teks --primary]` ([OQ-147](../09-open-items.md#oq-147)) |
| `--primary-active` sebagai **teks** (kelas `text-primary-active`; `--color-primary-active: var(--primary-active)` di `@theme`) | `#9A3400` | Ikon status Menunggu dan Sedang Diperiksa di kotak `--primary-soft` pada kalender asisten ([../domains/08-assistant-calendar/ui-calendar-grid.md](../domains/08-assistant-calendar/ui-calendar-grid.md)), dan teks tautan kecil di atas `--primary-soft`, tempat `--primary` (4.35 ✘) tidak cukup | `--primary-soft` **6.58** ✔, putih **7.33** ✔ |
| Titik gradien tombol `#DA560F` (atas) / `#B93E00` (bawah) | — | Ujung `--primary-gradient` (§8); teks tombol berada di tengah | Putih di titik atas **3.95** ✘, di titik bawah **5.60** ✔; di titik tengah (`--primary`) **4.84** ✔ `[TERBUKA]` [OQ-126](../09-open-items.md#oq-126) |

## 4. Warna netral

| Token (shadcn/Tailwind v4) | Hex | Pemakaian | Kontras |
|---|---|---|---|
| `--foreground` | `#1C1C1F` | Teks utama, judul, angka penting | Putih **17.00**, `--background` **12.87** ✔ |
| `--muted-foreground` | `#55555A` | Teks sekunder: deskripsi, meta, label tabel, keterangan di bawah field, placeholder `Input` | Putih **7.41**, `--background` **5.61**, `--muted` **6.91**, `--secondary` **6.68** ✔ |
| `--placeholder` | `#6B6B70` | Placeholder `Textarea` | Putih **5.30**, `--muted` **4.94** ✔ |
| `--card`, `--popover` (= `--white`) | `#FFFFFF` | Lembar konten, kartu, dialog, sheet, menu, input | — |
| `--muted` | `#F7F7F6` | "Sumur" di dalam kartu (kartu angka, baris key-value), latar input nonaktif | `--foreground` **15.86**, teks sekunder **6.91** ✔ |
| `--secondary` | `#F3F3F2` | Latar tombol sekunder lunak, chip netral | `--foreground` **15.31** ✔ |
| `--accent` (arti shadcn: latar hover) | `#F2F2F1` | Hover baris menu, daftar, tabel dan tombol ghost | `--foreground` **15.18** ✔ |
| `--sidebar-hover` | `rgb(255 255 255 / 0.55)` | Hover item sidebar di atas latar gradien (putih translusen); item aktif memakai `--card` dan `--shadow-soft` ([03-layout-navigation-sidebar.md](03-layout-navigation-sidebar.md) §2.1) | `[VERIFIKASI]` kontras tidak dihitung: latarnya gradien |
| `--border` | `#EBEBEA` | Tepi kartu dan input nonaktif, pemisah seksi | Dekoratif (1.19 di putih, 1.11 di `--background`); **bukan** satu-satunya penanda elemen interaktif |
| `--rule` | `#F1F1F0` | Garis antarbaris **daftar baris** (bukan tabel; [04-components/03-tables-lists.md](04-components/03-tables-lists.md)) | Dekoratif |
| `--table-border` (`border-table-border`) | `#CFCFCD` | Bingkai dan garis antar baris **semua tabel** (`ui/table`) | Putih **1.56**, `--muted` **1.46**: jelas terlihat tetapi **di bawah 3:1** (WCAG 1.4.11); dekoratif, struktur tabel juga disampaikan judul, sel dan teks. Satu-satunya nilai yang dipilih karena `--border` (1.19) nyaris tak terlihat dan `--input` (3.44) terlalu tegas untuk garis tabel. `[TERBUKA OQ-142: kontras border tabel dan input]` ([OQ-142](../09-open-items.md#oq-142)) |
| `--input` | `#8A8A8F` | Border input, select, checkbox, radio, tombol outline | Putih **3.44** ✔; `--muted` **3.20** ✔; `--background` **2.60** ✘ (di bawah 3 bila kontrol tanpa latar putih) `[TERBUKA OQ-142: kontras border tabel dan input]` ([OQ-142](../09-open-items.md#oq-142)) |
| Garis kiri Ringkasan pasien | tebal 4 px (`border-l-4`) di atas `--muted` | Kunjungan: `border-l-input`. Pendaftaran: `warning` → `border-l-warning-solid`, `info` → `border-l-info-solid`, `brand`/`brand-solid` → `border-l-primary`, tone lain → `border-l-input`. Status pendaftaran selalu disertai badge berteks. Pemakaian: [../domains/06-clinical-records/ui.md](../domains/06-clinical-records/ui.md) §3 | Terhadap `--muted` (WCAG 1.4.11): `--warning-solid` **4.68**, `--info-solid` **4.82**, `--primary` **4.52**, `--input` **3.20** |
| `--ring` | `#C94500` (= `--primary`) | Cincin fokus keyboard (2 px, jarak 2 px): outline penuh `focus-visible:outline-solid outline-2 outline-offset-2 outline-ring` (jarak transparan, mengikuti latar apa pun); sama untuk tombol destructive dan field invalid | Putih **4.84** ✔; `--background` **3.67** ✔ (non-teks ≥3) |
| `--tab-active` | `#232227` | Latar *pill* tab aktif, teks putih | Putih **15.79** ✔ |
| `--neutral-foreground` | `#3A3A3F` | Teks badge `neutral` di atas `--muted` | **10.55** ✔ |
| `--overlay` | `oklch(0.2101 0.0318 264.66 / 0.4)` | Overlay di belakang dialog dan sheet | — |
| `--now-line` (kelas `bg-now-line`, `border-now-line`) | alias `var(--tab-active)` = `#232227` | **Garis waktu sekarang** di kalender sesi asisten (garis 1 px selebar kolom di belakang kotak, titik 8 px di ujung kiri dekat sumbu jam) dan **latar bubble jam** (teks `--primary-foreground`, 12 px/500 `tabular-nums`, `rounded-full`). Dipilih dari palet yang ada karena `--danger-solid` berarti galat (§5) dan `--primary` berarti aksi dan fokus (§2). Bukan penanda tunggal: bubble selalu berisi jam teks ("14.32") | Garis/titik di atas putih **15.79**, `--muted` **14.73**, `--info-soft` **14.51**, `--success-soft` **15.09**, `--warning-soft` **15.23**, `--danger-soft` **14.44**, `--primary-soft` **14.18**, `--background` **11.96** ✔. Teks putih di bubble **15.79** ✔ |

> Catatan nama: di shadcn, `--accent` berarti **latar hover**, bukan warna aksen brand. Aksen brand memakai nama `--brand-pink` agar tidak tertukar.

## 5. Warna status (palet standar Tailwind)

Setiap status (kecuali `neutral`) punya empat token: `-solid` (ikon, tombol destruktif, titik), `-soft` (latar badge dan alert), `-foreground` (teks di atas `-soft`), `-border` (tepi alert, dekoratif). Nilainya dibuktikan `DesignTokenTest`.

| Status | `-solid` | `-soft` | `-foreground` | `-border` | Kontras |
|---|---|---|---|---|---|
| `info` (biru) | `#2563EB` | `#EFF6FF` | `#1E40AF` | `#BFDBFE` | Teks di soft **8.01** ✔. Ikon solid di soft **4.75**, di putih **5.17** ✔ |
| `success` (hijau) | `#15803D` | `#F0FDF4` | `#166534` | `#BBF7D0` | Teks **6.81** ✔. Ikon di soft **4.79**, putih di atas solid **5.02** ✔ |
| `warning` (amber) | `#B45309` | `#FFFBEB` | `#92400E` | `#FDE68A` | Teks **6.84** ✔. Ikon di soft **4.84** ✔ |
| `danger` = `--destructive` (merah) | `#DC2626` | `#FEF2F2` | `#991B1B` | `#FECACA` | Teks **7.60** ✔. Putih di atas solid **4.83** ✔. Ikon di soft **4.41** ✔ (≥3) |
| `neutral` (abu) | — | `--muted` | `--neutral-foreground` `#3A3A3F` | — | Teks di atas `--muted` **10.55** ✔ |

- **Info memakai biru, bukan `--primary`**, supaya pesan informasi tidak tertukar dengan tombol dan aksi utama.
- `neutral` tidak punya token `-solid`, `-soft` atau `-border`; badge `neutral` = `bg-muted text-neutral-foreground`.
- Badge dan alert: latar `-soft` dan teks `-foreground` (pola pucat-gelap). **Tidak ada** badge saturasi penuh berteks putih, kecuali status "Sedang Diperiksa" ([04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md)).
- Warna **tidak pernah** menjadi satu-satunya pembawa arti; selalu ada teks ([06-accessibility.md](06-accessibility.md) §Kontras dan penanda status).
- Pemetaan status booking ke tone: konstanta `APPOINTMENT_STATUS_TONE` dan fungsi `appointmentStatusTone` di `components/sessions/session-options.ts`; `isAffected` di berkas yang sama.

## 6. Tipografi

### 6.1 Font

| Item | Nilai |
|---|---|
| Keluarga | **Plus Jakarta Sans** (variable), satu keluarga untuk seluruh aplikasi; nama keluarga yang dideklarasikan paket: `Plus Jakarta Sans Variable` |
| Variabel | `--font-sans` = `'Plus Jakarta Sans Variable', ui-sans-serif, system-ui, sans-serif` |
| Cara muat | Self-host lewat paket npm `@fontsource-variable/plus-jakarta-sans` (5.3.0), di-import sekali di `resources/css/app.css`. Tidak ada permintaan ke Google Fonts atau Bunny (privasi pasien, tetap jalan tanpa internet luar). Font bawaan kit "Instrument Sans" tidak dimuat |
| Fallback | `ui-sans-serif, system-ui, sans-serif` |
| Ketebalan dipakai | 400 (teks), 500 (label, tombol), 600 (judul), 700 (hanya angka penting: nomor antrean, angka KPI) |
| Angka | `font-variant-numeric: tabular-nums` (kelas `tabular-nums`) pada semua angka di tabel, kartu angka, nomor antrean, jam dan sisa kuota |

`tabular-nums` terverifikasi bekerja pada Plus Jakarta Sans: di Chromium pada 16 px lebar "111" = lebar "888" (28.8125 px); tanpa `tabular-nums` keduanya berbeda. Dijaga dua test di `tests/Browser/DesignTokenTest.php`. Alasan pemilihan font di bagian Keputusan & alasan.

**Aturan pemuatan huruf:**

- **Self-hosted:** file huruf berasal dari paket yang dibundel Vite; tidak ada CDN huruf.
- **`font-display: swap`** pada setiap `@font-face` (bawaan paket; dijaga `tests/Feature/Ui/FontPreloadTest.php`): teks langsung tampil dengan huruf cadangan lalu berganti saat huruf utama datang, tidak pernah disembunyikan.
- **Preload subset latin saja:** `resources/views/app.blade.php` memuat `<link rel="preload" as="font" type="font/woff2" crossorigin>` untuk `plus-jakarta-sans-latin-wght-normal.woff2`. URL-nya dari `Vite::asset()` (key manifest `node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2`), jadi sama dengan `url()` di CSS build dan file tidak terunduh dua kali. Atribut `crossorigin` wajib untuk preload huruf. Subset lain (latin-ext, vietnamese, cyrillic-ext) tidak di-preload; browser memuatnya lewat `unicode-range` hanya bila ada karakter yang membutuhkannya.
- **Tata letak diukur setelah huruf siap:** test Browser yang membandingkan ukuran menunggu `document.fonts.ready` (dan memastikan huruf utama termuat) sebelum mengukur, karena huruf cadangan sistem lebih lebar dan bisa mengubah jumlah baris teks ([../06-testing.md](../06-testing.md) §Pola Browser).

### 6.2 Skala (5 ukuran)

| Token | Ukuran / line-height | Berat | Tracking | Pemakaian |
|---|---|---|---|---|
| `text-title` | 24 px / 32 px (ponsel 20 px / 28 px) | 600 | -0.01em | `h1` halaman, satu per halaman |
| `text-section` | 20 px / 28 px | 600 | 0 | `h2` judul seksi besar, judul dialog dan sheet |
| `text-card-title` | 16 px / 24 px | 600 | 0 | Judul kartu, judul seksi kecil di dalam tab |
| `text-body` | 16 px / 24 px | 400 | 0 | Teks isi, isian form, item menu pasien |
| `text-small` | 14 px / 20 px | 400–500 | 0 | Sel tabel, deskripsi kartu, meta, label field, tombol, item sidebar |
| `text-caption` | 12 px / 16 px | 500 | 0 | Badge, keterangan sumbu, cap waktu "terakhir diperbarui". **Batas bawah: tidak ada teks di bawah 12 px** |

**Selaras kode:** nama kolom Token adalah istilah dokumen, bukan kelas CSS. Kode memakai kelas Tailwind (`text-2xl`, `text-xl`, `text-lg`, `text-base`, `text-sm`, `text-xs`); judul seksi `h2` di halaman umumnya `text-base` (16 px) atau `text-lg` (18 px), bukan 20 px. Batas bawah 12 px tetap berlaku.

Pengecualian angka dan ukuran (nilai dari kode):

- Nomor antrean di tabel antrean, angka laporan dan angka antrean petugas: `text-2xl` 24 px **700** `tabular-nums` (`components/queue/queue-columns.tsx`, `pages/staff/reports/index.tsx`, `pages/staff/queue/show.tsx`).
- Kartu angka dashboard petugas: `text-3xl` 30 px **600** `tabular-nums`, rata kanan (`pages/staff/dashboard.tsx`). `[TERBUKA]` [OQ-126](../09-open-items.md#oq-126): dua gaya angka KPI (24 px/700 dan 30 px/600) belum diputuskan satu.
- Nomor sedang dilayani dan "Nomor Anda" di kartu "Antrean hari ini" portal pasien: 32 px/40 px **700** (`components/appointments/queue-today-card.tsx`).
- Odontogram: label 13 px (`--odo-text-label`), judul panel kanan 28 px (`--odo-text-title-lg`), judul panel probing 22 px (`--odo-text-title-md`); token di §13, bukan skala umum.

Aturan:

- Body 16 px dipilih karena pengguna termasuk pasien lanjut usia. Teks isian input **minimal 16 px di ponsel** agar iOS tidak memperbesar layar saat input disentuh ([06-accessibility.md](06-accessibility.md) §Keterbacaan, reflow, dan target sentuh).
- Huruf kapital semua hanya untuk singkatan (RM, NIK). Tidak ada label kecil huruf kapital berjarak lebar. **Satu pengecualian:** label "LANGKAH n" di stepper wizard pemeriksaan ([../domains/08-assistant-calendar/ui-panels.md](../domains/08-assistant-calendar/ui-panels.md)) berhuruf kapital seperti acuan; sumber teks "Langkah n" ditampilkan kapital lewat `uppercase`, `text-caption` 12 px/500 `--muted-foreground`, **tanpa jarak huruf lebar** (tracking 0) dan tidak lebih kecil dari 12 px; pembaca layar membaca "Langkah n". Tidak berlaku untuk label atau komponen lain. Aturan kapitalisasi dan format angka: [05-ux-writing.md](05-ux-writing.md).
- Rata kiri. Angka di tabel rata kanan.
- Satu baris teks paragraf maksimal sekitar 75 karakter (kelas `max-w-prose` untuk teks panjang seperti teks persetujuan).

## 7. Spasi, ukuran, radius

Spasi (§7.1), tinggi kontrol (§7.2), radius (§7.3), token dan skala kalender sesi asisten (§7.4) dan gerak panel bertumpuk dan stepper (§7.5) ada di [02-design-tokens-ukuran.md](02-design-tokens-ukuran.md) (nomor bagian tetap).

## 8. Border, bayangan, permukaan, gradien, kaca

Nilai di `app.css` (`@theme` dan `:root`).

- **Pemisah permukaan = border 1 px `--border` ATAU beda warna latar ATAU bayangan lembut.** Kartu putih (`Card`) berborder `--border` dan **tanpa bayangan** (`shadow-none`); lembar konten tanpa border dengan `--shadow-sheet`.

| Token bayangan | Pemakaian |
|---|---|
| `--shadow-float` (`0 8px 24px rgb(17 24 39 / 0.12)`) | Yang melayang: sheet samping, dialog, toast, panel notifikasi, sheet menu navigasi ponsel |
| `--shadow-sheet` | Lembar konten utama (`rounded-sheet`) |
| `--shadow-soft` | Permukaan kecil yang diangkat: pil pengguna di top bar, tombol bulat top bar pasien, chip singkatan gigi, kartu kecil di layar detail gigi |
| `--shadow-tab` | Tab pil aktif di pita tab |
| `--shadow-glass` | Tombol kaca (tombol menu sidebar, lonceng) dan bar atas layar detail gigi |
| `--shadow-primary` | Tombol utama (`bg-primary-gradient`) dan kartu terpilih berlatar `--primary` di panel kondisi gigi |

- **Selaras kode:** menu dropdown dan daftar pilihan `Select` memakai bayangan bawaan Tailwind (`shadow-md`, submenu `shadow-lg`). Tombol `destructive`/`outline`/`secondary`, `Input` dan pemicu `Select` memakai `shadow-xs` bawaan kit.
- **Gradien (daftar tertutup; selain ini permukaan polos):**
  - `--app-gradient`: latar aplikasi lewat kelas `bg-app` (`<html>`, layout auth, publik, pasien, top bar, sidebar ponsel). Titik rujukan `--background`.
  - `--primary-gradient`: isi tombol utama lewat `bg-primary-gradient` (titik tengah = `--primary`).
  - `--tab-strip-gradient`: pita tab pil lewat `bg-tab-strip`.
  - Gradien Tailwind `from-primary-soft to-brand-pink-soft` pada avatar inisial (`app-top-bar.tsx`, `patient-top-bar.tsx`).
  - **Gradien avatar dokter di kalender:** lima pasangan Tailwind `from-*-soft to-*-soft` dari token yang ada, dipilih deterministik menurut `doctor_id % 5` (satu konstanta di `components/assistant-calendar/`, kelas ditulis utuh agar terdeteksi Tailwind): (0) `from-primary-soft to-brand-pink-soft`, (1) `from-info-soft to-success-soft`, (2) `from-success-soft to-warning-soft`, (3) `from-warning-soft to-brand-pink-soft`, (4) `from-info-soft to-brand-pink-soft`. Inisial `--foreground` di atasnya (kontras ≥14:1: `--primary-soft` 15.27, `--info-soft` 15.62, `--success-soft` 16.24, `--warning-soft` 16.39, `--brand-pink-soft` 14.42). Hanya untuk avatar kolom dokter.
  - **`--unavailable-pattern`:** pola garis diagonal untuk blok "Tidak tersedia" dan "Cuti" di kalender asisten, lewat kelas `bg-unavailable` (`@utility` di `app.css`). Nilai: `repeating-linear-gradient(135deg, var(--border) 0 1px, var(--muted) 1px 12px)` (garis `--border` 1 px tiap 12 px = tiga langkah spasi); hanya variabel token yang sudah ada, tanpa hex. Pola bersifat dekoratif (garis `--border` di atas `--muted` 1.11:1): arti disampaikan **teks** kecil "Tidak tersedia" atau "Cuti" (`--muted-foreground` di atas `--muted` **6.91** ✔) dan `aria-label` blok. Dilarang dipakai di luar blok itu.
- **Kaca (`--glass`, `--glass-hover`, `--glass-border`)** hanya untuk: tombol menu sidebar, lonceng notifikasi dan bar atas layar detail gigi (odontogram, dengan `backdrop-blur`). Bottom nav pasien memakai `bg-card/90` dan `backdrop-blur-xl` (bukan token kaca).
- **Dilarang:** glow, garis dekoratif, gradien atau kaca di luar daftar di atas.
- Overlay di belakang dialog dan sheet: `--overlay` polos.
- Odontogram: permukaan wadah grafik memakai `--odo-surface-border` dan `--odo-surface-shadow` (§13), bukan `--border`.

## 9. Ikon

- Set: `lucide-react`, gaya garis (outline), stroke 1,5–2 (bawaan lucide 2).
- Ukuran: 16 px di dalam tombol, badge, teks dan ikon anak menu sidebar; 18 px di item sidebar ([03-layout-navigation-sidebar.md](03-layout-navigation-sidebar.md) §2.1); 20 px di bottom nav, tombol menu, lonceng dan kotak ikon netral.
- Warna: mengikuti teks di sebelahnya (`currentColor`). Ikon item menu aktif mengikuti `--foreground` (bukan `--primary`).
- **Kotak ikon netral:** kotak 40×40 px, `rounded-lg` 12 px (§7.3), latar `--muted`, ikon 20 px `--foreground`; boleh dipakai di kartu info dan daftar baris; **tidak boleh** berwarna-warni per kategori, dan tidak boleh di kartu angka (KPI).
  - **Pengecualian:** ikon kalender di depan "N janji temu" pada toolbar kalender asisten memakai kotak 40 px `rounded-lg` berlatar `--primary-soft` dengan ikon `--primary` (4.35:1, ≥3 untuk ikon). Satu warna aksen tetap (bukan per kategori) dan bukan kartu KPI.
- Ikon tanpa teks wajib punya `aria-label` dan tooltip ([06-accessibility.md](06-accessibility.md) §Nama aksesibel).

## 10. Gerak (motion)

- **Umum:** animasi bawaan komponen (sheet meluncur, dialog membesar atau memudar, dropdown/select/tooltip memudar, sidebar, skeleton berkedip, spinner) tetap. Token gerak dan dukungan `prefers-reduced-motion` tidak diterapkan ke animasi bawaan itu. Tidak ada animasi saat data polling berubah selain pergantian angka biasa.
- **Panel bertumpuk kalender asisten:** gerak panel (masuk dari kiri, panel lama terdorong ke kanan sisa sekitar 10%, tutup bergeser ke kiri sambil memudar, pergantian langkah wizard fade-keluar → kosong → fade-masuk tanpa skeleton) memakai `--motion-panel-duration` dan `--motion-panel-ease`, dan pergantian langkah wizard memakai `--motion-step-duration` 150 ms untuk tiap fade (§7.5). **Mengikuti `prefers-reduced-motion`:** preferensi "kurangi gerak" mematikan geser dan memudar (panel langsung muncul atau hilang; urutan dan fokus tidak berubah). Gerak lain di kalender (hover, garis waktu) tanpa animasi. Tampil-tidaknya "Daftarkan" dan aksi cepat saat hover adalah pergantian `opacity` tanpa transisi bertoken baru.
- **Stepper dan drag kalender:** crossfade, centang tergambar, garis mengisi (`--motion-stepper-*`, §7.5) dan drag (hantu, kotak kembali ke asal 200 ms `--motion-panel-ease`; geser sortable `@dnd-kit`) mengikuti `prefers-reduced-motion` (durasi 0). **Centang stepper tergambar:** satu `@utility stroke-draw` di akhir `resources/css/app.css` berisi `stroke-dasharray: 1`, `stroke-dashoffset: 1`, transisi `stroke-dashoffset` selama `var(--motion-stepper-duration)` dengan kurva `var(--motion-panel-ease)`, dan `&[data-drawn='true'] { stroke-dashoffset: 0 }`; dipakai pada path SVG ber-`pathLength=1`. Hanya `var()` token, tanpa nilai baru; penjaga token tidak mewajibkan daftar utilitas, sehingga tidak ada test token baru.
- **Odontogram:** gerak odontogram (transisi grafik, garis gusi tergambar, indikator pil meluncur, pergantian rahang/jenis gigi) **mengikuti `prefers-reduced-motion`** (blok `@media (prefers-reduced-motion: reduce)` di `odontogram.css`, fungsi `prefersReducedMotion` di `odontogram-transition.ts`). Kurva dan durasi bernama: `--odo-ease-enter`, `--odo-ease-move`, `--odo-ease-pop`, `--odo-ease-region`, `--odo-duration-panel` (tinggi panel detail gigi); `LAYOUT_MOTION_MS` 420 dan `MORPH_MS` 560 (`odontogram-transition.ts`). Nilai jeda dan cadangan: §14.
- Aturan gerak yang dikurangi untuk pengguna: [06-accessibility.md](06-accessibility.md) §Gerak yang dikurangi.

## 11. Breakpoint (default Tailwind v4)

| Nama | Lebar minimum | Perilaku utama |
|---|---|---|
| (dasar) | 0 | Ponsel: satu kolom, bottom nav pasien, sidebar petugas jadi menu sheet |
| `sm` | 640 px | Ponsel lebar. Paginasi Data Table tidak punya perilaku khusus di 640 px: di bawah 768 px baris bawah menampilkan "Halaman x dari y" dan tombol [‹] [›]; tombol « » baru mulai 768 px (`hidden md:inline-flex`, `data-table-pagination.tsx:25`); tanpa nomor halaman, tanpa elipsis, tanpa tulisan "Sebelumnya"/"Berikutnya" |
| `md` | 768 px | Tablet: dua kolom kartu, tabel 4–5 kolom (baris tabel 48 px, daftar dua baris di bawahnya); tombol pertama/terakhir paginasi « »; kalender dua bulan; kolom cari `md:w-96` |
| `lg` | 1024 px | Desktop: sidebar tampil, panel kanan booking tampil berdampingan |
| `xl` | 1280 px | Desktop lebar; menu bagian detail pasien menjadi menu tegak ([03-layout-navigation-tab.md](03-layout-navigation-tab.md) §7a) |
| `2xl` | 1536 px | Desktop sangat lebar; dipakai bar filter `staff/reports/index` satu baris |

Tiga lebar uji wajib: **390 px, 768 px, 1440 px** ([../06-testing.md](../06-testing.md) §Pola Browser).

**Breakpoint container `table`:** `--container-table: 35rem` (560 px) di `@theme` `resources/css/app.css` menghasilkan varian `@table:` (lebar kolom ≥ 560 px) dan `@max-table:`; dipakai hanya `ui/table` dan bagian Data Table yang mengikuti opsi `layout="container"` ([04-components/04-data-table.md](04-components/04-data-table.md)). Alasan nilai: tabel Asisten dan Undangan butuh 507–546 px; kolom `staff/assistants` = 336 px di layar 768 dan 1024 px, 464 px di 1280 px, 544 px di 1440 px, 560 px di sekitar 1472 px, 624 px di 1600 px. Tailwind v4 juga membuat utilitas `max-w-table` dari token ini; **tidak boleh dipakai untuk hal lain**. `staff/delegations` memakai ambang yang sama untuk empat tabelnya; tabel yang tidak muat di kolom 560 px tidak memerlukan token kedua.

## 12. Pemetaan ke CSS tema

`resources/css/app.css` memakai variabel shadcn dan `@theme` Tailwind v4.

1. `:root` berisi token §2–§5 dengan nama shadcn bila ada padanannya: `--background`, `--foreground`, `--card`, `--card-foreground`, `--popover`, `--popover-foreground`, `--primary`, `--primary-foreground`, `--secondary`, `--secondary-foreground`, `--muted`, `--muted-foreground`, `--accent`, `--accent-foreground`, `--destructive`, `--border`, `--input`, `--ring`, `--sidebar-*`. Token tambahan memakai nama di berkas ini (`--brand-pink`, `--primary-soft`, `--info-soft` dan seterusnya) dan didaftarkan di `@theme` agar menjadi kelas Tailwind (`bg-info-soft`, `text-info-foreground`).
2. Tidak ada blok `.dark` dan tidak ada kelas `dark:` di komponen.
3. **Format nilai warna:** token tema ditulis hex (netral, `--primary`, `--background`) atau oklch (brand pink, status, `--overlay`, `--white`). Warna hasil akhir dibuktikan di browser oleh `tests/Browser/DesignTokenTest.php`, yang membaca warna hasil hitung dan membandingkannya dengan hex di berkas ini (termasuk token oklch). Bila token diganti format, cek ulang kontras dengan hex di berkas ini sebagai acuan.
   - **Satu nama token per nilai:** `--card`, `--popover`, `--primary-foreground` = `var(--white)`; `--ring`, `--sidebar-primary` = `var(--primary)`; `--destructive` = `var(--danger-solid)`; `--neutral-foreground` berdiri sendiri. Penjaga: `resources/js/lib/design-tokens.test.tsx` (hex mentah di luar blok token dilarang; tanpa `dark:`).
   - Pemetaan peran: `--card-foreground`, `--popover-foreground`, `--secondary-foreground`, `--accent-foreground` = `--foreground`; `--destructive-foreground` = `--destructive` (dipakai kit sebagai warna teks merah di `alert` dan `dropdown-menu`, bukan teks di atas solid destructive: teks di atas solid memakai `--primary-foreground`; putih di atas `--destructive` = 4.83 ✔).
   - Sidebar: `--sidebar` transparan, `--sidebar-accent` = `--sidebar-hover`, `--sidebar-border` = `--border`, foreground sidebar = `--foreground`.
   - Kelas Tailwind: token tambahan didaftarkan di `@theme` sebagai `--color-*` (`bg-info-soft`, `text-danger-foreground`, `bg-brand-pink`, `bg-primary-soft`, `bg-tab-active`, `bg-glass`, `text-placeholder`, `border-rule`, `border-table-border`, `bg-sidebar-hover` dan seterusnya). Utilitas khusus: `bg-app`, `bg-primary-gradient`, `bg-tab-strip`, `bg-unavailable`, `stroke-draw`, `exact-glyphs` (`@utility` di `app.css`). `exact-glyphs` khusus kalender sesi asisten ([aturan muat](../domains/08-assistant-calendar/ui-calendar-grid.md#31-pita-sesi-rentang-waktu-sesi-di-kolom)). Radius dan bayangan tema didaftarkan di `@theme` (§7.3, §8).
   - Latar `html`: kelas `bg-app` di `@layer base` (`app.css`); `resources/views/app.blade.php` memasang `var(--background)` sebelum CSS dimuat. Bar loading Inertia memakai `var(--muted-foreground)`.
   - Variabel `--chart-1..5` kit tidak ada (tidak dipakai).
4. Font §6.1 didaftarkan sebagai `--font-sans`.
5. Token odontogram (`--odo-*`) tinggal di `resources/css/odontogram.css`, diimpor dari `app.css` (§13).
6. **Token kalender sesi asisten** didefinisikan di `resources/css/app.css` (bukan berkas CSS baru): `--now-line: var(--tab-active)` di `:root` dan `--color-now-line: var(--now-line)` di `@theme` (kelas `bg-now-line`, `border-now-line`); `--unavailable-pattern` di `:root` dan `@utility bg-unavailable` (isi hanya `var()`); `--calendar-hour-height: --spacing(20)`, `--calendar-label-value-columns: auto minmax(0, 1fr)`, `--motion-panel-duration`, `--motion-step-duration`, `--motion-stepper-duration`, `--motion-stepper-fill`, `--motion-drop-duration`, `--motion-panel-ease` di `:root` (`resources/css/app.css:244–257`). Mengikuti aturan "satu nama token per nilai": `--now-line` adalah alias `var(--tab-active)`, bukan hex baru. Penjaga `design-tokens.test.tsx` tidak boleh dilemahkan; token kalender baru menambah harapan keberadaan token dan alias ke berkas itu; `--slot-top` dan `--slot-height` tetap hanya variabel (tanpa hex atau piksel mentah). Token baru di luar daftar ini tidak ditambah tanpa persetujuan.

## 13. Token odontogram, 14. Nilai turunan dan pengecualian skala, 15. Kontrak cetak PDF

§13 (token `--odo-*` di `resources/css/odontogram.css`), §14 (nilai cadangan, jeda animasi dan ukuran arbitrer di kode yang bukan token resmi) dan §15 (kontrak cetak PDF netral bersama) ada di [02-design-tokens-khusus.md](02-design-tokens-khusus.md) (nomor bagian tetap).

## Hal terbuka

| Hal | Rujukan |
|---|---|
| Kontras teks putih di atas titik atas gradien tombol utama (3.95 ✘) dan gaya angka KPI (24 px/700 dan 30 px/600) | [OQ-126](../09-open-items.md#oq-126); §3, §6.2 |
| Kontras teks `--primary` (`#C94500`, `app.css:142`) di atas `--background` (`#DBE2DA`, `app.css:134`) 3.67, `--primary-soft` (`#FFF0E6`, `app.css:145`) 4.35 dan `--secondary` (`#F3F3F2`, `app.css:153`) 4.36, ketiganya di bawah 4.5:1; di ujung gradien latar 3.51–3.83 | [OQ-147](../09-open-items.md#oq-147); §2, §3 |
| Warna dan kontras cincin fokus keyboard (`--ring`) belum diputuskan | [OQ-148](../09-open-items.md#oq-148), dimiliki [06-accessibility.md](06-accessibility.md) §Kontras; nilai token sekarang di §4 |
| Kontras border tabel (`--table-border` 1.56) dan border input di atas `--background` (2.60) | [OQ-142](../09-open-items.md#oq-142); §4 |
| Porsi aksen 5% belum diukur ulang pada tema | [OQ-141](../09-open-items.md#oq-141); §2 |
| Kontras tema (ringkasan; rincian di [OQ-126](../09-open-items.md#oq-126), [OQ-142](../09-open-items.md#oq-142), dan [OQ-147](../09-open-items.md#oq-147)) | [OQ-40](../09-open-items.md#oq-40) |

## Keputusan & alasan

Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini.

- D-16 — keterbacaan menang atas kemiripan dengan gambar acuan bila bertentangan.
- D-17 — hanya mode terang, tanpa varian gelap dan tanpa halaman pengaturan tampilan. Alasan tidak tertulis.
- D-45 — warna bar loading Inertia = `var(--muted-foreground)`; alasan tidak tertulis.
- D-46, D-281 — merek berupa teks nama klinik tanpa kotak atau ikon; alasan: ikon bawaan starter kit adalah merek Laravel, bukan merek klinik.
- D-252 — tema hasil eksperimen (primer oranye `#C94500`, latar gradien, bayangan, kaca) adalah acuan; aturan keterbacaan (kontras, 44 px di ponsel, fokus keyboard, status = teks + warna) tetap. Alasan: keputusan user setelah memeriksa tampilan sendiri.
- D-273, D-275 — token `--table-border` menjadi satu warna garis semua tabel; alasan: garis perlu tampak di latar putih dan `--muted`, sedangkan `--border` terlalu pudar dan `--input` terlalu tegas. Kontrasnya di bawah 3:1 dicatat sebagai hal terbuka.
- D-300 — `SearchField` mempertahankan teks 16 px di semua lebar sesuai aturan isian ponsel (§6.2); alasan tidak tertulis.
- D-104 (butir 4) — tone status booking = konstanta `APPOINTMENT_STATUS_TONE` dan fungsi `appointmentStatusTone` di `components/sessions/session-options.ts`, bukan komponen badge milik booking; alasan tidak tertulis.
- D-114 — cincin fokus keyboard memakai warna `--ring` penuh (§4); warna dan kontras cincin fokus yang belum diputuskan dicatat di bagian Hal terbuka; alasan tidak tertulis.
- D-306, D-310 — token kalender sesi asisten (`--now-line`, `--unavailable-pattern`, `--calendar-*`, gerak panel) dipilih dari palet yang ada; alasan: `--danger-solid` berarti galat dan `--primary` berarti aksi, sehingga garis waktu memakai nilai gelap netral.
- D-312 — label stepper "LANGKAH n" berhuruf kapital, kotak ikon toolbar kalender berlatar `--primary-soft`, `--primary-active` sebagai teks, gradien avatar dokter; alasan: user meminta stepper sama persis dengan acuan.
- D-318 — pola "Tidak tersedia" memakai garis `--border` tiap 12 px; alasan: lebih lembut agar tidak bersaing dengan kotak janji temu.
- D-320, D-316 — token gerak stepper 200 ms dan pengisian 300 ms (alias panel), drop 200 ms (alias stepper); alasan: satu nama token per nilai.
- D-363 — peta tone kalender ditentukan per status, termasuk penimpaan untuk perawatan berjalan dan tidak hadir; alasan tidak tertulis (rincian di [../domains/08-assistant-calendar/ui-calendar-grid.md](../domains/08-assistant-calendar/ui-calendar-grid.md)).
- D-369 — garis waktu sekarang setinggi 1 px berada di belakang kotak agar tampak di sela kalender (§4 `--now-line`); alasan tidak tertulis.
- D-360..D-371 — kalender tanpa wadah per sesi (garis jam 1 px `--border`, kotak `rounded-sm`, garis sekarang 1 px); alasan tidak tertulis di sini (rincian di [../domains/08-assistant-calendar/ui-calendar-grid.md](../domains/08-assistant-calendar/ui-calendar-grid.md)).
- D-398 — huruf self-hosted, `font-display: swap`, preload subset latin saja, tata letak diukur setelah `document.fonts.ready`; alasan: privasi pasien, tetap jalan tanpa internet luar, dan pengukuran stabil karena huruf cadangan lebih lebar.
- D-467 — tetap WCAG 2.1 AA; empat kriteria WCAG 2.2 hanya usulan; alasan tidak tertulis.
- D-468 — prinsip brand ditulis sebagai tujuan keterbacaan dan rujukan token, bukan angka mandiri; sumber ditautkan per topik dengan titik acuan terbaru.
- D-473 — kontras teks di atas titik gradien tombol utama, kontras border tabel dan input, pengukuran gutter dan padding, penyeragaman tinggi tab dan gaya angka KPI dicatat sebagai hal terbuka; alasan: belum diputuskan atau belum diukur.
- D-474 — satu pemilik per topik: berkas ini pemilik nilai token; bila dokumen lain bertentangan, berhenti dan lapor, tidak ada urutan menang otomatis; alasan: user menilai dokumen yang tidak sinkron sebagai masalah serius.
- DL-46 — Plus Jakarta Sans; alasan: geometris, mudah dibaca, dan tanpa permintaan ke pihak ketiga.
- DL-47 — warna lewat token, status dibedakan, kontras dijaga; aksen pink tetap, sedangkan palet tema mengikuti D-252; alasan: warna harus membedakan informasi dari aksi utama dan mematuhi kontras.
- DL-52 — body 16 px, teks minimal 12 px, input ponsel 16 px, target sentuh minimal 44 px; alasan: pengguna termasuk lansia dan input 16 px mencegah zoom otomatis iOS.
- D-36 — titik pink dekoratif dikecualikan dari batas kontras karena selalu disertai penanda non-warna.
