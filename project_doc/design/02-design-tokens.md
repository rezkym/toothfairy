# Design 02 — Design Tokens (satu-satunya sumber nilai)

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026 |
| Sumber | Warna brand dari user `[BRAND]`, `main_dashboard_ui_reference.png` `[PNG]`, skill tasteskill bagian *app screens* `[TASTE]`, keputusan `[D-16]`, `[D-17]`, usulan `[DL-46]`, `[DL-47]`, `[DL-52]` |
| Aturan | **Nilai warna, ukuran huruf, radius, bayangan hanya boleh ditulis di file ini** dan di satu file CSS tema aplikasi (`resources/css/app.css`). Komponen memakai kelas Tailwind/variabel CSS, **tidak pernah** hex mentah [DL-47]. |

Semua angka kontras dihitung dengan rumus WCAG 2.1 (relative luminance), dibulatkan 2 desimal. Batas:

- **Teks:** ≥ 4.5:1.
- **Elemen UI dan ikon yang membawa arti** (border kontrol, cincin fokus, ikon status): ≥ 3:1. Pengecualian tercatat: titik pink dekoratif "belum dibaca"/"Hari ini" (1.96) karena artinya juga disampaikan tanpa warna [D-36].

## 1. Mode tampilan

**Hanya mode terang** [D-17]. Tidak ada variabel `.dark`, tidak ada halaman pengaturan tampilan, tidak ada toggle tema.

## 2. Warna brand [BRAND]

| Token | Hex | Peran | Boleh | Dilarang | Kontras |
|---|---|---|---|---|---|
| `--brand-teal` = `--primary` | `#007599` | Warna aksi utama | Isi tombol utama (teks putih), link, cincin fokus, tanggal/sesi terpilih, ikon aktif menu | Latar area luas (header/sidebar teal) | Putih di atasnya **5.24** ✔. Di atas putih **5.24** ✔. Di atas `--background` **4.90** ✔ |
| `--brand-mint` = `--background` | `#F0F9F8` | Latar seluruh halaman (polos, tanpa gradasi [D-16]) | Latar halaman, latar sidebar | Teks berwarna mint | Teks utama di atasnya **16.57** ✔ |
| `--brand-pink` | `#F3A2BE` | Aksen sekunder (sentuhan hangat brand) | **Isian** bertuliskan teks gelap `--foreground`: tanda di logo, penanda "Hari ini" di strip tanggal, sorotan nomor antrean sedang dilayani, titik notifikasi belum dibaca di panel lonceng (titik kecil tanpa teks = **pengecualian kontras** [D-36]: selalu disertai penanda non-warna — huruf tebal + teks tersembunyi "Belum dibaca", atau `aria-label` "Hari ini" + label tanggal) | Warna teks di atas putih (**1.96** ✘). Teks putih di atasnya (**1.96** ✘). Tombol | Teks gelap di atasnya **9.06** ✔ |
| `--brand-pink-soft` | `#FCE7EF` | Versi pucat pink | Latar kartu "nomor sedang dilayani" di portal pasien | Sebagai latar luas halaman | Teks gelap **15.05** ✔, teks sekunder **6.41** ✔ |

**Pembagian porsi** [TASTE §9.2]: mint ±70% layar (latar), putih ±25% (lembar & kartu), teal dan pink bersama ≤ 5% (aksi dan penanda). Bila satu layar tampak "penuh teal" atau "penuh pink", itu salah.

## 3. Warna teal turunan (status interaksi)

| Token | Hex | Pemakaian | Kontras |
|---|---|---|---|
| `--primary-hover` | `#00627F` | Tombol utama saat hover | Putih **6.88** ✔ |
| `--primary-active` | `#005068` | Tombol utama saat ditekan | Putih **8.95** ✔ |
| `--primary-soft` | `#E0F2F6` | Latar elemen terpilih yang tidak berupa tombol utama: kartu sesi terpilih, baris antrean "baru saja didaftarkan", chip dokter terpilih (meniru slot teal muda di MP4) | Teks utama **15.38** ✔, teks sekunder **6.55** ✔, teks/ikon teal **4.55** ✔ |

## 4. Warna netral

