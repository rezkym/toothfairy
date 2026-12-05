# Design 02 — Design Tokens (satu-satunya sumber nilai)

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; diselaraskan dengan tema D-252 pada 22 November 2026 (T12.8a); 24 November 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276]; 30 November 2026 — tinggi baris tabel [D-298], sel kalender dan penanda hari ini [D-299 i1, i3] (nilai token tidak berubah); 30 November 2026 — token kalender sesi asisten: `--now-line`, `--unavailable-pattern`, geometri `--calendar-*`, gerak panel `--motion-panel-*` [D-306, D-310 butir 3, 9, 10] (hanya dokumen; definisi CSS ditulis worker kalender); 30 November 2026 putaran 2 — warna kalender dan stepper, pengecualian label stepper kapital dan kotak ikon toolbar, gradien avatar dokter [D-312]; 1 Desember 2026 — kalender asisten v2: skala tetap `--calendar-hour-height` 80px (D-314), geometri pita dan kotak, token gerak stepper `--motion-stepper-duration`/`--motion-stepper-fill` (D-320), pola "Tidak tersedia" lebih lembut (D-318), celah panel 12px tanpa token baru (D-321) |
| Sumber | Tema UI hasil eksperimen `[D-252]` (nilai: `resources/css/app.css`, `resources/css/odontogram.css`), `main_dashboard_ui_reference.png` `[PNG]`, skill tasteskill bagian *app screens* `[TASTE]`, `[D-17]`, `[DL-46]`, `[DL-47]` (bagian yang tidak diganti D-252), `[DL-52]`, `[D-261]`, `[D-263]` |
| Aturan | **Nilai warna, ukuran huruf, radius, bayangan hanya boleh ditulis di file ini** dan di dua file CSS tema: `resources/css/app.css` (tema umum) dan `resources/css/odontogram.css` (token `--odo-*`, §13). Komponen memakai kelas Tailwind/variabel CSS, **tidak pernah** hex mentah [DL-47]. |

Semua angka kontras dihitung dengan rumus WCAG 2.1 (relative luminance), dibulatkan 2 desimal, dari hex yang dibuktikan di browser oleh `tests/Browser/DesignTokenTest.php` (dihitung ulang untuk tema D-252 pada T12.8a). Batas:

- **Teks:** ≥ 4.5:1.
- **Elemen UI dan ikon yang membawa arti** (border kontrol, cincin fokus, ikon status): ≥ 3:1. Pengecualian tercatat: titik pink dekoratif "belum dibaca"/"Hari ini" (1.96) karena artinya juga disampaikan tanpa warna [D-36].
- Pasangan yang berada **di bawah batas** ditandai ✘ dan `[TERBUKA]` di tabel; dokumen ini tidak memilih perbaikannya (§2).

## 1. Mode tampilan

**Hanya mode terang** [D-17]. Tidak ada variabel `.dark`, tidak ada halaman pengaturan tampilan, tidak ada toggle tema.

## 2. Warna brand dan aksi

Nilai ada di `app.css` `:root`; kolom Hex memakai hex yang diverifikasi `DesignTokenTest`.

| Token | Hex | Peran | Boleh | Dilarang | Kontras |
|---|---|---|---|---|---|
| `--primary` (= `--ring`, `--sidebar-primary`) | `#C94500` | Warna aksi utama | Isi tombol utama (lewat `--primary-gradient`, §8), tautan `Button` varian `link`, cincin fokus, tab/pil/ikon terpilih, titik indikator | Latar area luas | Putih di atasnya **4.84** ✔. Di atas putih **4.84** ✔, di atas `--muted` **4.52** ✔. Teks `--primary` di atas `--background` **3.67** ✘, di atas `--primary-soft` **4.35** ✘, di atas `--secondary` **4.36** ✘ `[TERBUKA]` |
| `--background` | `#DBE2DA` | Warna rujukan latar aplikasi; latar yang tampil adalah `--app-gradient` (§8) di `<html>` | Latar halaman, latar sidebar (`--sidebar` transparan) | Teks berwarna `--background` | `--foreground` di atasnya **12.87** ✔, `--muted-foreground` **5.61** ✔. Di ujung-ujung gradien (`#CFDFDB`…`#EEE3D5`): `--foreground` **12.33–13.43**, `--muted-foreground` **5.38–5.85** ✔; teks `--primary` **3.51–3.83** ✘ |
| `--brand-pink` | `#F3A2BE` | Aksen sekunder kecil | **Isian** bertuliskan teks gelap `--foreground`: penanda "Hari ini" di strip tanggal, titik notifikasi belum dibaca di panel lonceng (titik kecil tanpa teks = **pengecualian kontras** [D-36]: selalu disertai penanda non-warna — huruf tebal + teks tersembunyi "Belum dibaca", atau `aria-label` "Hari ini" + label tanggal) | Warna teks di atas putih (**1.96** ✘). Teks putih di atasnya (**1.96** ✘). Tombol | `--foreground` di atasnya **8.68** ✔ |
| `--brand-pink-soft` | `#FCE7EF` | Versi pucat pink | Latar kartu "Antrean hari ini" di portal pasien, badge "Baru", ujung gradien avatar (`from-primary-soft to-brand-pink-soft`), penanda permukaan bergalat di layar detail gigi, **penanda hari ini di kalender pemilih tanggal** (`components/ui/calendar.tsx:114`, `rounded-md bg-brand-pink-soft text-foreground`; isian bertuliskan teks gelap, bukan teks pink) [D-292 (4), D-299 i1] | Sebagai latar luas halaman | `--foreground` **14.42** ✔, `--muted-foreground` **6.29** ✔ |

- Penanda merek: **teks nama klinik saja, tanpa kotak atau ikon logo di kerangka mana pun** [D-46, D-281]. Kerangka publik (`layouts/public-layout.tsx`, `components/app-logo.tsx`) memakai teks `text-sm font-semibold` berwarna teks biasa; kotak `bg-sidebar-primary` dan ikon bawaan starter kit (`app-logo-icon.tsx`) dibuang [D-281]. Pink tidak dipakai di merek. [Hasil VERIFIKASI 24 Nov 2026: rujukan lama "tanda di logo" untuk pink tidak ada di kode]
- **Pembagian porsi** [TASTE §9.2]: latar aplikasi mendominasi, putih (lembar dan kartu) kedua, `--primary` dan pink bersama ≤ 5% (aksi dan penanda). Bila satu layar tampak "penuh oranye" atau "penuh pink", itu salah. `[VERIFIKASI]`: persentase ini adalah acuan lama dan belum diukur ulang pada tema D-252.
- Token yang dihapus dari kode (T12.1, D-252): `--brand-teal`, `--brand-mint`, `--primary-hover`, `--neutral-solid`, `--neutral-soft`, `--neutral-border`, `--sidebar-ring`. Hover tombol utama = `hover:brightness-95`, ditekan `active:brightness-90`.

## 3. Warna aksi turunan (status interaksi)

| Token | Hex | Pemakaian | Kontras |
|---|---|---|---|
| `--primary-active` | `#9A3400` | Titik gelap gradien tombol utama dan bayangan oranye (`--shadow-primary`) | Putih **7.33** ✔ |
| `--primary-soft` | `#FFF0E6` | Latar elemen terpilih yang tidak berupa tombol utama: baris antrean "Sedang Diperiksa", badge `brand`, ujung gradien avatar, tengah rentang terpilih di kalender pemilih tanggal (teks `--foreground`, bukan teks `--primary` yang di bawah 4.5:1; `components/ui/calendar.tsx`) [D-292 (4)] | `--foreground` **15.27** ✔, `--muted-foreground` **6.66** ✔, teks/ikon `--primary` **4.35** ✘ untuk teks, ✔ untuk ikon ≥3 `[TERBUKA]` |
| `--primary-active` sebagai **teks** [D-312 U4 (c)] (kelas `text-primary-active`; `--color-primary-active: var(--primary-active)` di `@theme`, ditulis pemilik `app.css`, §12 butir 6) | `#9A3400` | **Jam pada judul blok sesi** di kalender asisten (`04` §14.4) **[v2: pita tanpa judul, D-318; kini ikon status Menunggu/Sedang Diperiksa di kotak `--primary-soft`, `04` §14.5]** dan teks tautan kecil di atas `--primary-soft`, tempat `--primary` (4.35 ✘) tidak cukup | `--primary-soft` **6.58** ✔, putih **7.33** ✔ |
| Titik gradien tombol `#DA560F` / `#B93E00` | — | Atas / bawah `--primary-gradient` (§8); teks tombol berada di tengah | Putih di titik atas **3.95** ✘, di titik bawah **5.60** ✔; di titik tengah (`--primary`) **4.84** ✔ `[TERBUKA]` |

