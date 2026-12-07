# Komponen — dialog, sheet, menu, toast, dan keadaan memuat/kosong/galat

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana dialog konfirmasi, sheet samping, tooltip, menu, popover, lonceng dan panel notifikasi, toast, serta keadaan memuat, kosong, dan galat dibangun; kapan memakai yang mana; dan apa teks serta aksesibilitasnya. |
| Sumber kebenaran | `resources/js/components/ui/` (`dialog`, `sheet`, `tooltip`, `dropdown-menu`, `popover`, `sonner`, `skeleton`, `spinner`), `resources/js/components/form-sheet.tsx`, `resources/js/hooks/use-flash-toast.ts`, `resources/js/hooks/use-is-phone.ts`, `resources/js/types/ui.ts`, `resources/js/components/notifications/notification-bell.tsx`, `resources/js/components/error-frame.tsx`, `resources/js/pages/errors/show.tsx`, `resources/js/components/appointments/cancel-appointment-dialog.tsx`, `app/Http/Middleware/KeepFlashDataOnPolling.php`, `routes/polling.php` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md), [01-buttons-forms.md](01-buttons-forms.md), [02-cards-alerts-badges.md](02-cards-alerts-badges.md), [03-tables-lists.md](03-tables-lists.md), [04-data-table.md](04-data-table.md), [../02-design-tokens.md](../02-design-tokens.md), [../03-layout-navigation.md](../03-layout-navigation.md), [../05-ux-writing.md](../05-ux-writing.md), [../06-accessibility.md](../06-accessibility.md), [../../02-architecture.md](../../02-architecture.md), [../../domains/09-notifications/ui.md](../../domains/09-notifications/ui.md) |

Warna, radius, bayangan, dan ukuran huruf disebut dengan nama token; nilainya ada di [../02-design-tokens.md](../02-design-tokens.md). Kelas Tailwind dikutip apa adanya dari kode beserta path:baris.

Kerangka tiap komponen: Kapan dipakai / tidak · Anatomi · Varian & semua keadaan · Token · Teks · Aksesibilitas · Path kode · Test penjaga. Bagian yang tidak berlaku ditulis "Tidak ada."

## 1. Dialog konfirmasi

**Kapan dipakai / tidak.** Dialog (`ui/dialog`) dipakai untuk aksi kritis yang menuntut keputusan sadar: membatalkan atau memindahkan jadwal, menolak pendaftaran, menandai tidak hadir, mencabut delegasi atau penugasan, memindahkan pasien ke akun lain, dan mengaktifkan teks persetujuan baru (pemakai: `appointments/cancel-appointment-dialog.tsx`, `appointments/reject-dialog.tsx`, `assistant-calendar/panels/status-confirm-dialog.tsx` (batal dan Tandai Tidak Hadir), `delegations/revoke-delegation-dialog.tsx`, `assistants/revoke-dialog.tsx`, `patients/account-transfer-dialog.tsx`, `admin/consent-text-activate.tsx`). Aksi biasa yang mudah diulang tidak memakai dialog. Formulir panjang memakai sheet (§2), bukan dialog.

**Anatomi.** `Dialog` → `DialogContent` (di tengah layar, overlay `bg-overlay`) berisi `DialogHeader` (`DialogTitle`, `DialogDescription`), isi (alasan, alert), dan `DialogFooter` (`ui/dialog.tsx:37–39,58,73–88`). Tombol tutup (ikon ×) di kanan atas dengan teks tersembunyi "Tutup" (`dialog.tsx:64–67`).