| Token (shadcn/Tailwind v4) | Hex | Pemakaian | Kontras |
|---|---|---|---|
| `--foreground` | `#111827` | Teks utama, judul, angka penting | Putih **17.74**, mint **16.57** ✔ |
| `--muted-foreground` | `#4B5563` | Teks sekunder: deskripsi, meta, label tabel, keterangan di bawah field | Putih **7.56**, mint **7.06**, `--muted` **6.95** ✔ |
| `--placeholder` | `#6B7280` | **Hanya** placeholder di dalam input berlatar putih | Putih **4.83** ✔ (di `--muted` 4.45 ✘ → jangan dipakai di sana) |
| `--card`, `--popover` | `#FFFFFF` | Lembar konten, kartu, dialog, sheet, menu, input | — |
| `--muted` | `#F3F6F6` | "Sumur" di dalam kartu (baris key-value seperti panel ringkasan di MP4), latar input nonaktif | Teks sekunder **6.95** ✔ |
| `--secondary` | `#EEF4F4` | Latar tombol sekunder lunak, chip netral | Teks utama **15.95**, teal **4.72** ✔ |
| `--accent` (arti shadcn: latar hover) | `#EEF4F4` | Hover baris menu/daftar/tombol ghost | Sama dengan `--secondary` |
| `--sidebar-hover` | `#E4F0EF` | Hover item sidebar di atas latar mint | Teks utama **15.21** ✔ |
| `--border` | `#E3EAE9` | Tepi kartu/lembar, pemisah seksi (border 1px lembut seperti PNG) | Dekoratif (1.22 di putih, 1.14 di mint) — **bukan** satu-satunya penanda elemen interaktif |
| `--rule` | `#EEF3F2` | Garis antarbaris tabel/daftar | Dekoratif |
| `--input` | `#7E8C8B` | Border input, select, checkbox, radio, tombol outline | Putih **3.49**, mint **3.26** ✔ (≥3:1 agar kotak isian terlihat jelas) |
| `--ring` | `#007599` | Cincin fokus keyboard (2px, jarak 2px). Penerapan [D-114]: outline penuh `focus-visible:outline-solid outline-2 outline-offset-2 outline-ring` (jarak transparan, mengikuti latar apa pun); sama untuk tombol destructive dan field invalid | **5.24** ✔ |
| `--tab-active` | `#111827` | Latar *pill* tab aktif (meniru PNG), teks putih | Putih **17.74** ✔ |

> Catatan nama: di shadcn, `--accent` berarti **latar hover**, bukan warna aksen brand. Aksen brand memakai nama `--brand-pink` agar tidak tertukar [DL-47].

## 5. Warna status ("warna basic" — palet standar Tailwind) [BRAND, DL-47]

Setiap status punya empat token: `-solid` (ikon, tombol destruktif, titik), `-soft` (latar badge/alert), `-foreground` (teks di atas `-soft`), `-border` (tepi alert, dekoratif).

| Status | `-solid` | `-soft` | `-foreground` | `-border` | Kontras |
|---|---|---|---|---|---|
| `info` (biru) | `#2563EB` | `#EFF6FF` | `#1E40AF` | `#BFDBFE` | Teks di soft **8.01** ✔. Ikon solid di soft **4.75**, di putih **5.17** ✔ |
| `success` (hijau) | `#15803D` | `#F0FDF4` | `#166534` | `#BBF7D0` | Teks **6.81** ✔. Ikon di soft **4.79**, putih di atas solid **5.02** ✔ |
| `warning` (amber) | `#B45309` | `#FFFBEB` | `#92400E` | `#FDE68A` | Teks **6.84** ✔. Ikon di soft **4.84** ✔ |
| `danger` = `--destructive` (merah) | `#DC2626` | `#FEF2F2` | `#991B1B` | `#FECACA` | Teks **7.60** ✔. Putih di atas solid **4.83** ✔. Ikon di soft **4.41** ✔ (≥3) |
| `neutral` (abu) | `#4B5563` | `#F3F6F6` | `#374151` | `#E3EAE9` | Teks **9.48** ✔ |

- **Info memakai biru, bukan teal**, supaya pesan informasi tidak tertukar dengan tombol/aksi utama [DL-47].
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

Pengecualian angka (tetap memakai skala di atas, hanya beratnya):