## 4. Warna netral

| Token (shadcn/Tailwind v4) | Hex | Pemakaian | Kontras |
|---|---|---|---|
| `--foreground` | `#1C1C1F` | Teks utama, judul, angka penting | Putih **17.00**, `--background` **12.87** ✔ |
| `--muted-foreground` | `#55555A` | Teks sekunder: deskripsi, meta, label tabel, keterangan di bawah field, placeholder `Input` | Putih **7.41**, `--background` **5.61**, `--muted` **6.91**, `--secondary` **6.68** ✔ |
| `--placeholder` | `#6B6B70` | Placeholder `Textarea` | Putih **5.30**, `--muted` **4.94** ✔ |
| `--card`, `--popover` (= `--white`) | `#FFFFFF` | Lembar konten, kartu, dialog, sheet, menu, input | — |
| `--muted` | `#F7F7F6` | "Sumur" di dalam kartu (kartu angka, baris key-value), latar input nonaktif | `--foreground` **15.86**, teks sekunder **6.91** ✔ |
| `--secondary` | `#F3F3F2` | Latar tombol sekunder lunak, chip netral | `--foreground` **15.31** ✔ |
| `--accent` (arti shadcn: latar hover) | `#F2F2F1` | Hover baris menu/daftar/tabel/tombol ghost | `--foreground` **15.18** ✔ |
| `--sidebar-hover` | `rgb(255 255 255 / 0.55)` | Hover item sidebar di atas latar gradien (putih translusen, bukan hex buram); item aktif memakai `--card` + `--shadow-soft` (`03` §2.1) | `[VERIFIKASI]` kontras tidak dihitung: latarnya gradien |
| `--border` | `#EBEBEA` | Tepi kartu/input nonaktif, pemisah seksi | Dekoratif (1.19 di putih, 1.11 di `--background`) — **bukan** satu-satunya penanda elemen interaktif |
| `--rule` | `#F1F1F0` | Garis antarbaris **daftar baris** (bukan tabel; `04` §7.2) | Dekoratif |
| `--table-border` (`border-table-border`) | `#CFCFCD` | Bingkai dan garis antar baris **semua tabel** (`ui/table`, `04` §7.1) [D-273, keputusan orchestrator K1] | Putih **1.56**, `--muted` **1.46**: jelas terlihat tetapi **di bawah 3:1** (1.4.11); dekoratif, struktur tabel juga disampaikan judul/sel/teks. Nilai satu-satunya yang dipilih karena `--border` (1.19) nyaris tak terlihat dan `--input` (3.44) terlalu tegas untuk garis tabel. `[TERBUKA D-275]` kontras 1.4.11 (≥3:1) belum dipenuhi; user dapat mengubah satu nilai ini di `app.css` dan di sini |
| `--input` | `#8A8A8F` | Border input, select, checkbox, radio, tombol outline | Putih **3.44** ✔; `--muted` **3.20** ✔; `--background` **2.60** ✘ (<3 bila kontrol tanpa latar putih) `[TERBUKA]` |
| Garis kiri Ringkasan pasien [D-342, Q11] | Tebal 4px (`border-l-4`) di atas `--muted` | Kunjungan: `border-l-input`. Pendaftaran: `warning` → `border-l-warning-solid`, `info` → `border-l-info-solid`, `brand`/`brand-solid` → `border-l-primary`, tone lain → `border-l-input`. Status pendaftaran selalu disertai badge berteks. | Kontras terhadap `--muted` dari nilai `app.css` (WCAG 1.4.11): `--warning-solid` **4.68:1**, `--info-solid` **4.82:1**, `--primary` **4.52:1**, `--input` **3.20:1**. |
| `--ring` | `#C94500` (= `--primary`) | Cincin fokus keyboard (2px, jarak 2px). Penerapan [D-114]: outline penuh `focus-visible:outline-solid outline-2 outline-offset-2 outline-ring` (jarak transparan, mengikuti latar apa pun); sama untuk tombol destructive dan field invalid | Putih **4.84** ✔; `--background` **3.67** ✔ (non-teks ≥3) |
| `--tab-active` | `#232227` | Latar *pill* tab aktif, teks putih | Putih **15.79** ✔ |
| `--neutral-foreground` | `#3A3A3F` | Teks badge `neutral` di atas `--muted` | **10.55** ✔ |
| `--overlay` | `oklch(0.2101 0.0318 264.66 / 0.4)` | Overlay di belakang dialog/sheet | — |
| `--now-line` [D-310 butir 3] (kelas `bg-now-line`, `border-now-line`) | alias `var(--tab-active)` = `#232227` | **Garis waktu sekarang** di kalender sesi asisten (garis **1px** selebar kolom di belakang kotak [D-369; dulu 2px], titik 8px di ujung kiri dekat sumbu jam) dan **latar bubble jam** (teks `--primary-foreground`, 12px/500 `tabular-nums`, `rounded-full`). Dipilih dari palet yang ada karena `--danger-solid` berarti galat (§5) dan `--primary` berarti aksi dan fokus (§2); nilai gelap netral terbaca di atas semua latar blok. Bukan penanda tunggal: bubble selalu berisi jam teks ("14.32") | Garis/titik di atas putih **15.79**, `--muted` **14.73**, `--info-soft` **14.51**, `--success-soft` **15.09**, `--warning-soft` **15.23**, `--danger-soft` **14.44**, `--primary-soft` **14.18**, `--background` **11.96** ✔ (non-teks ≥3). Teks putih di bubble **15.79** ✔ (≥4.5) |

> Catatan nama: di shadcn, `--accent` berarti **latar hover**, bukan warna aksen brand. Aksen brand memakai nama `--brand-pink` agar tidak tertukar [DL-47].

## 5. Warna status ("warna basic" — palet standar Tailwind) [BRAND, DL-47]

Setiap status (kecuali `neutral`) punya empat token: `-solid` (ikon, tombol destruktif, titik), `-soft` (latar badge/alert), `-foreground` (teks di atas `-soft`), `-border` (tepi alert, dekoratif). Nilainya tidak berubah oleh D-252 dan dibuktikan `DesignTokenTest`.

| Status | `-solid` | `-soft` | `-foreground` | `-border` | Kontras |
|---|---|---|---|---|---|
| `info` (biru) | `#2563EB` | `#EFF6FF` | `#1E40AF` | `#BFDBFE` | Teks di soft **8.01** ✔. Ikon solid di soft **4.75**, di putih **5.17** ✔ |
| `success` (hijau) | `#15803D` | `#F0FDF4` | `#166534` | `#BBF7D0` | Teks **6.81** ✔. Ikon di soft **4.79**, putih di atas solid **5.02** ✔ |
| `warning` (amber) | `#B45309` | `#FFFBEB` | `#92400E` | `#FDE68A` | Teks **6.84** ✔. Ikon di soft **4.84** ✔ |
| `danger` = `--destructive` (merah) | `#DC2626` | `#FEF2F2` | `#991B1B` | `#FECACA` | Teks **7.60** ✔. Putih di atas solid **4.83** ✔. Ikon di soft **4.41** ✔ (≥3) |
| `neutral` (abu) | — | `--muted` | `--neutral-foreground` `#3A3A3F` | — | Teks di atas `--muted` **10.55** ✔ |

- **Info memakai biru, bukan `--primary`**, supaya pesan informasi tidak tertukar dengan tombol/aksi utama [DL-47].
- `neutral` tidak punya token `-solid`/`-soft`/`-border` (dihapus saat T12.1; tidak ada pemakai); badge `neutral` = `bg-muted text-neutral-foreground`.
- Badge dan alert: latar `-soft` + teks `-foreground` (pola pucat-gelap) [TASTE §7.6]. **Tidak ada** badge saturasi penuh berteks putih, kecuali satu: status "Sedang Diperiksa" (lihat `04-components.md` §5).
- Warna **tidak pernah** menjadi satu-satunya pembawa arti; selalu ada teks [PRD §11.5].

## 6. Tipografi [DL-46, DL-52]

### 6.1 Font

