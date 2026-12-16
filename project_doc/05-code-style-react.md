# 05 — Gaya kode: React + TypeScript (bagian 4)

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana kode TypeScript dan React ditulis (komponen, kelas dan token, atribut `style`, komponen kit, Data Table, data, form, navigasi, state). |
| Sumber kebenaran | `resources/js/`, `resources/css/app.css`, `vite.config.ts`, `tsconfig.json`, `package.json` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [05-code-style.md](05-code-style.md), [05-code-style-laravel.md](05-code-style-laravel.md), [design/02-design-tokens.md](design/02-design-tokens.md), [design/04-components/README.md](design/04-components/README.md), [design/05-ux-writing.md](design/05-ux-writing.md), [design/06-accessibility.md](design/06-accessibility.md), [06-testing-konvensi.md](06-testing-konvensi.md) |

Berkas tambahan dari [05-code-style.md](05-code-style.md) (pecahan karena batas ukuran); prinsip, penamaan, larangan, alur kerja, dan keputusan & alasan ada di berkas utama. Contoh kode ditulis dengan `path:baris` dan diambil dari repo.

## 4. React + TypeScript

### 4.1 Gaya dasar

- TypeScript `strict` (`tsconfig.json:86`), tanpa `any`. Data dari server diberi tipe sesuai Resource: tipe props halaman didefinisikan di berkas halaman (`resources/js/pages/**`); tipe yang dipakai banyak halaman ada di `resources/js/types/` (`auth.ts`, `navigation.ts`, `ui.ts`, `assistant-calendar.ts`). Tidak ada `models.ts`. Larangan `any` dipindai pada berkas Data Table bersama di `resources/js/components/data-table/data-table-source.test.tsx:58`; selebihnya dijaga review.
- Impor memakai alias `@/` (`tsconfig.json:110–112`), bukan path relatif panjang.
- Tempat berkas di `resources/js/`: halaman di `pages/`, komponen di `components/` (per domain, komponen kit di `components/ui/`), hook di `hooks/`, layout di `layouts/`, helper murni di `lib/`, tipe yang dipakai banyak halaman di `types/`. Hasil generator Wayfinder (`routes/`, `actions/`, `wayfinder/`) bukan tempat menulis kode (§4.6). Peta folder: [02-architecture.md](02-architecture.md) §Struktur folder; aturan layout: [design/03-layout-navigation.md](design/03-layout-navigation.md).
- Perintah: `npm run check` (`vp check`, `package.json:9`) dan `npm run types:check` (`tsc --noEmit`, `:11`); perbaikan otomatis `npm run check:fix` (`:10`). Peringatan dianggap gagal (`denyWarnings`, `vite.config.ts:53`).
- Format: lebar 80, indentasi 4 spasi, kutip tunggal, titik koma, urutan kelas Tailwind otomatis (`vite.config.ts:58–61`, `:75–78`). `resources/js/components/ui/*` (komponen kit) dikecualikan dari lint dan format (`vite.config.ts:48`, `:68`), seperti `resources/js/actions/**`, `routes/**`, `wayfinder/**`.
- Hanya function component dan hooks; tanpa class component.
- React Compiler aktif (`vite.config.ts:17–19`): jangan menambah `useMemo`, `useCallback`, atau `memo` tanpa masalah performa yang terbukti. Keadaan kode: `useCallback` masih dipakai di `resources/js/components/doctors/doctor-invites-sheet.tsx:61` dan `resources/js/hooks/use-mobile-navigation.ts:6` tanpa catatan alasan. [VERIFIKASI] Kebutuhan performa pada kedua pemakai belum diperiksa.

### 4.2 Struktur komponen

Contoh nyata (`resources/js/components/follow-ups/follow-up-status-badge.tsx:7–24`, kutipan persis): label status dari server (`statusLabel`), tone pelengkap, `cn()` untuk kelas kondisional.

```tsx
export function FollowUpStatusBadge({
    status,
    statusLabel,
    className,
}: {
    status: FollowUpStatus;
    statusLabel: string;
    className?: string;
}) {
    return (
        <Badge
            tone={followUpStatusTone(status)}
            className={cn('shrink-0 whitespace-nowrap', className)}
        >
            {statusLabel}
        </Badge>
    );
}
```