- Nomor antrean besar dan angka KPI memakai `text-title` 24px **700** `tabular-nums`.
- Nomor sedang dilayani di portal pasien boleh 32px/40px 700. Ini satu-satunya ukuran di atas 24px.

Aturan:

- Body 16px dipilih karena pengguna termasuk pasien lanjut usia [DL-52].
- Teks isian input **minimal 16px di ponsel** agar iOS tidak memperbesar layar saat input disentuh [DL-52].
- Huruf kapital semua hanya untuk singkatan (RM, NIK). Tidak ada label kecil huruf kapital berjarak lebar [TASTE].
- Rata kiri. Angka di tabel rata kanan.
- Satu baris teks paragraf maksimal ±75 karakter (kelas `max-w-prose` untuk teks panjang seperti teks persetujuan).

## 7. Spasi, ukuran, radius

### 7.1 Spasi (kelipatan 4px, skala bawaan Tailwind)

| Token | Desktop (≥1024px) | Tablet (768–1023px) | Ponsel (<768px) |
|---|---|---|---|
| Gutter halaman (jarak lembar ke tepi jendela) | 24px | 16px | 0 (lembar penuh layar) |
| Padding lembar konten | 32px | 24px | 16px |
| Padding kartu | 20px | 20px | 16px |
| Jarak antarkartu / antarfield | 16px | 16px | 12px |
| Jarak antarseksi di dalam lembar | 32px | 32px | 24px |
| Jarak label → field | 8px | 8px | 8px |

Satu nilai jarak antarkartu dipakai horizontal dan vertikal [TASTE §4.1].

### 7.2 Tinggi kontrol

| Elemen | Desktop | Ponsel |
|---|---|---|
| Tombol, input, select | 40px | 44px (target sentuh) |
| Tab *pill* | 40px | 40px (baris tab bisa digeser horizontal) |
| Tombol ikon | 40×40px | 44×44px |
| Baris tabel satu baris | 48px | menjadi daftar dua baris (lihat 04 §7) |
| Baris daftar dua baris (ikon + judul + deskripsi, seperti PNG) | 64–72px | 64–72px |
| Item sidebar | 40px | — (diganti bottom nav / sheet) |
| Item bottom nav pasien | 56px tinggi bar | — |

### 7.3 Radius [PNG]

Radius bertingkat turun dari wadah ke isi:

| Token | Nilai | Pemakaian |
|---|---|---|
| `--radius-sheet` | 24px | Lembar konten putih utama (PNG) |
| `--radius-card` | 16px | Kartu, dialog, sheet samping, panel |
| `--radius-control` | 10px | Tombol, input, select, item sidebar, kotak ikon netral |
| `--radius-chip` | 9999px | Badge, chip dokter, tab *pill*, avatar |

**Selaras kode (D-237 butir 6):** empat nama di kolom Token adalah istilah dokumen, bukan variabel CSS. Di kode: lembar = `rounded-3xl`, kartu/dialog/sheet = `rounded-2xl`, kontrol = `rounded-lg` (10px dari `--radius`), chip/badge/avatar = `rounded-full`. Rujukan `--radius-card`/`--radius-control` di `04-components.md` dan `06-screens.md` dibaca dengan arti yang sama.

shadcn memakai satu variabel dasar `--radius`. Set `--radius: 10px` (= kontrol). Turunan mengikuti rumus kit. Kartu dan lembar memakai kelas radius eksplisit (`rounded-2xl` = 16px, `rounded-3xl` = 24px).

Hasil VERIFIKASI rumus radius (MT-T0.9-02, 7 Nov 2026):