| Item | Nilai |
|---|---|
| Keluarga | **Plus Jakarta Sans** (variable), satu keluarga untuk seluruh aplikasi |
| Cara muat | Self-host lewat paket npm `@fontsource-variable/plus-jakarta-sans`, di-import sekali di entry CSS/TS. Tidak ada request ke Google Fonts/Bunny (privasi pasien, tetap jalan tanpa internet luar) |
| Fallback | `ui-sans-serif, system-ui, sans-serif` |
| Ketebalan dipakai | 400 (teks), 500 (label, tombol), 600 (judul), 700 (hanya angka penting: nomor antrean, angka KPI) |
| Angka | `font-variant-numeric: tabular-nums` (kelas Tailwind `tabular-nums`) pada semua angka di tabel, kartu angka, nomor antrean, jam, sisa kuota |
| [VERIFIKASI saat M0] | Pastikan `tabular-nums` benar-benar membuat lebar digit sama pada Plus Jakarta Sans (bandingkan lebar "111" dan "888"). **Bila tidak**, ganti ke Inter (`@fontsource-variable/inter`) dan perbarui baris ini + DL-46. Cek juga font bawaan kit lalu hapus pemuatannya agar tidak ada dua font |

Hasil VERIFIKASI (MT-T0.9-03, 7 Nov 2026):