Tone per status dipegang `Record<Status, BadgeTone>` sehingga TypeScript memastikan semua status terisi (`resources/js/components/follow-ups/follow-up.ts:39–44`).

- Satu komponen utama per berkas; nama berkas kebab-case = nama komponen.
- Props didestrukturisasi dengan tipe eksplisit.
- Halaman (`pages/`) = komposisi layout + komponen + data dari props Inertia. Logika yang dipakai ulang menjadi hook atau komponen domain.
- Komponen yang melewati 150–200 baris atau punya lebih dari satu tanggung jawab dipecah. Komponen kalender besar dipecah ke subkomponen dan hook terpisah: [domains/08-assistant-calendar/ui.md](domains/08-assistant-calendar/ui.md) §3 Komponen domain (contoh berkas: `calendar-grid.tsx`, `session-block.tsx`, `calendar-toolbar.tsx`, `use-calendar-panels.ts`).
- Kondisional render sederhana (`&&`, ternary satu level); ternary bersarang dilarang.
- Teks UI bahasa Indonesia; label status dari server (`status_label`), bukan dari peta label di frontend.
- Komponen kit (`resources/js/components/ui/*`) tidak ditulis ulang (§4.5).
- Tinggi kontrol 44px di ponsel dan 40px mulai tablet sudah menjadi ukuran bawaan `Button` dan `Input`, jadi tidak diberi `CONTROL_SIZE` lagi; konstanta `CONTROL_SIZE` (`resources/js/components/form-sheet.tsx:19`) hanya untuk elemen non-`ui` (`resources/js/components/booking/date-strip.tsx:226`), dan kesetaraannya dibuktikan `resources/js/components/form-sheet-control-size.test.tsx`.

### 4.3 Penulisan kelas dan token

Definisi token (warna, ukuran, radius, bayangan, gerak) milik [design/02-design-tokens.md](design/02-design-tokens.md) dan `resources/css/app.css`. Aturan kode:

- Tidak ada nilai mentah di komponen: warna hex atau rgb, ukuran piksel arbitrer, bayangan sendiri. Pakai kelas dari token (`bg-primary`, `text-muted-foreground`, `bg-info-soft`). Token odontogram (`--odo-*`) ada di `resources/css/odontogram.css`.
- Tidak ada kelas `dark:`: aplikasi hanya mode terang. Dijaga `tests/Feature/Settings/AppearanceRemovedTest.php:53`. Hex mentah dijaga sebagian oleh penjaga sumber (`resources/js/lib/kit-adoption-jalur-a.test.tsx`, `kit-adoption-jalur-f2a.test.tsx`, `resources/js/components/data-table/data-table-source.test.tsx`, `resources/js/components/assistant-calendar/calendar-source.test.tsx`) dan sisanya oleh checklist review ([05-code-style.md](05-code-style.md) §7.3).
- Gradasi, kaca, dan bayangan hanya lewat token atau utilitas yang terdaftar (`bg-app`, `bg-primary-gradient`, `bg-tab-strip`, `bg-glass`, `shadow-sheet`, `shadow-soft`, ...), tidak ditulis sendiri (`bg-gradient-*`, `shadow-[...]`). Daftar pemakaian resmi: [design/02-design-tokens.md](design/02-design-tokens.md).
- Warna aksi utama `--primary`; teks di atas warna solid memakai `--primary-foreground`, bukan `text-white`.
- Varian komponen kit ditambah lewat `cva` pada komponen `ui/*` yang ada (mis. `tone` pada `Badge`), bukan membuat komponen kembar. Setiap varian atau tone terbaca sebagai tanda jenis: `Button` merender `data-variant` (`resources/js/components/ui/button.tsx:52`), `Alert` merender `data-variant` (`alert.tsx:46`), `Badge` merender `data-tone` atau `data-variant` (`badge.tsx:54–55`); `PaginationLink` memakai `buttonVariants` dan mengisi `data-variant` sendiri (`resources/js/components/ui/pagination.tsx:52–65`). Test jenis membaca atribut yang dirender. Override warna melalui `className` tetap diperiksa lewat perilaku tampilan. Asersi kelas Tailwind hanya sah untuk kelas tata letak yang tertulis di dokumen test dan untuk penjaga token atau kit ([06-testing-konvensi.md](06-testing-konvensi.md) §Vitest; pembersihan asersi kelas lain di [09-open-items.md](09-open-items.md#oq-110) [OQ-110](09-open-items.md#oq-110)).

**Notasi berbasis skala dan rumus tata letak.** Ukuran yang bukan kelas bawaan ditulis dengan fungsi skala tema, bukan piksel: `text-[length:--spacing(8)]` (`resources/js/components/appointments/queue-today-card.tsx:26–27`); kolom berbasis rasio atau rumus ditulis `grid-cols-[...]` (`resources/js/components/odontogram/tooth-inspector-levels.tsx:227` rasio `1fr_2fr`; `resources/js/components/odontogram/tooth-detail-line-guide.tsx:172`). Bila kelas grid standar memberi tata letak yang setara, pakai kelas standar. Token odontogram dipakai dengan pola `text-(length:--odo-...)`, `grid-cols-(--odo-...)`, `h-(--odo-chip-slot)`. Nilai TypeScript yang berpasangan dengan CSS dikunci test kesamaan (`resources/js/components/odontogram/arch-layout.test.tsx`).

**Belum diterapkan di kode (pekerjaan terpisah, lihat [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah); keputusan di §8):**

| Aturan yang disetujui | Keadaan kode sekarang |
|---|---|
| Kelas grid arbitrer di panel kalender diganti kelas skala atau token bernama, dengan cek di lebar 390, 768, 1440; penjaga token kalender diperluas ke `panels/` secara rekursif | `resources/js/components/assistant-calendar/panels/walk-in-panel.tsx:124` memakai `grid-cols-[auto_minmax(0,1fr)]`; penjaga `calendar-source.test.tsx:8–21` hanya memindai berkas langsung di folder kalender |
| Ukuran arbitrer di komponen kit diganti skala setara; bila cek visual menuntut ukuran tetap, dipakai token bernama | `resources/js/components/ui/tooltip.tsx:49`, `checkbox.tsx:15`, `select.tsx:68`, `dropdown-menu.tsx:43`, `:231` (`sidebar.tsx:329` ada di dalam `SidebarRail` yang dihapus, tidak diganti token; ukuran arbitrer lain di `sidebar.tsx` menunggu [OQ-154](09-open-items.md#oq-154)) |
| Varian atau ekspor kit yang terbukti tidak dipakai dihapus beserta test khususnya (varian bawaan `Badge` tetap): `Badge` varian `secondary`, `destructive`, `outline`, `SidebarRail`. Varian `Button` `secondary` dipertahankan karena terdaftar di kit dan masih dipakai | `resources/js/components/ui/badge.tsx:10–34`; `sidebar.tsx:742–764`. Varian `Button` `secondary` (`resources/js/components/ui/button.tsx:18–19`) dipakai penanda pilihan cepat aktif di `resources/js/components/date-filter-popover.tsx:98–100` |
| Primitif paginasi tanpa pemakai produksi dihapus beserta test khususnya setelah cakupan diperiksa | Data Table hanya memakai `Pagination` (`resources/js/components/data-table/data-table-pagination.tsx:17–18,86`). Primitif tambahan masih diekspor (`resources/js/components/ui/pagination.tsx:124–131`) dan dipakai test kit (`resources/js/components/ui/pagination.test.tsx:30–49,101–112`). |
| Transisi tinggi odontogram memakai durasi dan kurva odontogram bernama setelah cek visual | `resources/js/components/odontogram/animated-height.tsx:29–33` memakai `duration-300 ease-out` |
| Bayangan inset 1px dan rumus jarak grafik gigi memakai token resmi; ambang lebar panel (17,5 rem) menunggu [OQ-120](09-open-items.md#oq-120) | `resources/js/components/odontogram/arch-flags.tsx:55` (bayangan inset sendiri), `arch-tooth.tsx:167` (jarak arbitrer) |
| Konstanta piksel kalender dirapikan bertahap: tahap 1 konstanta kelipatan 4 dibaca dari token tanpa ubah perilaku; tahap 2 (lebar teks diukur DOM) menunggu persetujuan user | `resources/js/components/assistant-calendar/calendar-geometry.ts` memuat konstanta berakhiran `_PX` (mis. `CALENDAR_HOUR_PX = 80`, `:21`); hanya yang ini berpasangan dengan token `--calendar-hour-height` (`resources/css/app.css:249`) dan dijaga test |
| Pusatkan format bulan pendek kalender di `lib/format-date.ts` dengan hasil tampilan yang sama | `resources/js/components/ui/calendar.tsx:35–39` memformat bulan langsung dengan `toLocaleString` |

### 4.4 Atribut `style` (pengecualian inline style)

Aturan umum: tidak ada inline style; pakai kelas Tailwind dan gabungkan kelas kondisional dengan `cn()` dari `@/lib/utils`. Pengecualian hanya untuk nilai yang baru diketahui saat berjalan:

| Pengecualian | Cakupan | Contoh di kode |
|---|---|---|
| Warna kondisi gigi dari data | variabel `--condition-color`, dipakai lewat kelas `bg-(--condition-color)` | `resources/js/components/odontogram/arch-tooth-chip.tsx:51` |
| Odontogram: variabel `--odo-*` hasil hitung geometri atau urutan animasi | `--odo-mm`, `--odo-line-k`, `--odo-band-at`, `--odo-region-opacity`, `--odo-delay`, `--odo-i`, dan lebar atau jarak turunannya | `arch-gum-lines.tsx:44`, `tooth-surface-picker.tsx:114` |
| Odontogram: properti langsung yang nilainya hasil hitungan, ukuran terukur, atau warna dari data | `fill` (warna kondisi), `opacity` (jarak ke gigi aktif), `height` (tinggi terukur), `strokeWidth` (hasil hitungan) | `tooth-art-body.tsx:72–76` (`fill`), `tooth-scale.tsx:77` (`opacity`), `animated-height.tsx:30` (`height`), `tooth-detail-scale.tsx:174` (`strokeWidth`) |
| Kalender asisten: posisi dan tinggi blok | variabel `--slot-top` dan `--slot-height` (menit × `--calendar-hour-height` ÷ 60); skala tetap 80px per jam (`--spacing(20)`, `resources/css/app.css:249`; `CALENDAR_HOUR_PX = 80`, `calendar-geometry.ts:21`); dipakai lewat kelas `top-(--slot-top)` dan `h-(--slot-height)` | pembentuk gaya `calendar-geometry.ts:587–597`; pemakai `column-gaps.tsx:65`, `hour-axis.tsx:107` |
| Kalender asisten: `@dnd-kit` | `transform` dan `transition` yang dihasilkan `@dnd-kit` selama drag boleh lewat `style` di `components/assistant-calendar/*`; tidak ada nilai lain yang ditulis tangan; durasi dan kurva animasi tetap token `--motion-*` | `panels/session-reorder-list.tsx:236` |

Aturan pembatas: `style` tidak boleh memuat warna atau ukuran mentah yang ditulis langsung; nilai tetapnya tetap token di `resources/css/app.css` atau `odontogram.css`, atau konstanta bernama (mis. `arch-layout.ts`, `MIN_OPACITY`, `OPACITY_STEP`, `EDGE_PAD_PX`, `HALO_PX`). Variabel `--slot-*` lain hanya bila benar-benar perlu dan terdaftar di [design/02-design-tokens-ukuran.md](design/02-design-tokens-ukuran.md) §7.4 Token dan skala kalender sesi asisten. Geometri kalender (skala, sumbu, aturan muat, rumus) milik [design/02-design-tokens-ukuran.md](design/02-design-tokens-ukuran.md) §7.4; token odontogram, termasuk nilai cadangan dan jeda animasi, milik [design/02-design-tokens-khusus.md](design/02-design-tokens-khusus.md) §13 dan §14; pola komponennya milik [domains/07-odontogram/ui.md](domains/07-odontogram/ui.md) §3 dan [domains/08-assistant-calendar/ui.md](domains/08-assistant-calendar/ui.md) §3 dan §6.

Aturan drag kalender yang menyangkut kode: sensor keyboard `@dnd-kit` dipakai; Spasi pada kotak yang bisa diambil mengambilnya (tombol bawaan tidak ikut membuka panel), sedangkan pada kotak tanpa `can_drag` Spasi membuka panel (`resources/js/components/assistant-calendar/appointment-card.tsx:92–97`). Aturan lengkap drag: [domains/08-assistant-calendar/ui-calendar-grid.md](domains/08-assistant-calendar/ui-calendar-grid.md).

**Pengecualian kontrol native odontogram.** Pil jenis gigi, pengalih rahang, tombol gigi di grafik, kartu kondisi gigi, pemilih permukaan, dan kontrol probing tetap `<label>` + `<input type="radio">` atau `type="checkbox"` atau `<button>` native, karena kit tidak punya `radio-group` dan paket `@radix-ui/react-radio-group` tidak ada di `package.json` (tidak boleh ditambah tanpa persetujuan). Perilaku panah bawaan radio dipertahankan. Letak kontrol: `resources/js/components/odontogram/tooth-condition-cards.tsx:54`, `:62`, `tooth-surface-picker.tsx:47`, `:58`, `:108`, `:126`, `probing-entry-controls.tsx:52`, `:63`. Pola komponen: [domains/07-odontogram/ui.md](domains/07-odontogram/ui.md) §3.

### 4.5 Komponen kit dan Data Table

Komponen kit (`resources/js/components/ui/*`) dipakai, bukan ditulis ulang. Rincian komponen (anatomi, varian, keadaan, token, teks, aksesibilitas) milik `design/04-components/*`; indeks komponen: [design/04-components/README.md](design/04-components/README.md). Aturan kode:

- Kartu = `Card`, label isian = `Label`, tombol dan pemicu ikon = `Button`, tabel dasar = `ui/table` (satu varian responsif dan satu sumber gaya bingkai; jangan menyalin konstanta `CELL`, `HEAD`, `ROW`; keadaan kosong = `TableEmpty` di `TableBody`).
- Tabel daftar = `components/data-table`: `useDataTable`, `DataTable`, kolom lewat `createDataTableColumnHelper`; urut, paginasi, dan jumlah baris diproses di server ([05-code-style-laravel.md](05-code-style-laravel.md) §3.9). Berlaku untuk semua tabel daftar kecuali `staff/reports` dan `patient/family-members`. Daftar admin Dokter, Cabang, Teks persetujuan, dan WhatsApp lewat `components/admin/admin-list-section.tsx`. Bar atas dan bawah juga dari komponen ini (`DataTableToolbar`, `DataTableTopRow`, `DataTablePerPage`, `DataTablePagination`); perilaku dan anatominya: [design/04-components/04-data-table.md](design/04-components/04-data-table.md).
- Kode produksi mengimpor `Pagination` dari `components/ui/pagination.tsx` melalui `components/data-table/data-table-pagination.tsx:18`. Halaman memakai komponen paginasi Data Table. Halaman yang memegang dua tabel dengan satu paginator (`pages/staff/approvals/index.tsx`) memasang `DataTableTopRow` dan `DataTablePagination` sendiri.
- Tabel yang harus bergulir tidak memasang pembungkus `overflow-x-auto` sendiri: bingkai `ui/table` (`data-slot="table-frame"`) sudah `overflow-x-auto`; tabel laporan memakai `TableRow variant="empty"` sendiri (`components/reports/report-table.tsx`).
- Sel dengan teks panjang memakai `components/expandable-text.tsx`. Kolom cari bersama memakai `components/search-field.tsx` melalui toolbar Data Table (`resources/js/components/data-table/data-table-toolbar.tsx`).
- UI nomor HP memakai komponen kit yang sudah ada (`ui/input`, `ui/label`, dst.), tanpa komponen atau paket baru; format tampil memakai `lib/format-phone.ts`.
- Model Data Table headless dari TanStack memakai urut dan paginasi manual di server. Pilihan baris disimpan di UI (`resources/js/components/data-table/use-data-table.ts:82–84,98–114`). Untuk paket drag kalender dan mode urutan, lihat [02-architecture.md](02-architecture.md) §Stack dan [07-environments.md](07-environments.md).
- Penjaga otomatis: `resources/js/lib/kit-adoption-jalur-a.test.tsx` dan `kit-adoption-jalur-f2a.test.tsx` (tanpa `<label>`, `<button>`, `<table>` native di luar pengecualian, tanpa kartu manual, tanpa warna mentah, tanpa `rounded-xl`), `resources/js/lib/data-table-adoption.test.tsx` (semua area tabel daftar memakai `DataTable`; `ui/pagination` hanya dari `data-table-pagination.tsx`), dan `resources/js/components/data-table/data-table-source.test.tsx` (berkas bar atas bersama tanpa hex, tanpa kelas gelap, tanpa nilai arbitrer). Halaman atau area baru menambah penjaganya sendiri; berkas bar atas baru ditambahkan ke daftar `SHARED_FILES`. Cara kerja penjaga: [06-testing-konvensi.md](06-testing-konvensi.md) §Penjaga otomatis.

### 4.6 Data, form, navigasi

| Kebutuhan | Gunakan | Jangan |
|---|---|---|
| Data halaman | Props Inertia (`usePage` atau props halaman) | `useEffect` + fetch untuk data awal |
| Form | `useForm` Inertia (`resources/js/pages/patient/booking/create.tsx:170`) atau `<Form>` + aksi Wayfinder | State form manual + `fetch` |
| URL dan route | Fungsi Wayfinder: `import { dashboard } from '@/routes'` (`resources/js/pages/dashboard.tsx:4`), `import PhoneController from '@/actions/App/Http/Controllers/Settings/PhoneController'` (`resources/js/pages/settings/phone.tsx:3`) | String URL hardcode |
| Data periodik dari server | `usePolling` (`resources/js/hooks/use-polling.ts`; interval cepat 2000 ms dan lambat 10000 ms, `:4–5`) | `setInterval` di dalam komponen |
| Galat validasi | `form.errors.field` + komponen `InputError` | `alert()` |
| Hasil aksi | Flash `toast` lewat `sonner` (`resources/js/hooks/use-flash-toast.ts`) | State toast buatan sendiri, paket toast lain, toast untuk galat validasi isian |
| Konfirmasi aksi kritis | `Dialog` shadcn | `window.confirm` |

- **Wayfinder.** Fungsi route dan aksi dihasilkan generator (plugin `wayfinder` di `vite.config.ts:21–23`) ke `resources/js/routes/`, `resources/js/actions/`, dan `resources/js/wayfinder/`. Folder ini tidak di-commit (`.gitignore:10–12`), tidak di-lint (`vite.config.ts:47–50`), dan tidak diedit tangan; yang diedit adalah route Laravel, lalu hasilnya dibentuk ulang. Impor route per segmen nama route (`@/routes/profile`, `@/routes/phone`, `@/routes/staff/calendar/appointments` di `resources/js/components/assistant-calendar/panels/calendar-panels.tsx:15`) dan impor aksi per controller (`@/actions/App/Http/Controllers/...`). Cara menjalankan generator di lingkungan lokal: [07-environments.md](07-environments.md) §Lokal.
- **Polling dan timer.** `usePolling` hanya untuk pembaruan data dari server. Timer di sisi klien yang tidak mengambil data dari server boleh memakai `setInterval`: jam lokal kalender (`resources/js/components/assistant-calendar/use-now-time.ts:18`, satu menit) dan hitung mundur kirim ulang OTP dan peringatan batas per menit (`resources/js/hooks/use-countdown.ts:16`). Satu pengecualian untuk data server: hook reload kalender asisten `resources/js/components/assistant-calendar/use-calendar-reload.ts:69` memakai `setInterval` dengan `POLLING_INTERVAL_SLOW_MS` untuk reload parsial Inertia dan dapat dijeda (`paused`), karena `usePolling` memuat JSON dari URL dan tidak punya kendali jeda untuk reload Inertia. Arsitektur polling: [02-architecture.md](02-architecture.md) §Polling; perilaku kalender: [domains/08-assistant-calendar/ui.md](domains/08-assistant-calendar/ui.md) §5 Keadaan.
- **JSON langsung.** `lib/json-post.ts` (`postJson`, `:25`) dipakai hanya untuk alur JSON yang sudah diputuskan, yaitu kode undangan asisten dan kode reset sandi manual yang tampil sekali (`resources/js/components/assistants/invite-dialog.tsx`, `resources/js/components/password-reset/manual-reset-dialog.tsx`), serta dua alur kalender asisten: daftar walk-in dari panel (`resources/js/components/assistant-calendar/panels/use-walk-in-submit.ts`, [domains/08-assistant-calendar/ui-panels.md](domains/08-assistant-calendar/ui-panels.md) §3.13) dan pindah jadwal (`resources/js/components/assistant-calendar/panels/use-move-submit.ts`, [domains/08-assistant-calendar/ui-calendar-grid.md](domains/08-assistant-calendar/ui-calendar-grid.md) §3.7; route dan respons di [domains/08-assistant-calendar/backend.md](domains/08-assistant-calendar/backend.md) §1); form biasa tetap Inertia. Keempat alur memakai kontrak yang sama; kontraknya: asal yang sama dengan `credentials: 'same-origin'`, header `Accept` dan `Content-Type` `application/json`, header `X-XSRF-TOKEN` berisi nilai cookie `XSRF-TOKEN` yang di-decode, tanpa header `X-Inertia`, dan `cache: 'no-store'`. Bila cookie `XSRF-TOKEN` tidak ada, POST tidak dikirim; bila cookie tidak ada atau respons 419, tampil toast galat tetap "Sesi Anda berakhir. Halaman dimuat ulang, silakan coba lagi." lalu halaman dimuat ulang untuk memperoleh token baru (keputusan D-84 di [domains/02-access-organization/spec.md](domains/02-access-organization/spec.md) §7). Letak alur undangan dan reset manual: [domains/02-access-organization/ui.md](domains/02-access-organization/ui.md) §4 dan [domains/01-auth-account/ui.md](domains/01-auth-account/ui.md) §4.
- **Cari otomatis di daftar.** Kata cari dikirim `LIST_SEARCH_DEBOUNCE_MS` (300 ms, `list-search.ts:11`) setelah berhenti mengetik, Enter mengirim langsung, tanpa tombol "Cari"; kunjungan memakai `preserveState`, `preserveScroll`, dan `replace: true`; halaman pasien, riwayat, dan kontrol tidak mengirim kata cari tidak kosong yang lebih pendek dari `PATIENT_LIST_SEARCH_MIN_LENGTH` (2). Logika jeda hanya di `resources/js/hooks/use-debounced-search.ts` (`useDebouncedSearch`). Pengecualian: pencarian pasien di halaman walk-in (pemilih pasien, bukan daftar) memakai tombol "Cari" ([domains/04-booking/ui.md](domains/04-booking/ui.md) §3 Komponen domain). Perilaku tabel: [design/04-components/04-data-table.md](design/04-components/04-data-table.md).

### 4.7 State

- State lokal (`useState`) hanya untuk UI. Tanpa library state global (Redux, Zustand).
- Tidak menyalin props ke state, kecuali form yang memang bisa diedit.
- Nilai turunan dihitung saat render, bukan disimpan di state.

### 4.8 Aksesibilitas, teks, dan tanggal

- Setiap input punya `Label`; galat dekat isian; tombol dengan teks atau `aria-label`; status selalu teks (warna opsional); dapat dioperasikan keyboard; fokus tidak berpindah saat polling. Daftar periksa WCAG 2.1 AA: [design/06-accessibility.md](design/06-accessibility.md).
- Teks UI mengikuti kata baku [design/05-ux-writing.md](design/05-ux-writing.md). Pusatkan format tanggal yang dibaca pengguna di `resources/js/lib/format-date.ts`. Untuk format bulan pendek kalender yang masih sebaris, lihat §4.3. Kunci tanggal internal seperti `data-day` (`resources/js/components/ui/calendar.tsx:194`) mengikuti kontrak komponen.