- `@theme` kit hanya menurunkan tiga ukuran: `--radius-lg: var(--radius)`, `--radius-md: calc(var(--radius) - 2px)`, `--radius-sm: calc(var(--radius) - 4px)`. Dengan `--radius: 10px` hasilnya `rounded-lg` = 10px, `rounded-md` = 8px, `rounded-sm` = 6px.
- `xl`, `2xl`, `3xl` **tidak** diturunkan kit, jadi memakai bawaan Tailwind v4: `rounded-xl` = 12px, `rounded-2xl` = 16px, `rounded-3xl` = 24px.
- Nilai `--radius` kit sebelumnya `0.625rem`, yang sama dengan 10px. Jadi ukuran sudut tidak berubah, hanya ditulis dalam px.
- Catatan untuk microtask komponen berikutnya (tidak diubah di MT-T0.9-02): komponen kit masih memakai `rounded-md` (8px) di tombol dan `rounded-xl` (12px) di `Card`. Nilai itu berbeda dari `--radius-control` (10px) dan `--radius-card` (16px).

  **Pembaruan MT-T10.0-02 [D-240]:** default `Card` kini `rounded-2xl` (16px), `p-4 md:p-5`, dan `shadow-none`, sesuai token kartu. Kedua pemakai sudah menimpa dengan nilai yang sama sebelum perubahan; tampilannya tetap. Catatan tombol di atas tetap berlaku.

## 8. Border, bayangan, permukaan

- **Pemisah permukaan = border 1px `--border` ATAU beda warna latar.** Tidak keduanya ditambah bayangan [TASTE §9.4].
- **Bayangan hanya untuk yang melayang**: dropdown/menu, popover, tooltip, dialog, sheet samping, toast. Nilai tunggal `--shadow-float: 0 8px 24px rgb(17 24 39 / 0.12)`. Kartu diam **tanpa bayangan**.
- **Selaras kode (D-237 butir 6):** sheet dan toast memakai `--shadow-float`; menu dropdown dan daftar pilihan `Select` memakai bayangan bawaan Tailwind (`shadow-md`, submenu `shadow-lg`). Tombol berisi (`default`/`destructive`/`secondary`/`outline`), `Input`, dan pemicu `Select` masih memakai `shadow-xs` bawaan kit.
- **Dilarang:** gradasi di latar/tombol/kartu/teks [D-16, TASTE], efek kaca/blur, glow, garis dekoratif.
- Overlay di belakang dialog/sheet: `rgb(17 24 39 / 0.40)` polos.

## 9. Ikon

- Set: `lucide-react` [KIT], gaya garis (outline), stroke 1.5–2 (bawaan lucide 2).
- Ukuran: 16px di dalam tombol/badge/teks, 20px di sidebar, bottom nav, dan kotak ikon netral.
- Warna: mengikuti teks di sebelahnya (`currentColor`). Ikon menu aktif berwarna `--primary`.
- **Kotak ikon netral** (pola PNG "Eligibility Overview"):
  - kotak 40×40px, radius `--radius-control`, latar `--muted`, ikon 20px `--foreground`;
  - boleh dipakai di kartu info dan daftar baris;
  - **tidak boleh** berwarna-warni per kategori, dan tidak boleh di kartu angka (KPI) [TASTE].
- Ikon tanpa teks wajib punya `aria-label` dan tooltip.

## 10. Gerak (motion)

**Selaras kode (D-237 butir 6):** tiga token ini belum dibuat di `app.css`; komponen memakai durasi Tailwind (mis. `duration-150`, `duration-200`, `duration-300`). Aturan `prefers-reduced-motion` di bawah **belum diterapkan di kode** (per 16 Nov 2026); tercatat OQ-34.

| Token | Nilai | Pemakaian |
|---|---|---|
| `--duration-fast` | 150ms | Hover, tekan, fokus |
| `--duration-base` | 200ms | Buka/tutup dialog, sheet, dropdown, toast |
| `--ease-out` | `cubic-bezier(0.2, 0, 0, 1)` | Semua transisi masuk |

- Hanya `opacity` dan `transform`. Tidak ada animasi saat data polling berubah selain pergantian angka biasa (agar tidak mengganggu dan tidak memindah fokus [PRD §11.5]).
- `@media (prefers-reduced-motion: reduce)`: transisi menjadi instan (hanya opacity).

## 11. Breakpoint [KIT — default Tailwind v4]

| Nama | Lebar minimum | Perilaku utama |
|---|---|---|
| (dasar) | 0 | Ponsel: satu kolom, bottom nav pasien, sidebar petugas jadi menu sheet |
| `sm` | 640px | Ponsel lebar |
| `md` | 768px | Tablet: dua kolom kartu, tabel 4–5 kolom |
| `lg` | 1024px | Desktop: sidebar tampil, panel kanan booking tampil berdampingan |
| `xl` | 1280px | Desktop lebar |
| `2xl` | 1536px | Desktop sangat lebar; dipakai bar filter `staff/reports/index` satu baris (keputusan user, D-210) |