**Varian dan keadaan.**
- Ukuran: lebar penuh dikurangi 2 rem di ponsel, maksimum `sm:max-w-120` (480 px) mulai layar kecil; `rounded-2xl`, `p-6`, `shadow-float`, animasi masuk 200 ms (`dialog.tsx:58`).
- Footer: `flex flex-col-reverse gap-2 sm:flex-row sm:justify-end` (`dialog.tsx:88`). "Kembali" (`outline`) lalu aksi (`destructive` untuk yang merusak, `default` untuk lainnya); di ponsel susunan bertumpuk dengan aksi di atas.
- Memproses: tombol aksi `disabled` dengan Spinner di depan label (`cancel-appointment-dialog.tsx:112`).
- Galat bisnis dari server (lewat batas waktu, status berubah) tampil sebagai Alert `danger` di dalam dialog, tanpa toast tambahan (`cancel-appointment-dialog.tsx:77–78,90–93`).
- Sukses: dialog menutup dan toast sukses datang dari flash server (`:66`).

**Aturan isi.**
- Judul menyebut objeknya ("Batalkan pendaftaran {nama pasien}?"), bukan "Apakah Anda yakin?" (`cancel-appointment-dialog.tsx:84–86`).
- Isi: satu kalimat akibat; kolom alasan bila alasan wajib.
- Teks tombol aksi berupa kata kerja aksi (sama dengan judul), bukan "Ya" atau "OK".

**Fokus.** Untuk aksi merusak, fokus awal diletakkan di tombol "Kembali" (`onOpenAutoFocus` memanggil `preventDefault` lalu memfokuskan `backRef`, `cancel-appointment-dialog.tsx:143–147`). Esc menutup. Dialog dibuka lewat state, bukan `DialogTrigger`, sehingga pemakai mengembalikan fokus ke pemicu lewat `onCloseAutoFocus` (`:129–135,148`); fungsi bantu `focusTrigger` ada di `form-sheet.tsx:33–36`.

**Dialog persetujuan data.** Dialog yang menampilkan teks persetujuan data kepada pengguna adalah milik domain `01-auth-account`: [../../domains/01-auth-account/ui.md](../../domains/01-auth-account/ui.md). Isi teks persetujuan dirender oleh `consents/consent-text-body.tsx` sebagai Markdown sederhana (paragraf, daftar bernomor, dan teks **tebal**) dalam node React, sehingga HTML mentah tampil apa adanya dan tidak pernah dijalankan (`consent-text-body.tsx:9–40`; test `consent-text-body.test.tsx`). Dialog memakai kit Dialog di atas tanpa pola tambahan.

**Token.** `card`, `card-foreground`, `overlay`, `shadow-float`, `destructive`, `ring`. Lihat [../02-design-tokens.md](../02-design-tokens.md).

**Teks.** "Kembali", "Tutup" dan pola judul di atas; teks baku konfirmasi dan nada kalimat di [../05-ux-writing.md](../05-ux-writing.md). Teks tiap dialog milik domain pemakainya.

**Aksesibilitas.** Radix Dialog: fokus terkurung, `aria-labelledby` ke judul, `aria-describedby` ke deskripsi, Esc menutup. Tombol tutup punya nama aksesibel "Tutup".

**Path kode.** `components/ui/dialog.tsx`; contoh pola lengkap `components/appointments/cancel-appointment-dialog.tsx`.

**Test penjaga.** Dialog kit tidak punya test khusus; perilakunya diuji lewat test dialog pemakai (mis. `components/appointments/cancel-appointment-dialog.test.tsx`, `components/appointments/staff-cancel-appointment-dialog.test.tsx`) dan [../../06-testing.md](../../06-testing.md).

## 2. Sheet samping, FormSheet, dan SheetActions

**Kapan dipakai / tidak.** Sheet (`ui/sheet`) dipakai untuk formulir dan detail yang cukup panjang dan tidak memutus konteks halaman daftar: tambah/ubah baris, detail cepat pendaftaran, ringkasan sukses pendaftaran. Konfirmasi singkat memakai dialog (§1). Menu navigasi ponsel memakai sheet dari kiri selebar sidebar: [../03-layout-navigation.md](../03-layout-navigation.md).

