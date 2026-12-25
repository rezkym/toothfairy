# Design 02 — Token ukuran: spasi, tinggi kontrol, radius, kalender (bagian 7)

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: berapa spasi, tinggi kontrol, radius, ukuran kalender sesi asisten dan durasi gerak panel, dan apa nama token atau kelasnya. |
| Sumber kebenaran | `resources/css/app.css` (`@theme`, `:root`), `resources/js/components/ui/{button,input,select,table,card,calendar}.tsx`, `resources/js/layouts/app/app-sidebar-layout.tsx`, `resources/js/layouts/patient/patient-mobile-layout.tsx`, `resources/js/components/assistant-calendar/calendar-geometry.ts`; penjaga `resources/js/lib/design-tokens.test.tsx`, `resources/js/components/assistant-calendar/calendar-source.test.tsx`, `calendar-geometry.test.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [02-design-tokens.md](02-design-tokens.md) (induk: warna, huruf, bayangan, gerak umum, breakpoint) · [02-design-tokens-khusus.md](02-design-tokens-khusus.md) · [03-layout-navigation.md](03-layout-navigation.md) · [04-components/README.md](04-components/README.md) · [../domains/08-assistant-calendar/ui-calendar-grid.md](../domains/08-assistant-calendar/ui-calendar-grid.md) · [../domains/08-assistant-calendar/ui-panels.md](../domains/08-assistant-calendar/ui-panels.md) · [../05-code-style.md](../05-code-style.md) (atribut `style`) |

Berkas pecahan dari [02-design-tokens.md](02-design-tokens.md); nomor bagian (§7.1 sampai §7.5) tetap. Rujukan "§2" sampai "§6", "§8", "§10" dan "§11" menunjuk berkas induk.

## 7. Spasi, ukuran, radius

### 7.1 Spasi (kelipatan 4 px, skala bawaan Tailwind)

| Token | Desktop (1024 px atau lebih) | Tablet (768–1023 px) | Ponsel (di bawah 768 px) |
|---|---|---|---|
| Gutter halaman (jarak lembar ke tepi jendela) | kanan dan bawah 20 px, kiri 4 px dari sidebar | 16 px | 8 px |
| Padding lembar konten | 32 px | 24 px | 16 px |
| Padding kartu | 20 px | 20 px | 16 px |
| Jarak antarkartu / antarfield | 16 px | 16 px | 12 px |
| Jarak antarseksi di dalam lembar | 32 px | 32 px | 24 px |
| Jarak label → field | 8 px | 8 px | 8 px |

Satu nilai jarak antarkartu dipakai horizontal dan vertikal.

Sumber gutter dan padding lembar: `layouts/app/app-sidebar-layout.tsx` (`px-2 md:px-4 lg:pr-5 lg:pl-1`, lembar `p-4 md:p-6 lg:p-8`) dan `layouts/patient/patient-mobile-layout.tsx` (`px-2 md:px-4`, `p-4 md:p-6`). Lebar isi ponsel = lebar layar − 2 × (8 + 16) px. Padding kartu = default `ui/card` (`p-4 md:p-5`). `[VERIFIKASI]` baris selain gutter dan padding lembar pada tabel ini belum diukur ulang `[TERBUKA OQ-143: pengukuran gutter, padding dan jarak]` ([OQ-143](../09-open-items.md#oq-143)).

### 7.2 Tinggi kontrol

| Elemen | Desktop | Ponsel |
|---|---|---|
| Tombol, input, select | 40 px | 44 px (target sentuh) |
| Tab *pill* | 40 px | 44 px di `staff/visits/show`, `components/visits-history/patient-history-tabs.tsx` dan `components/patients/patient-tabs.tsx` (`h-11 md:h-10`); 40 px (`h-10`) di `components/change-requests/change-request-status-tabs.tsx` dan `staff/schedules` (baris tab bisa digeser horizontal) `[TERBUKA OQ-144: penyeragaman tinggi tab ponsel]` ([OQ-144](../09-open-items.md#oq-144)); pola: [03-layout-navigation-tab.md](03-layout-navigation-tab.md) §7 |
| Pil dan pengalih odontogram | 32 px (pil, 1024 px atau lebih), 40 px (pengalih rahang dan jenis gigi) | 44 px `[TERBUKA]` [OQ-121](../09-open-items.md#oq-121) |
| Tombol ikon | 40×40 px | 44×44 px |
| Baris tabel satu baris | 48 px mulai 768 px (`ui/table`, sel `md:h-12`) | di bawah 768 px menjadi daftar dua baris, tinggi **minimal 64 px** (`min-h-16`); **diukur pada baris (`tr`)**, bukan pada tautan atau tombol di dalamnya |
| Tombol aksi di baris tabel | 32 px mulai 768 px (`h-11 md:h-8`) | 44 px |
| Sel kalender pemilih tanggal | 36 px (`--cell-size` = `--spacing(9)`, `components/ui/calendar.tsx:33`), di bawah tinggi kontrol 40 px tetapi ≥24 px (WCAG 2.2 AA 2.5.8) | 44 px (`--spacing(11)`) |
| Tombol paginasi (`data-table-pagination`, `ICON_BUTTON_CLASS`) | 32 px mulai 768 px (`md:size-8`) | 44 px (`size-11`) |
| Pemilih "Baris per halaman" (`data-table-per-page`) | 40 px (tinggi bawaan kit Select, `md:data-[size=default]:h-10`) | 44 px (`data-[size=default]:h-11`) |
| Baris daftar dua baris (ikon, judul, deskripsi) | 64–72 px | 64–72 px |
| Item sidebar | 40 px | 44 px (sheet) |
| Item bottom nav pasien | 56 px tinggi bar | — |

### 7.3 Radius

Radius bertingkat turun dari wadah ke isi. Nilai dasar: `--radius: 12px` (`app.css`).

| Token / kelas | Nilai | Pemakaian |
|---|---|---|
| `--radius-sheet` (`rounded-sheet`) | 28 px | Lembar konten putih utama pada 768 px atau lebih; di ponsel lembar `rounded-3xl` (24 px) |
| `--radius-tab-strip` (`rounded-tab-strip`) | 22 px | Pita tab pil (`bg-tab-strip`) |
| `rounded-2xl` (bawaan Tailwind) | 16 px | Kartu (`ui/card`), dialog, toast, kartu legenda garis di layar detail gigi |
| `--radius-lg` = `--radius` (`rounded-lg`) | 12 px | Alert, textarea, tombol tutup sheet |
| `rounded-xl` (bawaan Tailwind) | 12 px | Tombol `default` (`ui/button`); sama dengan `rounded-lg`; untuk kode baru pakai `rounded-lg` |
| `--radius-md` (`rounded-md`) | 10 px | Input, select, tombol `sm`/`lg`, wadah menu dropdown dan daftar pilihan |
| `--radius-sm` (`rounded-sm`) | 8 px | Item di menu dropdown dan daftar pilihan |
| `--radius-checkbox` (`rounded-checkbox`) | 4 px | Kotak centang |
| `rounded-xs` (bawaan Tailwind) | 2 px | Panah tooltip dan tombol tutup dialog (`ui/dialog.tsx:64`) |
| `rounded-full` | 9999 px | Badge, chip, tab pil, avatar, pil dan tombol bulat |

**Istilah dokumen → kelas:** "radius kontrol" di dokumen komponen dibaca sebagai radius tombol/isian di tabel di atas (12 px tombol `default`, 10 px input/select), "radius kartu" = `rounded-2xl` 16 px, "lembar" = `--radius-sheet` / `rounded-3xl`. Tidak ada variabel CSS bernama `--radius-card`, `--radius-control` atau `--radius-chip`.

Rumus turunan (`@theme` kit): `--radius-lg: var(--radius)`, `--radius-md: calc(var(--radius) - 2px)`, `--radius-sm: calc(var(--radius) - 4px)`. `xl`, `2xl`, `3xl` tidak diturunkan kit sehingga memakai bawaan Tailwind v4 (12, 16, 24 px). Dengan `--radius: 12px`: `rounded-lg` = `rounded-xl` = 12 px.

Default `Card` = `rounded-2xl p-4 md:p-5 shadow-none` dengan `gap-4`. Kotak ikon netral (§9) 40×40 px memakai `rounded-lg` (12 px) dan `bg-muted` (mis. `pages/staff/patients/show.tsx`, `components/visits/visit-detail-header.tsx`); satu pengecualian `rounded-md` (10 px) di `components/schedules/exception-list.tsx`.

### 7.4 Token dan skala kalender sesi asisten

Semua ukuran dari skala spasi Tailwind (kelipatan 4 px); aturan muat, tinggi tiap kotak, urutan lipat dan teks ada di [../domains/08-assistant-calendar/ui-calendar-grid.md](../domains/08-assistant-calendar/ui-calendar-grid.md) dan [../domains/08-assistant-calendar/ui.md](../domains/08-assistant-calendar/ui.md) §3. Berkas ini hanya memuat token dan skalanya.

| Token / kelas | Nilai | Pemakaian |
|---|---|---|
| `--calendar-hour-height` | `--spacing(20)` = **80 px** per jam (`resources/css/app.css:250`; padanan JS `CALENDAR_HOUR_PX` = 80 di `calendar-geometry.ts`) | Tinggi satu jam di sumbu; **skala tetap, satu-satunya skala** untuk pita, garis jam dan garis waktu; sekitar 8 jam terlihat di 1440×900 |
| `--calendar-label-value-columns` | `auto minmax(0, 1fr)` | Kolom "label dan isi" ringkasan sesi di panel "Daftarkan pasien", lewat kelas `grid-cols-(--calendar-label-value-columns)` |
| `--slot-top`, `--slot-height` | hasil `menit × --calendar-hour-height ÷ 60`, ditulis lewat `style` | Posisi dan tinggi blok sesi, blok Tidak tersedia, blok Cuti dan garis waktu sekarang. Satu-satunya nilai yang boleh lewat `style` di kalender (selain `transform`/`transition` dari `@dnd-kit`); tidak ada warna atau ukuran mentah ([../05-code-style-react.md](../05-code-style-react.md) §4.4 Atribut `style`) |
| Lebar kolom sumbu jam | `w-14` (56 px) | Label jam 12 px `--muted-foreground` `tabular-nums` ("08.00") rata kanan |
| Lebar minimum kolom dokter | `min-w-64` (256 px) | Di bawah itu bingkai kalender bergulir mendatar; kolom sumbu jam menempel |
| Lebar minimum kolom hari (Minggu) | `min-w-36` (144 px) | 56 + 7 × 144 = 1064 px muat di bingkai sekitar 1102 px pada 1440; di bawah itu tujuh kolom bergulir mendatar di dalam bingkai |
| Garis grid | garis jam 1 px `--border`, tanpa garis setengah jam; pembatas kolom 1 px `--border` | Grid tanpa wadah per sesi |
| Pola "Tidak tersedia" dan "Cuti" | `--unavailable-pattern` (§8) | Blok `inset-x-0` tanpa radius |
| Kotak janji temu dan kotak menunggu | tinggi `h-8` (32 px) desktop, `min-h-11` (44 px) ponsel; padding `px-2 py-1.5`; `rounded-sm` (8 px); ikon 16 px; titik status `size-1.5` (6 px); kotak menunggu border **2 px** putus-putus `--input` (`border-2 border-dashed`; "1.5 px" tidak ada di skala Tailwind v4 dan nilai arbitrer dilarang) | Minimal 24 px desktop (WCAG 2.2 AA 2.5.8), 44 px target ponsel |
| Celah panel bertumpuk | **12 px = `--spacing(3)`** (kelas skala `3`), tanpa token baru; dipakai satu tempat `panel-layer.tsx` | [../domains/08-assistant-calendar/ui-panels.md](../domains/08-assistant-calendar/ui-panels.md) |

**Konstanta piksel di kode (keadaan saat ini):** `resources/js/components/assistant-calendar/calendar-geometry.ts` memuat 28 deklarasi `const …_PX` (mis. `CALENDAR_HOUR_PX` 80, `HEAD_PX` 16, `PADDING_PX` 8, `GAP_PX` 4, `BOX_PX` 32/44, `MORE_PX` 16/44, `SLOT_PX` 24/44, `NAME_MIN_PX` 48, `TEXT_XS_CHAR_PX` 5,6, `CARD_CHROME_PX` 62, `STATUS_TEXT_PX` {53, 62, 101, 58, 42, 64}). Ukuran unsur yang kelipatan skala jarak di berkas itu, beserta `MIN_COLUMN_PX` dan `TINY_BOX_PX` di `calendar-grid-fit.ts` dan `REASON_ROOM_PX` di `session-walk-in-reason.tsx`, dihitung dari satu dasar langkah yang disamakan dengan token `--spacing` lewat test (`spacingPx` di `spacing-px.ts`, `spacing-px.test.tsx`). Sisanya ditulis sebagai angka: hasil ukur lebar teks dan jarak yang dipakai dalam hitungan itu (mis. `TEXT_XS_CHAR_PX`, `CARD_CHROME_PX`, `STATUS_TEXT_PX`, `STATUS_GAP_PX`) serta `NOW_LABEL_GAP_PX`. Komentar di baris 86 menyebut pengukuran dengan "font Lexend 12px/500", padahal font aplikasi Plus Jakarta Sans (§6.1) dan Lexend tidak ada di repo `[VERIFIKASI: pengukuran ulang dengan font aplikasi]`. Rencana perapian dua tahap: **tahap 1** (konstanta kelipatan 4, tanpa mengubah perilaku) sudah diterapkan; **tahap 2** mengukur lebar teks lewat DOM, belum diterapkan, dan baru dijadwalkan setelah persetujuan user ([09-open-items.md](../09-open-items.md#pekerjaan-kode-terpisah)).

**Penjaga token kalender (keadaan saat ini):** `calendar-source.test.tsx:9–31` memindai folder `components/assistant-calendar/` beserta subfoldernya (termasuk `panels/`) dan `pages/staff/assistant-dashboard.tsx`; berkas test dan berkas pendukung test dilewati. Berkas yang dipindai tidak boleh memuat warna mentah, kelas varian gelap, atau nilai arbitrer, dan `style` hanya untuk variabel `--slot-*`, dengan satu pengecualian sempit untuk `transform`/`transition` dari `@dnd-kit` ([../domains/08-assistant-calendar/tests.md](../domains/08-assistant-calendar/tests.md) §2).

### 7.5 Gerak panel bertumpuk dan stepper kalender

| Token | Nilai | Pemakaian |
|---|---|---|
| `--motion-panel-duration` | 300 ms | Masuk, geser dan tutup panel bertumpuk |
| `--motion-panel-ease` | `cubic-bezier(0.22, 1, 0.36, 1)` | Kurva keluar-lembut (nilai sama dengan `--odo-ease-enter` §13, tetapi token sendiri agar kalender tidak bergantung pada `odontogram.css`) |
| `--motion-step-duration` | 150 ms | Pergantian langkah wizard: **setengah** `--motion-panel-duration`, karena pergantian terdiri dari fade keluar lalu fade masuk (2 × 150 ms = 300 ms; batas ≤ 0,5 detik). Dipakai `exam-wizard-panel` lewat `duration-(--motion-step-duration)`; geser panel tetap memakai `--motion-panel-duration`. `resources/css/app.css:253`, penjaga `resources/js/lib/design-tokens.test.tsx:241–242` |
| `--motion-stepper-duration` | **200 ms** | Crossfade lingkaran stepper (latar, border, warna ikon), centang tergambar (`stroke-dashoffset`) dan `scale` 0,92→1 lingkaran aktif; kurva `--motion-panel-ease` |
| `--motion-stepper-fill` | **300 ms** = alias `var(--motion-panel-duration)` | Pengisian garis penghubung stepper (`scaleX` 0→1, `origin-left`); kurva `--motion-panel-ease`. Total gerak "Lanjut" sekitar 450 ms dengan jeda antar-bagian |
| `--motion-drop-duration` | **200 ms** = alias `var(--motion-stepper-duration)` | Kotak kembali ke asal saat drag dibatalkan atau dilepas di tujuan terlarang, dan `dropAnimation` `DragOverlay`; kurva `--motion-panel-ease` |

**Nilai JS untuk drag:** `@dnd-kit` menerima durasi `dropAnimation` sebagai angka ms di JS, jadi kode **membaca nilai token saat jalan** (`getComputedStyle(document.documentElement).getPropertyValue('--motion-drop-duration')`, diurai ke ms; `0` bila `prefers-reduced-motion: reduce`), bukan menulis angka 200; bila pembacaan gagal (mis. jsdom tanpa CSS), konstanta cadangan bernama di satu tempat dengan komentar yang menyebut token sumbernya.

**Reduced motion:** token gerak tidak diubah lewat `@media (prefers-reduced-motion)` di `app.css`. Komponen memakai kelas `motion-reduce:*` atau membaca preferensi itu di JS (folder `resources/js/components/assistant-calendar/`):

- `panels/panel-layer.tsx:37`: `motion-reduce:animate-none motion-reduce:transition-none`;
- `panels/exam-wizard-panel.tsx:247`: `motion-reduce:animate-none`;
- `panels/exam-stepper.tsx:56–62,196`: `motion-reduce:transition-none` (baris 56 juga `motion-reduce:animate-none`);
- `calendar-drag.ts:217`: `dropDurationMs()` bernilai 0 bila `prefers-reduced-motion: reduce`.

Dengan itu geser panel, pergantian langkah, stepper dan kotak kembali ke asal tidak beranimasi.

## Hal terbuka

| Hal | Rujukan |
|---|---|
| Tinggi pil odontogram 32 px di bawah tinggi kontrol 40 px | [OQ-121](../09-open-items.md#oq-121); §7.2 |
| Pengukuran gutter, padding dan jarak (selain gutter dan padding lembar) | [OQ-143](../09-open-items.md#oq-143); §7.1 |
| Penyeragaman tinggi tab ponsel 44/40 px | [OQ-144](../09-open-items.md#oq-144); §7.2 |
| Perapian konstanta piksel kalender tahap 2 (ukur lebar teks lewat DOM) menunggu persetujuan user | [09-open-items.md](../09-open-items.md#pekerjaan-kode-terpisah); §7.4 |

## Keputusan & alasan

Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini.

- D-298 — tinggi baris tabel 48 px mulai 768 px dan daftar dua baris minimal 64 px di bawahnya, diukur pada baris (`tr`); alasan: target sentuh dan keterbacaan di ponsel.
- D-297 — tombol aksi di baris tabel 32 px mulai 768 px dan 44 px di ponsel; alasan: mengikuti pola tabel dan target sentuh ponsel.
- D-299 — penanda hari ini di kalender pemilih tanggal memakai isian `--brand-pink-soft` bertulisan gelap, sel 44 px ponsel dan 36 px mulai 768 px; alasan tidak tertulis.
- D-238 (butir 3) — tinggi bawaan tombol dan input 44 px di ponsel dan 40 px mulai `md`; alasan: menjalankan target sentuh DL-52 dan pola form sheet.
- D-245 (butir 2) — tombol ikon mengikuti target sentuh 44 px di ponsel dan pengecualian ukuran yang ditetapkan (§7.2); alasan tidak tertulis.
- D-251 (butir 7) — konstanta `CONTROL_SIZE` yang berlebihan dirapikan dengan mempertahankan satu sumber aturan ukuran (§7.2); alasan tidak tertulis.
- D-158 (butir 7) — angka 32 px memakai fungsi spasi tema (`--spacing(8)`) tanpa token tambahan; alasan tidak tertulis.
- D-304 — paginasi tanpa nomor halaman dan elipsis, dengan « » mulai 768 px; tombol paginasi 32 px mulai 768 px dan 44 px di ponsel; alasan tidak tertulis di sini (rincian di [04-components/04-data-table.md](04-components/04-data-table.md)).
- D-314 — skala kalender tetap 80 px per jam, satu-satunya skala; alasan: sekitar 8 jam terlihat di 1440×900.
- D-321 — celah panel bertumpuk 12 px = `--spacing(3)` tanpa token baru; alasan: satu nilai skala spasi yang dipakai di satu tempat.
- D-324 — border kotak menunggu 2 px putus-putus; alasan: "1,5 px" tidak ada di skala Tailwind v4 dan nilai arbitrer dilarang.
- D-325 — lebar minimum kolom hari 144 px (`min-w-36`); alasan: 56 + 7 × 144 = 1064 px muat di bingkai sekitar 1102 px pada 1440.
- D-330, D-332 — `--container-table` 560 px; alasan: tabel Asisten dan Undangan butuh 507–546 px dan kolom di layar 1024 px hanya 336 px.
- D-454 — konstanta piksel kalender dirapikan bertahap sebagai pekerjaan kode terpisah: tahap 1 kelipatan 4 dari token tanpa mengubah perilaku, tahap 2 (ukur lebar teks lewat DOM) menunggu persetujuan user. Sejalan dengan D-423; alasan tidak tertulis. Tahap 1 selesai lewat D-1092.
- D-457 — penjaga token kalender mencakup `panels/` dan ringkasan sesi panel "Daftarkan pasien" tidak memakai grid arbitrer, dengan cek 390/768/1440; alasan tidak tertulis.
- D-1090 — kolom "label dan isi" di panel kalender memakai token `--calendar-label-value-columns`; alasan: tidak ada kelas skala yang setara dan penjaga kalender melarang kurung siku.
- D-1092 — ukuran unsur kalender yang kelipatan skala jarak dihitung dari satu fungsi langkah (4 px per langkah) di `spacing-px.ts`, dengan dasar yang disamakan dengan token `--spacing` Tailwind lewat test; alasan: aturan muat butuh angka px sebelum halaman digambar, dan angka di JS tidak boleh diam-diam berbeda dari kelas CSS.