- Paket `@fontsource-variable/plus-jakarta-sans` 5.3.0 dipasang lewat npm (cara resmi Fontsource: https://fontsource.org/fonts/plus-jakarta-sans/install), di-import sekali di `resources/css/app.css`. Nama keluarga yang dideklarasikan paket adalah **`Plus Jakarta Sans Variable`**, jadi `--font-sans` = `'Plus Jakarta Sans Variable', ui-sans-serif, system-ui, sans-serif`.
- `tabular-nums` **bekerja** pada Plus Jakarta Sans: diukur di Chromium (Pest Browser) pada 16px, "111" = 28.8125px dan "888" = 28.8125px. Pembanding tanpa `tabular-nums`: "111" = 17.8125px, "888" = 30.15625px. Font **tidak** diganti ke Inter.
- Font bawaan kit "Instrument Sans" dimuat dari Bunny lewat opsi `fonts: [bunny(...)]` laravel-vite-plugin di `vite.config.ts` + direktif `@fonts` di `resources/views/app.blade.php`. Keduanya dihapus; di browser hanya keluarga `Plus Jakarta Sans Variable` yang terdeklarasi dan dimuat.
- Bukti: `tests/Browser/DesignTokenTest.php` (dua test DL-46).

**Aturan pemuatan huruf [D-398]:**

- **Self-hosted**: file huruf berasal dari paket `@fontsource-variable/plus-jakarta-sans` yang dibundel Vite; tidak ada CDN huruf.
- **`font-display: swap`** pada setiap `@font-face` (bawaan paket; dijaga `tests/Feature/Ui/FontPreloadTest.php`): teks langsung tampil dengan huruf cadangan lalu berganti saat huruf utama datang, tidak pernah disembunyikan.
- **Preload subset latin saja**: `resources/views/app.blade.php` memuat `<link rel="preload" as="font" type="font/woff2" crossorigin>` untuk `plus-jakarta-sans-latin-wght-normal.woff2`. URL-nya dari `Vite::asset()` (key manifest `node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2`), jadi sama dengan `url()` di CSS build dan file tidak terunduh dua kali. Atribut `crossorigin` wajib untuk preload huruf. Subset lain (latin-ext, vietnamese, cyrillic-ext) tidak di-preload; browser memuatnya lewat `unicode-range` hanya bila ada karakter yang membutuhkannya.
- **Tata letak diukur setelah huruf selesai dimuat**: test Browser yang membandingkan ukuran menunggu `document.fonts.ready` (dan memastikan huruf utama termuat) sebelum mengukur, karena huruf cadangan sistem lebih lebar dan bisa mengubah jumlah baris teks.

### 6.2 Skala (5 ukuran)

| Token | Ukuran / line-height | Berat | Tracking | Pemakaian |
|---|---|---|---|---|
| `text-title` | 24px / 32px (ponsel 20px / 28px) | 600 | -0.01em | `h1` halaman — satu per halaman |
| `text-section` | 20px / 28px | 600 | 0 | `h2` judul seksi besar, judul dialog/sheet |
| `text-card-title` | 16px / 24px | 600 | 0 | Judul kartu, judul seksi kecil di dalam tab ("Eligibility Overview" di PNG) |
| `text-body` | 16px / 24px | 400 | 0 | Teks isi, isian form, item menu pasien |
| `text-small` | 14px / 20px | 400–500 | 0 | Sel tabel, deskripsi kartu, meta, label field, tombol, item sidebar |
| `text-caption` | 12px / 16px | 500 | 0 | Badge, keterangan sumbu, cap waktu "terakhir diperbarui". **Batas bawah: tidak ada teks < 12px** |

**Selaras kode (D-237 butir 6):** nama kolom Token adalah istilah dokumen, bukan kelas CSS. Kode memakai kelas Tailwind (`text-2xl`, `text-xl`, `text-lg`, `text-base`, `text-sm`, `text-xs`); judul seksi `h2` di halaman saat ini umumnya `text-base` (16px) atau `text-lg` (18px), bukan 20px. Batas bawah 12px tetap berlaku.

Pengecualian angka dan ukuran (nilai dari kode):

- Nomor antrean di tabel antrean, angka laporan, dan angka antrean petugas: `text-2xl` 24px **700** `tabular-nums` (`components/queue/queue-columns.tsx`, `pages/staff/reports/index.tsx`, `pages/staff/queue/show.tsx`).
- Kartu angka dashboard petugas: `text-3xl` 30px **600** `tabular-nums`, rata kanan (`pages/staff/dashboard.tsx`). `[TERBUKA]` dua gaya angka KPI (24px/700 dan 30px/600) belum diputuskan satu.
- Nomor sedang dilayani/"Nomor Anda" di kartu "Antrean hari ini" portal pasien: 32px/40px **700** (`components/appointments/queue-today-card.tsx`).
- Odontogram: label 13px (`--odo-text-label`), judul panel kanan 28px (`--odo-text-title-lg`), judul panel probing 22px (`--odo-text-title-md`); token di §13, bukan skala umum [D-261, E2 MT-T12.6-03].

Aturan:

- Body 16px dipilih karena pengguna termasuk pasien lanjut usia [DL-52].
- Teks isian input **minimal 16px di ponsel** agar iOS tidak memperbesar layar saat input disentuh [DL-52].
- Huruf kapital semua hanya untuk singkatan (RM, NIK). Tidak ada label kecil huruf kapital berjarak lebar [TASTE]. **Satu pengecualian [D-312 U1]: label "LANGKAH n" di stepper wizard pemeriksaan** (`04` §15.2) berhuruf kapital seperti referensi, karena user meminta stepper sama persis referensi. Bentuknya: sumber teks "Langkah n" ditampilkan kapital lewat `uppercase`, `text-caption` 12px/500 `--muted-foreground`, **tanpa jarak huruf lebar** (tracking 0) dan tidak lebih kecil dari 12px; pembaca layar membaca "Langkah n". Tidak berlaku untuk label atau komponen lain (D-16 tetap).
- Rata kiri. Angka di tabel rata kanan.
- Satu baris teks paragraf maksimal ±75 karakter (kelas `max-w-prose` untuk teks panjang seperti teks persetujuan).

## 7. Spasi, ukuran, radius

### 7.1 Spasi (kelipatan 4px, skala bawaan Tailwind)

| Token | Desktop (≥1024px) | Tablet (768–1023px) | Ponsel (<768px) |
|---|---|---|---|
| Gutter halaman (jarak lembar ke tepi jendela) | kanan dan bawah 20px, kiri 4px dari sidebar | 16px | 8px |
| Padding lembar konten | 32px | 24px | 16px |
| Padding kartu | 20px | 20px | 16px |
| Jarak antarkartu / antarfield | 16px | 16px | 12px |
| Jarak antarseksi di dalam lembar | 32px | 32px | 24px |
| Jarak label → field | 8px | 8px | 8px |

Satu nilai jarak antarkartu dipakai horizontal dan vertikal [TASTE §4.1].

Sumber gutter dan padding lembar: `layouts/app/app-sidebar-layout.tsx` (`px-2 md:px-4 lg:pr-5 lg:pl-1`, lembar `p-4 md:p-6 lg:p-8`) dan `layouts/patient/patient-mobile-layout.tsx` (`px-2 md:px-4`, `p-4 md:p-6`) [D-252, D-257]. Lebar isi ponsel = lebar layar − 2 × (8 + 16) px. Padding kartu = default `ui/card` (`p-4 md:p-5`). Baris lain di tabel di atas tidak berubah oleh D-252 dan tidak diukur ulang di T12.8a `[VERIFIKASI]`.

### 7.2 Tinggi kontrol

| Elemen | Desktop | Ponsel |
|---|---|---|
| Tombol, input, select | 40px | 44px (target sentuh) |
| Tab *pill* | 40px | 44px di `staff/visits/show` dan `components/visits-history/patient-history-tabs.tsx` (`h-11 md:h-10`); 40px (`h-10`) di tiga tab lain: `patient-tabs`, `change-request-status-tabs`, `staff/schedules` (baris tab bisa digeser horizontal) `[TERBUKA]` (lihat `04` §1) |
| Pil dan pengalih odontogram | 32px (pil, ≥1024px), 40px (pengalih rahang dan jenis gigi) | 44px |
| Tombol ikon | 40×40px | 44×44px |
| Baris tabel satu baris [D-298] | 48px mulai 768px (`ui/table`, sel `md:h-12`) | di bawah 768px menjadi daftar dua baris, tinggi **minimal 64px** (`min-h-16`); **diukur pada baris (`tr`)**, bukan pada tautan atau tombol di dalamnya (lihat 04 §7.1) |
| Tombol aksi di baris tabel [D-297] | 32px mulai 768px (`h-11 md:h-8`) | 44px |
| Sel kalender pemilih tanggal [D-299 i3] | 36px (`--cell-size` = `--spacing(9)`, `components/ui/calendar.tsx:32`), di bawah tinggi kontrol 40px tetapi ≥24px (WCAG 2.2 AA 2.5.8) | 44px (`--spacing(11)`) |
| Tombol paginasi (`data-table-pagination`, `ICON_BUTTON_CLASS` `md:size-8`) [D-304 (4), D-297; diganti dari 40px D-294 oleh D-304; diselaraskan D-389] | 32px mulai 768px (`md:size-8`) | 44px (`size-11`) |
| Pemilih "Baris per halaman" (`data-table-per-page` [D-331]; ~~`data-table-info-bar`~~) | tetap 40px (tinggi bawaan kit Select, `md:data-[size=default]:h-10`; tanpa penimpaan tinggi di `data-table-per-page.tsx`) | 44px (`data-[size=default]:h-11`) |
| Baris daftar dua baris (ikon + judul + deskripsi, seperti PNG) | 64–72px | 64–72px |
| Item sidebar | 40px | — (diganti bottom nav / sheet) |
| Item bottom nav pasien | 56px tinggi bar | — |

### 7.3 Radius [PNG, D-252]

Radius bertingkat turun dari wadah ke isi. Nilai dasar: `--radius: 12px` (`app.css`).

| Token / kelas | Nilai | Pemakaian |
|---|---|---|
| `--radius-sheet` (`rounded-sheet`) | 28px | Lembar konten putih utama di ≥768px; di ponsel lembar `rounded-3xl` (24px) |
| `--radius-tab-strip` (`rounded-tab-strip`) | 22px | Pita tab pil (`bg-tab-strip`) |
| `rounded-2xl` (bawaan Tailwind) | 16px | Kartu (`ui/card`), dialog, toast, kartu legenda garis di layar detail gigi |
| `--radius-lg` = `--radius` (`rounded-lg`) | 12px | Alert, textarea, sheet (pemicu tutup) |
| `rounded-xl` (bawaan Tailwind) | 12px | Tombol `default` (`ui/button`). Sama dengan `rounded-lg`; pakai `rounded-lg` untuk kode baru [catatan E/A MT-T12.1-03] |
| `--radius-md` (`rounded-md`) | 10px | Input, select, tombol `sm`/`lg`, wadah menu dropdown dan daftar pilihan |
| `--radius-sm` (`rounded-sm`) | 8px | Item di menu dropdown dan daftar pilihan |
| `rounded-full` | 9999px | Badge, chip, tab pil, avatar, pil dan tombol bulat |

**Istilah dokumen → kelas:** "radius kontrol" di `04` dan `06` dibaca sebagai radius tombol/isian di tabel di atas (12px tombol `default`, 10px input/select), "radius kartu" = `rounded-2xl` 16px, "lembar" = `--radius-sheet` / `rounded-3xl`. Tidak ada variabel CSS bernama `--radius-card`, `--radius-control`, `--radius-chip`.

Rumus turunan (`@theme` kit, diverifikasi MT-T0.9-02 dan MT-T12.1-01): `--radius-lg: var(--radius)`, `--radius-md: calc(var(--radius) - 2px)`, `--radius-sm: calc(var(--radius) - 4px)`. `xl`, `2xl`, `3xl` tidak diturunkan kit sehingga memakai bawaan Tailwind v4 (12, 16, 24px). Dengan `--radius: 12px`: `rounded-lg` = `rounded-xl` = 12px.

Default `Card` = `rounded-2xl p-4 md:p-5 shadow-none` dengan `gap-4` (D-240 butir 2, T12.1-03). [Hasil VERIFIKASI 24 Nov 2026: kotak ikon netral (§9) 40×40px memakai `rounded-lg` (12px) dan `bg-muted` (mis. `resources/js/pages/staff/patients/show.tsx`, `resources/js/components/visits/visit-detail-header.tsx`); satu pengecualian `rounded-md` (10px) di `resources/js/components/schedules/exception-list.tsx`.] Rujukan lama "`--radius` 10px = kontrol" tidak berlaku lagi (D-252).

### 7.4 Geometri kalender sesi asisten [D-306, D-310 butir 8 dan 10; v2: D-313, D-314, D-318; tanpa wadah: D-360..D-371]

Semua ukuran dari skala spasi Tailwind (kelipatan 4px); tidak ada piksel mentah. Komponen: `design/04` §14.

| Token / kelas | Nilai | Pemakaian |
|---|---|---|
| `--calendar-hour-height` **[diganti D-314: `--spacing(20)` = 80px, skala tetap satu-satunya; ±8 jam terlihat di 1440×900]** (v1: = `--spacing(24)`, kelas `h-24`) | 96px per jam (v1) | Tinggi satu jam di sumbu; garis jam penuh `--table-border` 1px, garis setengah jam putus-putus `--rule`. Dipilih 96px agar sebuah kartu pasien (tinggi ≥44px, ponsel) dan header blok muat dalam sesi 1 jam |
| Lebar kolom sumbu jam | `w-14` (56px) | Label jam 12px `--muted-foreground` `tabular-nums` ("08.00") rata kanan |
| Lebar minimum kolom dokter | `min-w-64` (256px) | Di bawah itu bingkai kalender bergulir mendatar (D-310 butir 8); kolom pertama (sumbu jam) menempel |
| Lebar minimum kolom hari (Week) | `min-w-40` (160px) **[diganti F3, D-325: `min-w-36` (144px); 56 + 7 × 144 = 1064px muat di bingkai ±1102px pada 1440]** | 7 kolom bergulir mendatar di dalam bingkai di bawah 1440 (ponsel, tablet, desktop sempit) |
| Tinggi minimum kartu pasien **[diganti D-313/D-314: lihat "Kotak janji temu" di bawah]** | Hari `min-h-16` (64px); ringkas `min-h-29` (116px); keduanya `shrink-0` | Tinggi **deterministik per tampilan** (`CARD_UNITS`, dijaga test; `appointment-card.tsx:56-59`): kartu Hari dua baris ternyata 64px, bukan 56px (K putaran 6). `min-h-11` + `flex` default membuat kartu menyusut ke 44px di bingkai gulir flex sehingga baris kedua terpotong (V4 T2). Selalu ≥44px target sentuh |
| `--slot-hour-height` **[diganti D-314: tidak lagi dihitung dari sesi terpendek; bila dipertahankan, nilainya tetap `var(--calendar-hour-height)`; rumus di bawah tidak berlaku]** (variabel CSS **hasil hitung**, dipasang sekali di bingkai kalender lewat `style`; kelas `h-(--slot-hour-height)` untuk garis jam dan sumbu) | **Skala tinggi per jam tampilan [D-312 U6]:** `max(var(--calendar-hour-height), calc(var(--spacing) * <satuan> * 60 / <menit sesi terpendek yang tampil>))`; tanpa sesi = `var(--calendar-hour-height)` (96px). `<satuan>` = tinggi header blok + satu kartu + 2,5 (padding isi blok 2 + border 0,5), **deterministik per tampilan** (satuan skala spasi, 1 = 4px; `HEADER_UNITS` dan `CARD_UNITS` di `calendar-geometry.ts:19-20`): **Hari** header 15 (60px) + kartu 16 (64px) = **33,5** → sesi 30 menit = **268px/jam**; **ringkas** (Minggu, atau Hari bila ada sesi beririsan di kolom mana pun = kasus terburuk, `anyCompact`, `calendar-grid.tsx:88-93`) header 22 (88px) + kartu 29 (116px) = **53,5** → sesi 30 menit = **428px/jam** (hasil ukur K putaran 6). Angka lama "30 satuan, 240px/jam" (K putaran 5) diganti karena header dan kartu ternyata lebih tinggi dari perkiraan awal. ≥60 menit hampir selalu memakai 96px atau sedikit lebih. **Tanpa batas atas** (sesi 10 menit jauh lebih tinggi lagi): diterima orchestrator 1 Des 2026, jam tetap jujur dan sesi <30 menit jarang (`calendar-geometry.ts:42-58`). Satu skala untuk semua blok, sumbu, dan garis waktu |
| `--slot-top` dan `--slot-height` **[diganti D-314: hasil `menit × --calendar-hour-height ÷ 60` (80px tetap); kalimat "bukan lagi `--calendar-hour-height` langsung" di bawah hanya berlaku v1]** (variabel CSS **hasil hitung**, kelas `top-(--slot-top) h-(--slot-height)`) | hasil `menit × --slot-hour-height ÷ 60` (bukan lagi `--calendar-hour-height` langsung), ditulis lewat `style` | Posisi dan tinggi **blok sesi**, **blok Tidak tersedia**, **blok Cuti**, dan garis waktu sekarang. Satu-satunya nilai yang boleh lewat `style` di kalender (pengecualian `06-code-style.md` §C2, D-310 butir 10); tidak ada warna atau ukuran mentah |
| Radius **[diganti D-313: pita `rounded-lg` 12px, kotak `rounded-sm` 8px; lihat baris v2 di bawah]** | blok `rounded-lg` (12px), kartu pasien `rounded-lg`, bubble `rounded-full` (v1) | Sesuai §7.3 |
| **v2 [D-313, D-318] — diganti D-360/D-362:** pita sesi | latar `--muted`, garis kiri 2px `--border` (`border-l-2`), `rounded-lg` 12px, padding `p-1` (4px), label 16px (`h-4`, `text-xs`), jarak isi `gap-2` (8px) | `design/04` §14.4; aturan muat deterministik dari tinggi pita |
| **Lebar minimum nama kotak [D-375, angka D-377]** (konstanta `calendar-geometry.ts`, bukan token CSS) | `NAME_MIN_PX` 48 · huruf `text-xs` 5,6px + margin 4 · tepi kotak 62 + 9/angka · teks status terukur per status (53/62/101/58/42/64) + 6 · kotak menunggu 58/68, badge +100/+114, "Pindah jadwal" +83 · padding pita 4 · tombol teks sebaris + 8 (min. 24) | Aturan muat lebar `design/04` §14.4 langkah 7: urutan lipat (a) "+N" ringkas, (c) status seragam per sesi [D-378 (b); dulu per kotak], (d) lipat kotak, (e) ringkasan |
| **v2:** kotak janji temu dan kotak menunggu | tinggi `h-8` (32px) desktop, `min-h-11` (44px) ponsel; padding `px-2 py-1.5`; `rounded-sm` (8px; dulu dipilih konsentris dengan radius pita 12px − padding 4px, putaran 2 R2a T9; sejak D-360 sesi tanpa wadah dan radius, nilai 8px tetap); ikon 16px; titik status `size-1.5` (6px); kotak menunggu border **2px** putus-putus `--input` (`border-2 border-dashed`; "1.5px" tidak ada di skala Tailwind v4 dan nilai arbitrer dilarang, tafsiran K2 disetujui orchestrator, D-324); baris pending di panel daftar sesi juga **2px** putus-putus, seragam (R2-REVIEW R10, D-325; sebelumnya 1px) | `design/04` §14.5, §14.5a; ≥24px desktop (WCAG 2.2 AA 2.5.8), 44px target ponsel |
| **v2:** area "Daftarkan" [D-325] — **diganti D-367/D-371** (baris "Tanpa wadah" di bawah) | tinggi 24px (`h-6`) di sisa ruang pita; ponsel area sentuh 44px lewat `after:-inset-y-2.5` | `design/04` §14.4, §14.9 |
| **v2:** chip "+N pasien" — **diganti D-366** | tinggi 24px (`h-6`) desktop, 44px ponsel; **sebaris di kanan kotak terakhir** (D-325); `rounded-full`, latar `--card`, border `--border`, teks 12px/500 `--muted-foreground` | `design/04` §14.4 |
| **Tanpa wadah [D-360, D-361, D-362]:** grid dan sesi | garis jam **1px `--border`**, tanpa garis setengah jam; pembatas kolom 1px `--border`; wadah lajur `inset-x-0.5` + sesi `px-0.5` (kotak 4px dari pembatas dan antar-lajur); sesi **tanpa latar/garis/radius**, `py-1`, `gap-1` (4px); kepala `h-4` (16px). **Tanpa token baru** (semua kelas skala + token warna yang ada) | `design/04` §14.3, §14.4 |
| **Tanpa wadah [D-363, D-365]:** kotak | ukuran seperti v2 di atas; **satu radius `rounded-sm` (`--radius-sm` 8px)**, tidak lagi diturunkan dari radius pita; latar `-soft` peta kalender (`calendar-status.ts`), hover `ring-1 ring-input` | `design/04` §14.5, §14.5a |
| **Tanpa wadah [D-366, D-367, D-371]:** tombol teks dan slot | tombol teks "+N lainnya" `Button` ghost `h-4` (16px, `MORE_PX`), ponsel `h-11` atau setinggi kotak; slot "Daftarkan" `h-6` (24px, `SLOT_PX`) garis putus-putus 1px `--input`, ponsel `h-11` (44px nyata, tanpa `after:` yang menimpa kotak). Konstanta `calendar-geometry.ts`: `HEAD_PX` 16, `PADDING_PX` 8, `GAP_PX` 4, `BOX_PX` 32/44, `MORE_PX` 16/44, `SLOT_PX` 24/44 | `design/04` §14.4, §14.9 |
| **Tanpa wadah [D-369, D-370]:** garis sekarang dan celah | garis `h-px` `--now-line` di belakang kotak (sebelum sesi di DOM, tanpa z-index); blok Tidak tersedia/Cuti `inset-x-0` tanpa radius, label `pt-2` | `design/04` §14.6, §14.7 |
| **v2:** celah panel bertumpuk [D-321] | **12px = `--spacing(3)`** (kelas skala `3`, mis. geser tambahan `md:-translate-x-…` dari kelipatan skala); **tanpa token baru** (satu nilai skala spasi, dipakai satu tempat `panel-layer.tsx`) | `design/04` §16.2 |

### 7.5 Gerak panel bertumpuk [D-310 butir 9]

| Token | Nilai | Pemakaian |
|---|---|---|
| `--motion-panel-duration` | 300ms | Masuk, geser, dan tutup panel bertumpuk (V3 §2.5, terukur ±0,3 dtk) |
| `--motion-panel-ease` | `cubic-bezier(0.22, 1, 0.36, 1)` | Kurva keluar-lembut (nilai sama dengan `--odo-ease-enter` §13, tetapi token sendiri agar kalender tidak bergantung pada `odontogram.css`) |
| `--motion-step-duration` | 150ms | Pergantian langkah wizard: **setengah** `--motion-panel-duration`, karena pergantian terdiri dari fade keluar lalu fade masuk (2 × 150ms = 300ms, sesuai V3 yang terukur 0,4–0,5 dtk dan batas ≤0,5 dtk di `04` §15.5). Dipakai `exam-wizard-panel` lewat kelas `duration-(--motion-step-duration)`; geser panel tetap memakai `--motion-panel-duration`. Ditambahkan sebagai keputusan orchestrator 1 Des 2026 (dicatat sebagai bagian D-311), menjawab temuan P#4 (600ms tanpa token ini); `resources/css/app.css:246`, penjaga `resources/js/lib/design-tokens.test.tsx:232` |
| `--motion-stepper-duration` [D-320] | **200ms** | Crossfade lingkaran stepper (latar, border, warna ikon), centang tergambar (`stroke-dashoffset`), dan `scale` 0,92→1 lingkaran aktif; kurva `--motion-panel-ease`. Kelas `duration-(--motion-stepper-duration)` (A1 §5) |
| `--motion-stepper-fill` [D-320] | **300ms** = alias `var(--motion-panel-duration)` (aturan "satu nama token per nilai" §12 butir 3, penjaga `design-tokens.test.tsx`) | Pengisian garis penghubung stepper (`scaleX` 0→1, `origin-left`); kurva `--motion-panel-ease`. Total gerak Lanjut ±450ms dengan jeda antar-bagian (`design/04` §15.2) |
| `--motion-drop-duration` [D-316; putaran 2, R2a T7] | **200ms** = alias `var(--motion-stepper-duration)` (satu nama token per nilai) | Kotak kembali ke asal saat drag dibatalkan/dilepas di tujuan terlarang, dan `dropAnimation` `DragOverlay`; kurva `--motion-panel-ease`. **Aturan nilai JS:** `@dnd-kit` menerima durasi `dropAnimation` sebagai angka ms di JS, jadi K2 **membaca nilai token saat jalan** (`getComputedStyle(document.documentElement).getPropertyValue('--motion-drop-duration')`, diurai ke ms; `0` bila `prefers-reduced-motion: reduce`), bukan menulis angka 200; bila pembacaan gagal (mis. jsdom tanpa CSS), konstanta cadangan bernama di satu tempat dengan komentar yang menyebut token sumbernya `--motion-drop-duration` (`02` §7.5) |

**Reduced motion (v2):** token gerak tidak diubah lewat `@media (prefers-reduced-motion)` di `app.css` (pola yang sudah ada: panel dan wizard memakai kelas `motion-reduce:transition-none motion-reduce:animate-none` di komponen, `panel-layer.tsx:31`, `exam-wizard-panel.tsx:180`); stepper dan drag mengikuti pola kelas itu sehingga semua durasi menjadi 0.

## 8. Border, bayangan, permukaan, gradien, kaca

Nilai di `app.css` (`@theme` dan `:root`) [D-252].

- **Pemisah permukaan = border 1px `--border` ATAU beda warna latar ATAU bayangan lembut.** Kartu putih (`Card`) berborder `--border` dan **tanpa bayangan** (`shadow-none`); lembar konten tanpa border dengan `--shadow-sheet`.

| Token bayangan | Pemakaian |
|---|---|
| `--shadow-float` (`0 8px 24px rgb(17 24 39 / 0.12)`) | Yang melayang: sheet samping, dialog, toast, panel notifikasi, sheet menu navigasi ponsel |
| `--shadow-sheet` | Lembar konten utama (`rounded-sheet`) |
| `--shadow-soft` | Permukaan kecil yang diangkat: pil pengguna di top bar, tombol bulat top bar pasien, chip singkatan gigi, kartu kecil di layar detail gigi |
| `--shadow-tab` | Tab pil aktif di pita tab |
| `--shadow-glass` | Tombol kaca (tombol menu sidebar, lonceng) dan bar atas layar detail gigi |
| `--shadow-primary` | Tombol utama (`bg-primary-gradient`) dan kartu terpilih berlatar `--primary` di panel kondisi gigi |

- **Selaras kode:** menu dropdown dan daftar pilihan `Select` memakai bayangan bawaan Tailwind (`shadow-md`, submenu `shadow-lg`). Tombol `destructive`/`outline`/`secondary`, `Input`, dan pemicu `Select` memakai `shadow-xs` bawaan kit.
- **Gradien (daftar tertutup; selain ini permukaan polos):**
  - `--app-gradient` — latar aplikasi lewat kelas `bg-app` (`<html>`, layout auth/publik/pasien/top bar/sidebar ponsel). Titik rujukan `--background`.
  - `--primary-gradient` — isi tombol utama lewat `bg-primary-gradient` (titik tengah = `--primary`).
  - `--tab-strip-gradient` — pita tab pil lewat `bg-tab-strip`.
  - Gradien Tailwind `from-primary-soft to-brand-pink-soft` pada avatar inisial (`app-top-bar.tsx`, `patient-top-bar.tsx`).
  - **Gradien avatar dokter di kalender [D-312 U4 (b)]** — lima pasangan Tailwind `from-*-soft to-*-soft` dari token yang ada, dipilih **deterministik** menurut `doctor_id % 5` (satu konstanta di `components/assistant-calendar/`, kelas ditulis utuh agar terdeteksi Tailwind): (0) `from-primary-soft to-brand-pink-soft` (sama avatar top bar), (1) `from-info-soft to-success-soft`, (2) `from-success-soft to-warning-soft`, (3) `from-warning-soft to-brand-pink-soft`, (4) `from-info-soft to-brand-pink-soft`. Inisial `--foreground` di atasnya (kontras ≥14:1: `--primary-soft` 15.27, `--info-soft` 15.62, `--success-soft` 16.24, `--warning-soft` 16.39, `--brand-pink-soft` 14.42). Hanya untuk avatar kolom dokter.
  - **`--unavailable-pattern`** [D-310 butir 3] — pola garis diagonal untuk blok **"Tidak tersedia"** dan **"Cuti"** di kalender sesi asisten, lewat kelas `bg-unavailable` (`@utility` di `app.css`). Nilai: ~~`repeating-linear-gradient(135deg, var(--table-border) 0 1px, var(--muted) 1px 8px)` (garis 1px tiap 8px = dua langkah spasi)~~ **[diganti D-318, A1 #28]: `repeating-linear-gradient(135deg, var(--border) 0 1px, var(--muted) 1px 12px)` (garis `--border` 1px tiap 12px = tiga langkah spasi), lebih lembut agar tidak bersaing dengan kotak janji temu; garis `--border` di atas `--muted` 1.11:1 (dekoratif, arti tetap dari label teks kecil, D-370)**; **hanya variabel token yang sudah ada**, tanpa hex. Pola bersifat dekoratif (garis `--table-border` di atas `--muted` 1.46:1): arti disampaikan **teks** "Tidak tersedia"/"Cuti" (sejak D-370 label teks kecil tanpa chip, `--muted-foreground` di atas pola; dulu *chip* `bg-muted`) (`--muted-foreground` **6.91** ✔ di atas `--muted`; **4.75** ✔ bila bersinggungan dengan garis `--table-border`) dan `aria-label` blok. Dilarang dipakai di luar blok itu.
- **Kaca (`--glass`, `--glass-hover`, `--glass-border`)** hanya untuk: tombol menu sidebar, lonceng notifikasi, dan bar atas layar detail gigi (`odontogram`, dengan `backdrop-blur`). Bottom nav pasien memakai `bg-card/90` + `backdrop-blur-xl` (bukan token kaca).
- **Dilarang:** glow, garis dekoratif, gradien/kaca di luar daftar di atas [D-252].
- Overlay di belakang dialog/sheet: `--overlay` polos.
- Odontogram: permukaan wadah grafik memakai `--odo-surface-border` + `--odo-surface-shadow` (§13), bukan `--border`.

## 9. Ikon

- Set: `lucide-react` [KIT], gaya garis (outline), stroke 1.5–2 (bawaan lucide 2).
- Ukuran: 16px di dalam tombol/badge/teks dan ikon anak menu sidebar, 18px di item sidebar (`design/03` §2.1), 20px di bottom nav, tombol menu/lonceng, dan kotak ikon netral.
- Warna: mengikuti teks di sebelahnya (`currentColor`). Ikon item menu aktif mengikuti `--foreground` (bukan `--primary`) [T12.1-02, `design/03` §2.1].
- **Kotak ikon netral** (pola PNG "Eligibility Overview"):
  - kotak 40×40px, `rounded-lg` 12px (§7.3), latar `--muted`, ikon 20px `--foreground`;
  - boleh dipakai di kartu info dan daftar baris;
  - **tidak boleh** berwarna-warni per kategori, dan tidak boleh di kartu angka (KPI) [TASTE].
  - **Pengecualian [D-312 U4 (d)]:** ikon kalender di depan "N janji temu" pada toolbar kalender asisten memakai kotak 40px `rounded-lg` berlatar `--primary-soft` dengan ikon `--primary` (4.35:1 ≥3 untuk ikon). Satu warna aksen tetap (bukan per kategori) dan bukan kartu KPI.
- Ikon tanpa teks wajib punya `aria-label` dan tooltip.

## 10. Gerak (motion)

- **Umum [D-240 butir 1]:** token gerak dan dukungan `prefers-reduced-motion` **tidak diterapkan**. Animasi bawaan komponen (sheet meluncur, dialog membesar/memudar, dropdown/select/tooltip memudar, sidebar, skeleton berkedip, spinner) tetap. Tidak ada animasi saat data polling berubah selain pergantian angka biasa.
- **Token drag [D-316; putaran 2]:** `--motion-drop-duration` (200ms, alias `--motion-stepper-duration`, §7.5) untuk kotak kembali ke asal dan `dropAnimation`; mengikuti `prefers-reduced-motion` (0).
- **Pengecualian panel bertumpuk kalender asisten [D-310 butir 9]:** gerak panel (masuk dari kiri, panel lama terdorong ke kanan sisa ±10%, tutup bergeser ke kiri sambil memudar, pergantian langkah wizard fade-keluar → kosong → fade-masuk tanpa skeleton; V3 §2.5) memakai `--motion-panel-duration` dan `--motion-panel-ease` (§7.5; **pergantian langkah wizard memakai `--motion-step-duration` 150ms** untuk tiap fade, jadi keluar + masuk = 300ms, keputusan orchestrator 1 Des 2026, dicatat sebagai bagian D-311) dan **mengikuti `prefers-reduced-motion`**: preferensi "kurangi gerak" mematikan geser dan memudar (panel langsung muncul/hilang; urutan dan fokus tidak berubah). Gerak lain di kalender (hover, garis waktu) tanpa animasi. **Diperluas v2 [D-316, D-320]:** stepper wizard (crossfade, centang tergambar, garis mengisi; `--motion-stepper-*`, §7.5) dan drag (hantu, kotak kembali ke asal 200ms `--motion-panel-ease`; geser sortable `@dnd-kit`) juga mengikuti `prefers-reduced-motion` (durasi 0). Tampil-tidaknya "Daftarkan" dan aksi cepat saat hover adalah pergantian `opacity` tanpa transisi bertoken baru. **Centang stepper tergambar [D-320; `msg_cfac8d13ef19`, D-324]:** satu `@utility stroke-draw` di akhir `resources/css/app.css` berisi `stroke-dasharray: 1`, `stroke-dashoffset: 1`, transisi `stroke-dashoffset` selama `var(--motion-stepper-duration)` dengan kurva `var(--motion-panel-ease)`, dan `&[data-drawn='true'] { stroke-dashoffset: 0 }`; dipakai pada path SVG ber-`pathLength=1`. Hanya `var()` token, tanpa nilai baru; penjaga token tidak mewajibkan daftar utilitas, jadi tidak ada test token baru (P2-LAPORAN §5 no. 3).
- **Pengecualian odontogram [D-261 butir 1]:** gerak odontogram (transisi grafik, garis gusi tergambar, indikator pil meluncur, pergantian rahang/jenis gigi) **mengikuti `prefers-reduced-motion`**: preferensi "kurangi gerak" mematikan animasinya (blok `@media (prefers-reduced-motion: reduce)` di `odontogram.css`, fungsi `prefersReducedMotion` di `odontogram-transition.ts`). Kurva dan durasi bernama: `--odo-ease-enter`, `--odo-ease-move`, `--odo-ease-pop`, `--odo-ease-region`; `LAYOUT_MOTION_MS` 420, `MORPH_MS` 560 (`odontogram-transition.ts`).

## 11. Breakpoint [KIT — default Tailwind v4]

| Nama | Lebar minimum | Perilaku utama |
|---|---|---|
| (dasar) | 0 | Ponsel: satu kolom, bottom nav pasien, sidebar petugas jadi menu sheet |
| `sm` | 640px | Ponsel lebar; ~~paginasi Data Table menampilkan nomor halaman dan teks "Sebelumnya"/"Berikutnya" (di bawahnya "Halaman x dari y") [D-294]~~ **diganti D-304 (1):** tanpa nomor halaman, tanpa elipsis, tanpa tulisan "Sebelumnya"/"Berikutnya"; di bawah 768px baris bawah menampilkan "Halaman x dari y" dan tombol [‹] [›], tombol « » baru mulai 768px (`hidden md:inline-flex`, `data-table-pagination.tsx:25`); paginasi tidak punya perilaku khusus di 640px |
| `md` | 768px | Tablet: dua kolom kartu, tabel 4–5 kolom (baris tabel 48px, daftar dua baris di bawahnya [D-298]); tombol pertama/terakhir paginasi « » [D-304], kalender dua bulan, kolom cari `md:w-96` [D-291, D-292, D-294] |
| `lg` | 1024px | Desktop: sidebar tampil, panel kanan booking tampil berdampingan |
| `xl` | 1280px | Desktop lebar |
| `2xl` | 1536px | Desktop sangat lebar; dipakai bar filter `staff/reports/index` satu baris (keputusan user, D-210) |

Tiga lebar uji wajib: **390px, 768px, 1440px** (`08-testing.md`).

- **Breakpoint container `table` [D-330]:** `--container-table: 35rem` (560px) di `@theme` `resources/css/app.css` menghasilkan varian `@table:` (lebar kolom ≥560px) dan `@max-table:`; dipakai hanya `ui/table` dan bagian Data Table yang mengikuti opsi `layout="container"` (`design/04` §7.1a). Alasan nilai: tabel Asisten dan Undangan butuh 507–546px; kolom `staff/assistants` = 336px di layar 768 dan 1024px, 464px di 1280px, 544px di 1440px, 560px di ±1472px, 624px di 1600px. Tailwind v4 juga membuat utilitas `max-w-table` dari token ini; **tidak boleh dipakai untuk hal lain**. **[D-332]** Token tidak berubah: `staff/delegations` memakai ambang yang sama untuk empat tabelnya; tabel yang tidak muat di kolom 560px (Delegasi dokter 437px, Permintaan dokter 391px, Delegasi asisten 354px, Permintaan saya 389px setelah Field/Cabang/Alasan disembunyikan; sisa di kolom 560px 123/169/206/171px, koreksi R5 atas angka W5) tidak memerlukan token kedua.

## 12. Pemetaan ke CSS tema (M0; nilai tema diganti T12.1 [D-252])

`resources/css/app.css` kit memakai variabel shadcn + `@theme` Tailwind v4 [KIT]. Pekerjaan M0 (struktur tetap; **nilai** pada langkah 1 dan hasil verifikasi di bawah sudah diganti tema D-252, lihat §2–§5, §8; riwayat M0 dipertahankan hanya untuk pemetaan nama):

1. Isi `:root` dengan token §2–§5 di atas, dengan nama shadcn bila ada padanannya:
   - `--background`, `--foreground`, `--card`, `--card-foreground`, `--popover`, `--popover-foreground`;
   - `--primary`, `--primary-foreground`, `--secondary`, `--secondary-foreground`;
   - `--muted`, `--muted-foreground`, `--accent`, `--accent-foreground`;
   - `--destructive`, `--border`, `--input`, `--ring`, `--sidebar-*`.

   Token tambahan memakai nama di file ini (`--brand-pink`, `--primary-soft`, `--info-soft`, dst.) dan didaftarkan di `@theme` agar menjadi kelas Tailwind (`bg-info-soft`, `text-info-foreground`).
2. **Hapus blok `.dark`** dan semua kelas `dark:` di komponen kit [D-17].
3. Format nilai warna: token tema ditulis hex (netral, `--primary`, `--background`) atau oklch (brand pink, status, `--overlay`, `--white`). Warna hasil akhir dibuktikan di browser oleh `tests/Browser/DesignTokenTest.php`, yang membaca warna hasil hitung dan membandingkannya dengan hex di file ini (termasuk token oklch). Bila token diganti format, cek ulang kontras dengan hex di file ini sebagai acuan.
   - **Satu nama token per nilai:** `--card`, `--popover`, `--primary-foreground` = `var(--white)`; `--ring`, `--sidebar-primary` = `var(--primary)`; `--destructive` = `var(--danger-solid)`; `--neutral-foreground` berdiri sendiri. Penjaga: `resources/js/lib/design-tokens.test.tsx`.
   - Pemetaan peran: `--card-foreground`, `--popover-foreground`, `--secondary-foreground`, `--accent-foreground` = `--foreground`; `--destructive-foreground` = `--destructive` (dipakai kit sebagai warna teks merah di `alert` dan `dropdown-menu`, bukan teks di atas solid destructive: teks di atas solid memakai `--primary-foreground`; putih di atas `--destructive` = 4.83 ✔).
   - Sidebar: `--sidebar` transparan, `--sidebar-accent` = `--sidebar-hover`, `--sidebar-border` = `--border`, foreground sidebar = `--foreground`.
   - Kelas Tailwind: token tambahan didaftarkan di `@theme` sebagai `--color-*` (`bg-info-soft`, `text-danger-foreground`, `bg-brand-pink`, `bg-primary-soft`, `bg-tab-active`, `bg-glass`, `text-placeholder`, `border-rule`, `border-table-border`, `bg-sidebar-hover`, dst.). Utilitas khusus: `bg-app`, `bg-primary-gradient`, `bg-tab-strip`, dan (v2, D-320) `stroke-draw` (`@utility` di `app.css`; §10). Radius dan bayangan tema didaftarkan di `@theme` (§7.3, §8).
   - Latar `html`: kelas `bg-app` di `@layer base` (`app.css`); `resources/views/app.blade.php` memasang `var(--background)` sebelum CSS dimuat. Bar loading Inertia memakai `var(--muted-foreground)` [D-45].
   - Variabel `--chart-1..5` kit dihapus (tidak dipakai).
4. Daftarkan font §6.1 sebagai `--font-sans`.
5. Token odontogram (`--odo-*`) tinggal di `resources/css/odontogram.css`, diimpor dari `app.css` (§13).
6. **Token kalender sesi asisten [D-306, D-310, D-312; CSS sudah ditulis worker K di `resources/css/app.css`, 1 Des 2026; paragraf di bawah mempertahankan pembagian kepemilikan selama F1]. Pemilik selama F1 [R0 S2]: worker K memiliki `resources/css/app.css` (semua token baru di bawah, termasuk `--color-primary-active`) dan `resources/js/lib/design-tokens.test.tsx`; worker P tidak menyentuh keduanya.** P memakai **nama kelas/variabel persis seperti di `02` §7.5** (`--motion-panel-duration`, `--motion-panel-ease`, kelas turunannya) dan baru melihat hasilnya setelah cabang K digabung; sebelum itu P menguji perilaku (urutan, fokus, Esc) tanpa mengandalkan nilai gerak. semua didefinisikan di `resources/css/app.css` (bukan berkas CSS baru): `--now-line: var(--tab-active)` di `:root` + `--color-now-line: var(--now-line)` di `@theme` (kelas `bg-now-line`, `border-now-line`); `--unavailable-pattern` di `:root` + `@utility bg-unavailable` (isi hanya `var()`); `--calendar-hour-height: --spacing(24)`, `--motion-panel-duration`, **`--motion-step-duration`** (150ms, §7.5), `--motion-panel-ease` di `:root` (`resources/css/app.css:236-247`). Mengikuti aturan "satu nama token per nilai" (butir 3): `--now-line` adalah alias `var(--tab-active)`, bukan hex baru. **Penjaga** `resources/js/lib/design-tokens.test.tsx` (hex di luar blok token dilarang, tanpa `dark:`) tidak boleh dilemahkan; worker kalender menambah harapan keberadaan token baru dan alias `--now-line` ke berkas itu, dan nilai `--slot-top`/`--slot-height` tetap hanya variabel (tidak ada hex/piksel mentah). **v2 (1 Des 2026) [D-314, D-318, D-320]:** nilai token kalender v2 (`--calendar-hour-height: --spacing(20)`, `--unavailable-pattern` dengan `var(--border)` tiap 12px, `--motion-stepper-duration: 200ms`, `--motion-stepper-fill: var(--motion-panel-duration)` = 300ms) ditulis G0 di `resources/css/app.css` bersama dokumen ini; worker K2/P2 hanya memakai nama tokennya dan tidak menambah token tanpa `ask`.

## 13. Token odontogram (`resources/css/odontogram.css`) [D-252, D-261, D-263]

Semua nilai tinggal di blok `:root` `odontogram.css` (nilai dari eksperimen yang disetujui user; tidak ada hex di komponen odontogram di luar berkas itu). Warna lain di odontogram merujuk token tema (§2–§5). Kelas `odo-*` dan animasinya juga di berkas itu.

| Kelompok | Token → nilai | Pemakaian |
|---|---|---|
| Warna gigi (enamel) | `--odo-enamel-light` `#FBFAF6`, `--odo-enamel-mid` `#EBE5D8`, `--odo-enamel-shade` `#CDC3AE`, `--odo-enamel-side` `#5A4626` | Gradien mahkota gigi |
| Warna gigi (akar, leher, tepi) | `--odo-root-edge` `#D8C193`, `--odo-root-light` `#EFE0BF`, `--odo-root-center` `#F5EACF`, `--odo-root-mid` `#E1CDA4`, `--odo-root-edge-far` `#C9B183`, `--odo-cervical` `#EAD8B0`, `--odo-apex` `#9B7A43`, `--odo-fossa` `#B9AD96`, `--odo-groove` `#8C7A5C`, `--odo-tooth-edge` `#8C8170` | Akar, leher, ujung akar, alur/fosa, garis tepi gigi (ilustrasi anatomi, bukan penanda status) |
| Warna sementara | `--odo-pending` `#EF6B5E` | Seleksi sementara (draf belum diterapkan), berdenyut; `PENDING_COLOR` di `odontogram-style.ts`. `[VERIFIKASI]` kontras tidak dijadikan penanda tunggal: arti disampaikan teks. Di atas putih 3.03 |
| Teks | `--odo-text-label` 13px, `--odo-text-title-lg` 28px, `--odo-text-title-md` 22px | Label pil/pengalih, judul panel kanan layar detail, judul panel probing. Batas bawah 12px (§6.2) tetap |
| Permukaan | `--odo-surface-border` `#C4C4BF` (putih 1.75:1), `--odo-surface-shadow` | Batas dan bayangan wadah grafik (`odo-surface`); bukan satu-satunya penanda elemen interaktif; kontrol kecil memakai `--input` (3.44:1 di putih) |
| Bayangan gigi | `--odo-tooth-filter`, `--odo-tooth-filter-active` (halo putih), `--odo-tooth-filter-detail` | Bayangan gigi diam, disorot, dan tampak detail |
| Tata letak | `--odo-shared-columns` (`21.25rem minmax(0, 1fr)`), `--odo-probe-cell-height` (`clamp(28rem, calc(100svh - 14rem), 36rem)`), `--odo-probe-sheet-max-height` (`calc(100svh - 4.5rem)`), `--odo-sheet-tooth-mm` 5px, `--odo-detail-columns` (`3.5rem minmax(0, 1fr) minmax(17rem, 20rem)`), `--odo-detail-sticky-top` 4.75rem, `--odo-legend-columns` (`repeat(auto-fill, minmax(15rem, 1fr))`), `--odo-measured-sample-shadow` | Dipakai lewat kelas `lg:grid-cols-(--…)`, `h-(--…)`, dst. |
| Ukuran grafik (kembar konstanta TS) | `--odo-stack-gap` 0.6 (mm), `--odo-midline-pad` 0.6 (mm), `--odo-chip-slot` 18px, `--odo-flag-legend` 96px, `--odo-inner-pad` 16px, `--odo-flag-dot-gap` 3px | Sumber nilai = `arch-layout.ts`; kesamaan TS ↔ CSS dikunci `arch-layout.test.tsx` |
| Kurva animasi | `--odo-ease-enter` `cubic-bezier(0.22, 1, 0.36, 1)`, `--odo-ease-move` `cubic-bezier(0.4, 0, 0.2, 1)`, `--odo-ease-pop` `cubic-bezier(0.34, 1.56, 0.64, 1)`, `--odo-ease-region` `cubic-bezier(0.2, 0.9, 0.3, 1.15)` | §10 |

- **Atribut `style` untuk variabel `--odo-*` [D-261 butir 2]:** nilai hasil hitung geometri/urutan animasi (`--odo-mm`, `--odo-line-k`, `--odo-band-at`, `--odo-region-opacity`, `--odo-delay`, `--odo-i`, `--odo-line-room`, `--odo-detail-mm`, lebar/jarak turunannya) boleh dipasang lewat `style`; nilai tetapnya tetap token/konstanta bernama. Warna kondisi gigi: `--condition-color` (D-228). **Diperluas [D-278 butir 4]:** `style` juga boleh memuat properti langsung hasil hitungan, ukuran terukur, atau warna dari data: `fill` (warna kondisi dari data, `tooth-art-body.tsx`), `opacity` (`tooth-scale.tsx`), `height` (`animated-height.tsx`), dan `strokeWidth` (`tooth-detail-scale.tsx`); tetap tanpa warna atau ukuran mentah yang ditulis langsung (aturan: `06-code-style.md` §C2).
- **Ukuran tombol gigi dan penanda warna:** lihat `04` §12 [D-263].
- `[TERBUKA]` Container query `@min-[17.5rem]/inspector` (`tooth-inspector-style.ts`) belum bisa menjadi token (CSS tidak menerima variabel di query); menunggu keputusan bila ingin nol nilai arbitrer (catatan E2).