**Anatomi.** `Sheet` → `SheetContent` (tombol tutup × dengan teks tersembunyi "Tutup", `size-11`, `sheet.tsx:73–76`) berisi `SheetHeader`, isi yang bergulir, dan `SheetFooter`. Bawaan kit: `fixed z-50 flex flex-col gap-4 shadow-float`, masuk 500 ms dan keluar 300 ms; sisi `right` `w-3/4 sm:max-w-sm` (`sheet.tsx:59–63`).

**FormSheet.** Pembungkus proyek untuk sheet formulir (`form-sheet.tsx:70–113`): sisi `bottom` penuh layar (`h-svh gap-0 border-t-0`) di ponsel (<768 px, `useIsPhone`, `use-is-phone.ts:4–18`), sisi `right` di tablet ke atas dengan `w-full gap-0 rounded-l-2xl sm:max-w-110` (440 px). Header `p-4 pr-14 md:p-6 md:pr-14`; judul `text-xl font-semibold`; deskripsi opsional `tabular-nums`; bila tanpa deskripsi, `aria-describedby` dilepas (`:92,99–108`). Props: `open`, `onOpenChange`, `onCloseAutoFocus`, `title`, `description`, `children`.

**SheetActions.** Footer tombol yang menempel di bawah: `border-t`, `p-4 md:p-6`; di ponsel tombol penuh lebar dan bertumpuk (utama di atas), di tablet ke atas rata kanan lewat `md:flex-row-reverse md:justify-start` (`form-sheet.tsx:131`). Tombol: "Simpan" (`submit`, `disabled` saat memproses, Spinner di depan label; label dapat diganti lewat `saveLabel`, mis. "Ajukan permintaan") dan "Kembali" (`outline`, `SheetClose`) (`:119–146`). Atribut uji `saveTestId` dan `cancelTestId` wajib diberikan pemakai.

**FocusFirstError dan errorProps.** Lihat [01-buttons-forms.md](01-buttons-forms.md) §5. Sheet dibuka lewat state sehingga fokus dikembalikan ke tombol pemicu secara manual dengan `focusTrigger(event, testId)` (`form-sheet.tsx:29–36`).

**Token.** `card`, `shadow-float`, `border`. **Teks.** "Simpan", "Kembali", "Tutup"; judul tiap sheet milik halaman pemakainya. **Aksesibilitas.** Radix Dialog di balik Sheet: fokus terkurung, Esc menutup, judul wajib (`SheetTitle`); tombol tutup berukuran sentuh 44 px.

**Path kode.** `components/ui/sheet.tsx`, `components/form-sheet.tsx`, `hooks/use-is-phone.ts`.

**Test penjaga.** `components/form-sheet.test.tsx`, `components/form-sheet-control-size.test.tsx`.

## 3. Tooltip

**Kapan dipakai / tidak.** Hanya sebagai tambahan nama untuk tombol hanya-ikon (mis. lonceng, "Notifikasi", `notification-bell.tsx:163`). Informasi penting tidak boleh hanya ada di tooltip karena tidak muncul di layar sentuh; nama aksesibel tetap `aria-label` pada tombolnya.

**Anatomi.** `Tooltip` membungkus dirinya dengan `TooltipProvider` (`delayDuration` bawaan 0) → `TooltipTrigger` → `TooltipContent` (`ui/tooltip.tsx:5–16`). Isi: latar `primary`, teks `primary-foreground`, `rounded-md px-3 py-1.5 text-xs max-w-sm`, panah kecil (`tooltip.tsx:42–49`).

**Varian dan keadaan.** Satu tampilan; muncul saat hover atau fokus keyboard, hilang dengan Esc atau saat fokus pergi. Tidak ada keadaan lain.

**Token.** `primary`, `primary-foreground`. **Teks.** Satu frasa pendek yang sama dengan `aria-label`. **Aksesibilitas.** Radix Tooltip: muncul saat fokus, bukan hanya hover.

**Path kode.** `components/ui/tooltip.tsx`. **Test penjaga.** Tidak ada test khusus; dicakup test pemakai (`components/app-top-bar.test.tsx`).

## 4. Menu (DropdownMenu)