Tiga lebar uji wajib: **390px, 768px, 1440px** (`08-testing.md`).

## 12. Pemetaan ke CSS tema (dikerjakan di tiket M0)

`resources/css/app.css` kit memakai variabel shadcn + `@theme` Tailwind v4 [KIT]. Pekerjaan M0:

1. Ganti nilai `:root` dengan token §2–§5 di atas, dengan nama shadcn bila ada padanannya:
   - `--background`, `--foreground`, `--card`, `--card-foreground`, `--popover`, `--popover-foreground`;
   - `--primary`, `--primary-foreground`, `--secondary`, `--secondary-foreground`;
   - `--muted`, `--muted-foreground`, `--accent`, `--accent-foreground`;
   - `--destructive`, `--border`, `--input`, `--ring`, `--sidebar-*`.

   Token tambahan memakai nama di file ini (`--brand-pink`, `--primary-soft`, `--info-soft`, dst.) dan didaftarkan di `@theme` agar menjadi kelas Tailwind (`bg-info-soft`, `text-info-foreground`).
2. **Hapus blok `.dark`** dan semua kelas `dark:` di komponen kit [D-17].
3. Format nilai warna (hex atau oklch) mengikuti format yang sudah dipakai kit. Bila dikonversi ke oklch, cek ulang kontras dengan nilai hex di file ini sebagai acuan.

   Hasil VERIFIKASI (MT-T0.9-02, 7 Nov 2026):

   - Kit menulis semua warna `:root` dalam **oklch**, jadi token ditulis dalam oklch (L dan C 4 desimal, hue 2 desimal). Hex acuan dicantumkan sebagai komentar di samping tiap nilai.
   - Kontras: ke-34 nilai oklch dikonversi balik ke sRGB 8-bit dan **semuanya menghasilkan hex yang persis sama** dengan tabel §2–§5. Selisih terbesar 0.10 dari satu angka byte, jauh di bawah batas pembulatan 0.5. Karena warna hasil akhirnya identik, angka kontras di file ini tetap berlaku.
   - Bukti di browser: `tests/Browser/DesignTokenTest.php` membaca warna hasil hitung browser lewat canvas lalu membandingkannya dengan hex di file ini.
   - Pemetaan yang tidak tertulis di tabel, mengikuti peran token:
     - `--card-foreground`, `--popover-foreground`, `--secondary-foreground`, `--accent-foreground` = `--foreground`;
     - `--primary-foreground` = putih (§2 "teks putih");
     - `--destructive-foreground` = `--destructive`, sama dengan hubungan di kit. Dipakai kit sebagai warna teks merah di `alert` dan `dropdown-menu`; `#DC2626` di atas putih = 4.83 ✔;
     - `--sidebar` = `--brand-mint`, `--sidebar-accent` = `--sidebar-hover`, `--sidebar-primary` = `--primary`, `--sidebar-border` = `--border`, `--sidebar-ring` = `--ring`, foreground sidebar = `--foreground`.
   - Alias: `--primary` dan `--ring` = `var(--brand-teal)`, `--background` = `var(--brand-mint)`, `--destructive` = `var(--danger-solid)`.
   - Kelas Tailwind: token tambahan didaftarkan di `@theme` sebagai `--color-*` (`bg-info-soft`, `text-danger-foreground`, `bg-brand-pink`, `bg-primary-soft`, `bg-tab-active`, `text-placeholder`, `border-rule`, `bg-sidebar-hover`, dst.). `--brand-teal` dan `--brand-mint` tidak dibuat kelas sendiri, karena kelasnya sudah ada sebagai `primary` dan `background`.
   - `--shadow-float` ditulis langsung di `@theme`, sehingga menjadi variabel CSS sekaligus kelas `shadow-float`.
   - Variabel `--chart-1..5` kit dihapus. Variabel itu tidak ada di file ini dan tidak dipakai di `resources/`.
   - Latar `html` di `resources/views/app.blade.php` memakai `var(--background)`. Bar loading Inertia memakai `var(--muted-foreground)` [D-45].
4. Daftarkan font §6.1 sebagai `--font-sans`.