**Kapan dipakai / tidak.** Menu aksi kontekstual: menu pengguna di bar atas (`user-menu-content.tsx`, `app-top-bar.tsx`), menu status janji temu di panel kalender (`assistant-calendar/panels/appointment-status-menu.tsx`), menu di baris pasien dan pengguna (`patients/patient-profile-panel.tsx`, `admin/user-cells.tsx`). Aksi utama halaman tidak disembunyikan di menu.

**Anatomi.** `DropdownMenu` → `DropdownMenuTrigger` → `DropdownMenuContent` (lewat Portal, latar `popover`, teks `popover-foreground`, animasi masuk/keluar) berisi `DropdownMenuItem`, label, pemisah, kelompok (`ui/dropdown-menu.tsx:7–82`).

**Varian dan keadaan.** Butir: sorot `accent` saat fokus; `variant="destructive"` berteks `destructive-foreground` dengan sorot `destructive/10` (`dropdown-menu.tsx:74–82`); butir `disabled` redup.

**Token.** `popover`, `popover-foreground`, `accent`, `destructive-foreground`. **Teks.** Label butir kata kerja pendek. **Aksesibilitas.** Radix Menu: panah, huruf pertama untuk lompat, Esc menutup dan fokus kembali ke pemicu.

**Path kode.** `components/ui/dropdown-menu.tsx`. **Test penjaga.** `components/user-menu-content.test.tsx`, `components/app-top-bar.test.tsx`.

## 5. Popover

**Kapan dipakai / tidak.** Panel kecil yang melayang dekat pemicunya dan berisi kontrol (bukan sekadar menu butir): kerangka pemilih tanggal (`date-filter-popover.tsx`, [01-buttons-forms.md](01-buttons-forms.md) §9). Untuk daftar butir aksi, pakai menu (§4); untuk keterangan pendek, tooltip (§3). Panel notifikasi sengaja bukan Popover (§6).

**Anatomi.** `Popover` → `PopoverTrigger` → `PopoverContent` (Portal, latar `popover`, animasi masuk/keluar, `align` dan `sideOffset` dari pemakai) (`ui/popover.tsx:28–36`). Pemakai pemilih tanggal menambah `collisionPadding` 16 dan membatasi tinggi pada ruang tersedia.

**Token.** `popover`, `popover-foreground`, `border`. **Teks.** Tidak ada bawaan. **Aksesibilitas.** Radix Popover: Esc menutup dan fokus kembali ke pemicu; isi dapat difokus dengan Tab.

**Path kode.** `components/ui/popover.tsx`. **Test penjaga.** `components/ui/popover.test.tsx`.

## 6. Lonceng dan Panel notifikasi

Bagian ini memiliki **definisi dua istilah komponen**; perilaku domain (jenis notifikasi, siapa menerima, isi pesan, aturan tandai dibaca) milik [../../domains/09-notifications/ui.md](../../domains/09-notifications/ui.md) dan [../../domains/09-notifications/spec.md](../../domains/09-notifications/spec.md).

**Lonceng.** Tombol ikon bulat di bar atas yang membuka Panel notifikasi (`notifications/notification-bell.tsx:137–165`).
- Tombol `Button` `ghost` `icon` bergaya kaca (token `glass`, `glass-border`, `glass-hover`, `shadow-glass`), ikon `Bell` `size-5` (`:148–152`).
- Titik penanda ada bila jumlah belum dibaca > 0: `absolute top-2.5 right-2.5 size-2.5 rounded-full bg-danger-solid ring-2 ring-glass-border`, `aria-hidden` (`:156–159`). Ukuran titik (kode: `size-2.5`) masih berselisih dengan angka yang tertulis di test (8 px): [../../09-open-items.md](../../09-open-items.md#oq-132).
- Nama aksesibel: "Notifikasi" bila tidak ada yang belum dibaca, "Notifikasi, N belum dibaca" bila ada (`:61–62`). Tooltip "Notifikasi" (`:163`).
- Jumlah belum dibaca berasal dari polling tiap 10 detik (`POLLING_INTERVAL_SLOW_MS` = 10000, `hooks/use-polling.ts:5`) ke rute polling `unreadCount` (`notification-bell.tsx:51–54`); setelah tandai dibaca, jumlah langsung diambil dari flash `unread_count` respons; nilai yang paling akhir diterima yang tampil (`:228–242`).

**Panel notifikasi.** Panel yang terbuka di bawah lonceng (`notification-bell.tsx:166–221`).
- Dibangun dari Radix Dialog modal **tanpa Portal dan tanpa Overlay** (tanpa paket popover tambahan), diposisikan relatif terhadap lonceng: mulai 768 px lebar 380 px rata kanan dengan jarak 8 px; di ponsel selebar layar dengan margin 8 px tepat di bawah bar atas 56 px (`:44–45`, kelas `fixed inset-x-2 top-14 z-30 … max-h-[70svh]` pada `:172`). Latar `popover`, `rounded-2xl`, `shadow-float`.
- Kepala: judul "Notifikasi" (`h`, fokus awal diarahkan ke judul lewat `tabIndex={-1}`, `:170–183`), `Badge tone="neutral"` berisi jumlah belum dibaca, dan tombol "Tandai semua dibaca" (`ghost` `sm`, `h-11 md:h-8`) — keduanya hanya tampil bila ada yang belum dibaca (`:186–209`).
- Isi bergulir (`overflow-y-auto`), dimuat lewat partial reload `notifications` saat panel dibuka (`:65–70`). Tanpa toast dan tanpa tautan "Lihat semua".
- Keadaan isi (`PanelBody`, `:244–317`):

| Keadaan | Tampilan |
|---|---|
| Memuat | Tiga baris skeleton setinggi baris asli (`SKELETON_ROWS`, `:38`), `aria-busy="true"`, teks tersembunyi "Memuat notifikasi" (`:259–271`) |
| Galat | Teks `role="alert"` "Gagal memuat notifikasi." dan tombol `ghost` `sm` "Coba lagi" (`:274–293`) |
| Kosong | "Belum ada notifikasi." (`text-sm text-muted-foreground`, rata tengah) |
| Berisi | Daftar butir (`NotificationRow`, `:319`): tiap butir sebuah `Button` `ghost` `min-h-16`; titik status `size-2` (`bg-brand-pink` bila belum dibaca) `aria-hidden`; teks tersembunyi "Belum dibaca"; judul (nama pasien atau pesan) tebal bila belum dibaca; pesan abu; waktu relatif `text-xs tabular-nums` |

- Aksesibilitas: judul menjadi nama panel; arti belum-dibaca juga lewat huruf tebal dan teks tersembunyi, bukan hanya titik pink; Esc menutup dan fokus kembali ke lonceng.

Letak tombol/baris hari-tanggal di panel, pop-up aksi massal, dan alasan perubahan jam adalah hal domain notifikasi: lihat [../../domains/09-notifications/ui.md](../../domains/09-notifications/ui.md).

**Path kode.** `components/notifications/notification-bell.tsx`. **Test penjaga.** `components/notifications/notification-bell.test.tsx`; pola uji polling di [../../06-testing.md](../../06-testing.md).

## 7. Toast (Sonner)

**Kapan dipakai / tidak.**

| Situasi | Pakai |
|---|---|
| Hasil aksi yang sudah selesai (tersimpan, disetujui, dibatalkan) | Toast |
| Galat validasi kolom | Pesan di bawah kolom ([01-buttons-forms.md](01-buttons-forms.md) §5), bukan toast |
| Aturan bisnis yang memblokir dan perlu diperbaiki di tempat | Alert `danger` dekat sumbernya ([02-cards-alerts-badges.md](02-cards-alerts-badges.md) §3); tidak ditambah toast error |
| Galat server atau koneksi saat aksi | Toast `error` |
| Data polling basi | Indikator kesegaran di blok ([02-cards-alerts-badges.md](02-cards-alerts-badges.md) §9), bukan toast berulang |
| Konfirmasi sebelum aksi kritis | Dialog (§1) |

Toast yang menyangkut pasien tertentu menyebut nama pasien agar tidak tertukar antar-anggota keluarga.

**Konfigurasi `Toaster`.** Dipasang satu kali di akar aplikasi (`resources/js/app.tsx:19`) dan memanggil `useFlashToast()` sendiri (`ui/sonner.tsx:8`). Opsi (`sonner.tsx:11–44`): posisi `top-right`; maksimal 3 toast terlihat (`visibleToasts`); tombol tutup selalu ada (`closeButton`); tanpa `richColors`; ikon status `size-5` berwarna `-solid` (success `CircleCheck`, info `Info`, warning `TriangleAlert`, error `CircleAlert`); toast berradius `rounded-2xl` dengan `shadow-float`; tepi per jenis `-border`; judul `text-sm font-semibold`; deskripsi `text-sm text-muted-foreground`; latar `card`, teks `card-foreground`, tepi `border` lewat variabel Sonner. CSS bawaan Sonner tidak berlapis, sehingga kelas Tailwind memakai pengubah `!`.

**Jenis dan durasi.** Durasi per jenis diatur di `use-flash-toast.ts:7–12`: `success` 4000 ms, `info` 5000 ms, `warning` 6000 ms, `error` tidak hilang otomatis (`Infinity`). Toast yang dipanggil dari klien memberi durasi yang sama (contoh `toast.error(…, { duration: Infinity })` di `assistant-calendar/panels/use-move-submit.ts:71`).

**Sumber toast.**
1. **Flash dari Laravel (utama).** Server mengirim `Inertia::flash('toast', { type, message, description? })` dengan `type` salah satu `success|info|warning|error` (`types/ui.ts:14–18`); hook mendengarkan peristiwa `flash` router dan memanggil `toast[type]` (`use-flash-toast.ts:14–29`).
2. **Dari klien.** Hanya untuk kejadian yang tidak melewati server (mis. kegagalan kirim di panel kalender: `use-walk-in-submit.ts:128`, `use-move-submit.ts:137,154`).
3. **Aksi di dalam toast** (opsional, paling banyak satu): tidak untuk "Urungkan" karena fitur itu tidak ada.

**Polling tidak menghabiskan flash.** Permintaan polling memakai sesi web tetapi tidak boleh "memakai" flash milik redirect yang belum tiba; middleware `KeepFlashDataOnPolling` memanggil `session()->reflash()` sebelum meneruskan permintaan, sehingga berlaku juga untuk 403/404/429 (`app/Http/Middleware/KeepFlashDataOnPolling.php:9–22`, dipasang pada grup rute `polling.` di `routes/polling.php:11`). Alur polling: [../../02-architecture.md](../../02-architecture.md) (bagian Polling).

**Token.** `card`, `card-foreground`, `border`, `success-solid`, `info-solid`, `warning-solid`, `danger-solid`, `success-border`, `info-border`, `warning-border`, `danger-border`, `muted-foreground`, `shadow-float`. Lihat [../02-design-tokens.md](../02-design-tokens.md).

**Teks.** Pesan dan deskripsi berasal dari server berbahasa Indonesia; pola kalimat di [../05-ux-writing.md](../05-ux-writing.md). Teks akhir pesan konflik versi pada simpanan klinis juga ditulis di berkas itu; berkas ini tidak menyalinnya. Label bawaan Sonner (wilayah pengumuman dan tombol tutup) masih berbahasa Inggris dan belum diganti; teks Indonesianya belum ditetapkan: butir terbuka OQ baru (nomor diberikan A) di [../../09-open-items.md](../../09-open-items.md).

**Aksesibilitas.** Sonner hanya memiliki satu wilayah `aria-live="polite"` untuk semua jenis, termasuk error; pengumuman tegas per jenis tidak didukung versi yang terpasang (`package.json` meminta `sonner ^2.0.0`) `[VERIFIKASI]` periksa ulang perilaku `aria-live` saat versi Sonner dinaikkan. Karena error tidak hilang otomatis dan tombol tutup selalu ada, pesan gagal tidak terlewat. Tombol tutup bawaan Sonner berukuran kecil dan dibiarkan bawaan.

**Dimensi bawaan Sonner.** Pada layar sempit (≤600 px) toast selebar layar dengan tepi 16 px, di atasnya lebar 356 px dengan tepi 24 px `[VERIFIKASI]` perilaku paket Sonner, belum diperiksa ulang pada versi terpasang.

**Hal terbuka.** Toast kanan atas dapat menutupi tombol tutup panel kalender yang juga di kanan atas; posisi toast global tidak diubah dan keputusan belum ada: [../../09-open-items.md](../../09-open-items.md#oq-71).

**Path kode.** `components/ui/sonner.tsx`, `hooks/use-flash-toast.ts`, `types/ui.ts`.

**Test penjaga.** `components/ui/sonner.test.tsx`, `hooks/use-flash-toast.test.tsx`.

## 8. Memuat, kosong, dan galat

**Memuat pertama.** Skeleton memakai layout akhir: tiap nilai diganti balok `Skeleton` seukuran nilainya (judul dan label langsung tampil), tanpa lompatan layout saat data datang. `Skeleton` kit berlatar `primary/10` dengan `animate-pulse` dan `rounded-md` (`ui/skeleton.tsx:7`); pemakai menimpa latar menjadi `bg-muted` (contoh `live/freshness-indicator.tsx:86`, `notifications/notification-bell.tsx:266–267`). Tanpa animasi kilau bergradasi; hanya denyut opasitas. Daftar yang dimuat sedang menjadi `aria-busy="true"` dengan teks tersembunyi pemberi tahu.

**Memuat ulang (polling, filter).** Nilai lama tetap tampil; tidak ada skeleton ulang; fokus dan posisi gulir tidak berpindah (`preserveState`/`preserveScroll`, [01-buttons-forms.md](01-buttons-forms.md) §8).

**Spinner.** Ikon `Loader2Icon` `size-4 animate-spin` dengan `role="status"` dan nama aksesibel bawaan "Loading" (`ui/spinner.tsx:5–12`); dipakai di dalam tombol yang sedang memproses (`form-sheet.tsx:133`) dan di kolom cari (nama diganti "Memuat hasil", `search-field.tsx:92`). Nama bawaan berbahasa Inggris dan belum diganti: butir terbuka OQ baru (nomor diberikan A) di [../../09-open-items.md](../../09-open-items.md).

**Kosong (aturan umum).** Bingkai dan judul kartu atau tabel tetap; satu kalimat penjelas dan, bila ada, satu aksi. Tanpa ilustrasi dan tanpa emoji. Contoh dari kode: "Belum ada notifikasi." (panel notifikasi), "Tidak ada permintaan perubahan yang menunggu persetujuan." (`pages/staff/change-requests/index.tsx:24`). **Pengecualian:** tabel kosong pada Data Table memakai animasi; aturannya dimiliki [04-data-table.md](04-data-table.md). Pada tabel `ui/table` biasa, keadaan kosong = tabel tidak hilang, judul semua kolom tetap ada, tepat satu baris isi, dan sel pesan menjangkau semua kolom (harapan test di `components/ui/empty-table-expectation.ts:6–25`); pola tabel dan daftar: [03-tables-lists.md](03-tables-lists.md).

**Nol yang nyata.** Ditulis "0" biasa, bukan "—" (kartu angka: `pages/staff/reports/index.tsx:211`). "—" hanya untuk nilai yang tidak ada ([02-cards-alerts-badges.md](02-cards-alerts-badges.md) §6).

**Galat memuat blok.** Di dalam blok yang gagal, bukan halaman galat penuh: teks `role="alert"` dan tombol `ghost` "Coba lagi" (contoh panel notifikasi, §6). Untuk blok yang di-poll tidak ada keadaan galat terpisah; data basi ditangani FreshnessIndicator ([02-cards-alerts-badges.md](02-cards-alerts-badges.md) §9).

**Aksesibilitas.** Skeleton dan spinner membawa teks atau `role="status"` agar pembaca layar tahu sedang memuat; keadaan kosong dan galat selalu berupa teks.

**Path kode.** `components/ui/skeleton.tsx`, `components/ui/spinner.tsx`, `components/ui/empty-table-expectation.ts`. **Test penjaga.** `components/live/freshness-indicator.test.tsx`; harapan kosong tabel dipakai test tabel (`components/ui/table.test.tsx`).

## 9. Halaman galat global

Halaman galat 403, 404, 419, 500, dan 503 (`lang/id/errors.php:3–9`) memakai `pages/errors/show.tsx`: kerangka aplikasi bila pengguna masuk, kerangka publik bila tamu (`ErrorFrame`, `components/error-frame.tsx:12–17`). Isi: bagian rata tengah `data-test="error-page"` berisi kode status kecil (`text-base font-medium text-muted-foreground tabular-nums`), judul `h1` (`text-2xl font-semibold`), satu kalimat pesan, dan satu tombol utama "Kembali ke Beranda" (`Button asChild` `h-11 w-full md:h-10 md:w-auto`, `data-test="error-home-link"`) ke rute beranda (`pages/errors/show.tsx:21–45`). Props hanya `status`, `title`, `message`; teks berasal dari `lang/id/errors.php`, tanpa pesan exception (`:8–11`). Batasan: alamat yang tidak punya rute tidak melewati middleware `web`, sehingga pengguna masuk melihat kerangka publik; tombolnya tetap membawa ke beranda sesuai peran (`error-frame.tsx:7–11`). Keadaan halaman global lain (wajib ganti sandi, wajib setujui teks baru, onboarding asisten) ada di [../03-layout-navigation.md](../03-layout-navigation.md) bagian Keadaan halaman global.

Token: `muted-foreground`; teks baku halaman galat: [../05-ux-writing.md](../05-ux-writing.md). Test: `pages/errors/show.test.tsx`.

## Komponen terkait

- Tombol, kolom, FormSheet dan galat kolom: [01-buttons-forms.md](01-buttons-forms.md).
- Alert, badge, FreshnessIndicator: [02-cards-alerts-badges.md](02-cards-alerts-badges.md).
- Tabel, Data Table, kosong tabel: [03-tables-lists.md](03-tables-lists.md), [04-data-table.md](04-data-table.md).
- Notifikasi (perilaku domain): [../../domains/09-notifications/ui.md](../../domains/09-notifications/ui.md). Persetujuan data: [../../domains/01-auth-account/ui.md](../../domains/01-auth-account/ui.md).

## Hal terbuka

- Titik lonceng 8 px (test) vs 10 px (kode): [../../09-open-items.md](../../09-open-items.md#oq-132).
- Toast menutupi tombol tutup panel kalender: [../../09-open-items.md](../../09-open-items.md#oq-71).
- Teks Indonesia untuk label bawaan Sonner dan nama Spinner: OQ baru (nomor diberikan A) di [../../09-open-items.md](../../09-open-items.md).

## Keputusan & alasan

- D-421 — Keadaan kosong memakai satu aturan umum tanpa ilustrasi, dengan pengecualian animasi Data Table, supaya tampilan kosong konsisten dan pengecualiannya satu.
- D-495 — Teks akhir pesan konflik versi pada simpanan klinis ("Catatan sudah diubah orang lain, muat ulang") dimiliki `05-ux-writing.md`; berkas ini hanya menautkan agar teks tidak ganda.
- D-473 — Ukuran atau perilaku yang belum diputuskan (titik lonceng, posisi toast) dicatat sebagai butir terbuka, bukan ditebak.
