# Komponen — indeks

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: komponen apa yang ada, di berkas mana tiap komponen dijelaskan, komponen mana yang dimiliki domain, aturan yang berlaku untuk seluruh kit, dan komponen kecil yang tidak punya berkas sendiri (Tabs). |
| Sumber kebenaran | `resources/js/components/ui/` (kit shadcn/ui "new-york"), `resources/js/components/` (komponen bersama), `resources/js/hooks/`, `resources/js/layouts/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [01-buttons-forms.md](01-buttons-forms.md), [02-cards-alerts-badges.md](02-cards-alerts-badges.md), [03-tables-lists.md](03-tables-lists.md), [04-data-table.md](04-data-table.md), [05-overlays-feedback.md](05-overlays-feedback.md), [../02-design-tokens.md](../02-design-tokens.md), [../03-layout-navigation.md](../03-layout-navigation.md), [../05-ux-writing.md](../05-ux-writing.md), [../06-accessibility.md](../06-accessibility.md), [../../README.md](../../README.md) |

Berkas ini hanya indeks dan aturan lintas-komponen. Definisi, anatomi, varian, token, teks, aksesibilitas, path kode, dan test penjaga tiap komponen ada di berkas kelompoknya. Nilai warna, radius, bayangan, dan ukuran ada di [../02-design-tokens.md](../02-design-tokens.md) dan tidak disalin ke sini.

## 1. Lima berkas kelompok

| Berkas | Isi |
|---|---|
| [01-buttons-forms.md](01-buttons-forms.md) | Tombol, toggle, isian, pilihan, saklar, kolom cari, pemilih tanggal, tata letak formulir |
| [02-cards-alerts-badges.md](02-cards-alerts-badges.md) | Kartu, alert, badge dan peta tone status, indikator kesegaran, pil perhatian |
| [03-tables-lists.md](03-tables-lists.md) | Tabel dasar dan daftar baris |
| [04-data-table.md](04-data-table.md) | Data Table: bar atas, filter, urutan, paginasi, keadaan kosong |
| [05-overlays-feedback.md](05-overlays-feedback.md) | Dialog, sheet, tooltip, menu, popover, lonceng dan panel notifikasi, toast, memuat/kosong/galat, halaman galat |

## 2. Daftar komponen → berkas

| Komponen | Berkas |
|---|---|
| Button | [01](01-buttons-forms.md) §1 |
| Toggle, ToggleGroup | [01](01-buttons-forms.md) §2 |
| Label, Input, Textarea | [01](01-buttons-forms.md) §3 |
| Select dan pengecualian pembungkus | [01](01-buttons-forms.md) §4 |
| InputError, penautan galat, FocusFirstError | [01](01-buttons-forms.md) §5 |
| Checkbox, Switch | [01](01-buttons-forms.md) §6 |
| PasswordInput, isian nomor HP dan OTP | [01](01-buttons-forms.md) §7 |
| SearchField | [01](01-buttons-forms.md) §8 |
| DatePickerFilter, DateRangeFilter, Kalender | [01](01-buttons-forms.md) §9 |
| TextLink, RowOpenButton, ExpandableText | [01](01-buttons-forms.md) §10 |
| Tata letak formulir, `CONTROL_SIZE` | [01](01-buttons-forms.md) §11 |
| Card | [02](02-cards-alerts-badges.md) §1 |
| Lembar konten | [02](02-cards-alerts-badges.md) §2 |
| Alert inline | [02](02-cards-alerts-badges.md) §3 |
| Kartu info | [02](02-cards-alerts-badges.md) §4 |
| Kartu angka | [02](02-cards-alerts-badges.md) §5 |
| Sumur label–nilai, daftar label–nilai | [02](02-cards-alerts-badges.md) §6 |
| Badge | [02](02-cards-alerts-badges.md) §7 |
| Peta tone status | [02](02-cards-alerts-badges.md) §8 |
| FreshnessIndicator | [02](02-cards-alerts-badges.md) §9 |
| Pil perhatian | [02](02-cards-alerts-badges.md) §10 |
| Table, daftar baris | [03](03-tables-lists.md) |
| Data Table, bar atas, filter pilihan, paginasi | [04](04-data-table.md) |
| Dialog konfirmasi | [05](05-overlays-feedback.md) §1 |
| Sheet, FormSheet, SheetActions | [05](05-overlays-feedback.md) §2 |
| Tooltip | [05](05-overlays-feedback.md) §3 |
| DropdownMenu | [05](05-overlays-feedback.md) §4 |
| Popover | [05](05-overlays-feedback.md) §5 |
| Lonceng, Panel notifikasi | [05](05-overlays-feedback.md) §6 |
| Toast (Sonner), `useFlashToast` | [05](05-overlays-feedback.md) §7 |
| Skeleton, Spinner, keadaan memuat/kosong/galat | [05](05-overlays-feedback.md) §8 |
| Halaman galat (`ErrorFrame`, `errors/show`) | [05](05-overlays-feedback.md) §9 |
| Tabs | bagian 6 berkas ini |
| Sidebar, menu bersarang, rel sidebar, Breadcrumb, kerangka halaman | [../03-layout-navigation.md](../03-layout-navigation.md) |

Istilah komponen yang didefinisikan di kelompok ini (Lonceng, Panel notifikasi, Pil perhatian, Kartu info, Kartu angka, Daftar label–nilai, Pemicu Select membungkus) ditunjuk satu baris per istilah di indeks istilah [../../README.md](../../README.md); definisinya hanya ada di berkas kelompok di atas.

## 3. Komponen milik domain

Komponen yang dipakai di satu domain atau logikanya khusus domain dijelaskan di `ui.md` domain pemiliknya, bagian Komponen domain. Berkas ini tidak mengulang isinya.

| Kelompok komponen domain | Berkas pemilik |
|---|---|
| Pendaftaran online, kartu sesi, ringkasan sukses, form walk-in | [../../domains/04-booking/ui.md](../../domains/04-booking/ui.md) |
| Antrean, baris antrean, kartu antrean hari ini | [../../domains/05-queue/ui.md](../../domains/05-queue/ui.md) |
| Kalender asisten, panel bertumpuk, dialog Pindahkan, stepper pemeriksaan | [../../domains/08-assistant-calendar/ui.md](../../domains/08-assistant-calendar/ui.md) |
| Odontogram, tombol gigi, legenda | [../../domains/07-odontogram/ui.md](../../domains/07-odontogram/ui.md) |
| Perilaku lonceng dan isi notifikasi (komponen kerangkanya di berkas 05) | [../../domains/09-notifications/ui.md](../../domains/09-notifications/ui.md) |
| Profil pasien, menu bagian pasien, dialog persetujuan data, halaman auth | [../../domains/01-auth-account/ui.md](../../domains/01-auth-account/ui.md) |
| Kunjungan, catatan medis, delegasi, tindak lanjut, riwayat | [../../domains/06-clinical-records/ui.md](../../domains/06-clinical-records/ui.md) |
| Jadwal praktik, sesi, jam buka cabang | [../../domains/03-schedule-sessions/ui.md](../../domains/03-schedule-sessions/ui.md) |
| Pengguna, dokter, cabang, undangan dan penugasan asisten | [../../domains/02-access-organization/ui.md](../../domains/02-access-organization/ui.md) |
| Laporan, ekspor, log audit, sesi aktif | [../../domains/10-reports-audit/ui.md](../../domains/10-reports-audit/ui.md) |
| Pengaturan admin (teks persetujuan, jenis kondisi gigi) | [../../domains/11-admin-settings/ui.md](../../domains/11-admin-settings/ui.md) |
| Status koneksi dan pengiriman WhatsApp | [../../domains/12-whatsapp-service/ui.md](../../domains/12-whatsapp-service/ui.md) |

## 4. Prinsip dan sumber komponen

- Pakai komponen kit di `resources/js/components/ui/` dan komponen bersama di `resources/js/components/`; ubah tampilan lewat token ([../02-design-tokens.md](../02-design-tokens.md)), bukan dengan menulis ulang komponen. Komponen domain baru hanya dibuat bila logikanya khusus domain atau dipakai di lebih dari satu tempat.
- Tanpa nilai mentah (heks, piksel, atau kelas arbitrer). Warna, radius, bayangan, gradasi, dan efek kaca hanya lewat token. Tanpa `dark:`. Warna aksi utama adalah `primary`.
- Varian dibuat dengan `cva`; jenis varian yang dirender dibaca test lewat atribut `data-variant` atau `data-tone` (bagian 7).
- Kata baku dan format tanggal: [../05-ux-writing.md](../05-ux-writing.md). Ukuran sentuh, kontras, dan fokus: [../06-accessibility.md](../06-accessibility.md).
- Notasi ukuran: nilai berbasis skala atau token bernama; kelas `grid-cols-[…]` berumus dipakai hanya bila menyatakan rasio atau rumus ukuran yang tidak dapat dinyatakan kelas standar; bila kelas grid standar memberi tata letak setara, pakai kelas standar. Contoh bentuk berumus di kode saat ini: `appointments/queue-today-card.tsx:27` (`text-[length:--spacing(8)]`), `odontogram/tooth-inspector-levels.tsx:227` (`grid-cols-[1fr_2fr]`), `odontogram/tooth-detail-line-guide.tsx:172`. Aturan notasi lengkap ada di [../02-design-tokens.md](../02-design-tokens.md).

## 5. Keadaan interaksi

Setiap komponen interaktif punya keadaan: normal, hover, fokus-keyboard, ditekan, nonaktif, dan memuat (bila memicu permintaan ke server).

- Fokus keyboard = garis luar (outline) solid 2 px dengan jarak 2 px berwarna `ring` (`focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring`), dipakai di Button (`ui/button.tsx:8`), Input (`ui/input.tsx:12`), Checkbox, Switch, Select, Tabs, Dialog, Sheet, dan komponen proyek lain. Garis luar, bukan bayangan. Berlaku juga untuk tombol `destructive` dan isian tidak sah; penanda galat tetap tepi `destructive` ditambah pesan teks.
- Fokus tidak boleh dihilangkan.
- Tidak sah = tepi `destructive` lewat `aria-invalid`.
- Nonaktif umumnya opasitas 50% (Button, Input, Select, Checkbox); pengecualian yang tetap terbaca: kotak centang terkunci ([01-buttons-forms.md](01-buttons-forms.md) §6).
- Aturan fokus untuk pembaca layar dan urutan Tab: [../06-accessibility.md](../06-accessibility.md).

## 6. Komponen lain: Tabs

Tab bergaris `components/ui/tabs.tsx` (`Tabs`, `TabsList`, `TabsTrigger`, `TabsContent`) di atas Radix Tabs. Tabs tidak punya berkas kelompok sendiri.

- `TabsList`: `flex items-end gap-8 border-b border-border`, tanpa latar (`tabs.tsx:29`).
- `TabsTrigger`: `h-11 md:h-10`, teks `text-base font-medium`, `gap-1.5`; tidak aktif `text-muted-foreground`, hover dan aktif `text-foreground`; garis bawah penanda aktif setebal `h-0.75` berwarna `foreground`; berat huruf sama di semua keadaan agar lebar tab tidak berubah; fokus mengikuti aturan bagian 5 (`tabs.tsx:42–48`).
- `TabsContent`: `tabIndex={-1}` agar urutan Tab menuju tab aktif lalu isi panel, karena panel selalu diawali kolom cari atau kontrol (`tabs.tsx:61–66`).
- Pemakai: halaman delegasi (`delegations/delegations-layout.tsx`); tab dikendalikan URL dengan state optimistis dan pil perhatian di dalam pemicu (pil: [02-cards-alerts-badges.md](02-cards-alerts-badges.md) §10). Menu bagian pasien memakai daftar tautan sendiri, bukan Tabs: [../../domains/01-auth-account/ui.md](../../domains/01-auth-account/ui.md).
- Test penjaga: `components/ui/tabs.test.tsx`.

## 7. Atribut penanda `data-variant` dan `data-tone`

Agar test tidak membaca kelas warna, komponen kit menampilkan jenis yang dirender sebagai atribut data:

| Komponen | Atribut | Sumber |
|---|---|---|
| Button | `data-variant` = nama varian (`default` bila tidak diisi; tidak ada bila `variant={null}`) | `ui/button.tsx:51–52` |
| Alert | `data-variant` = varian yang dirender | `ui/alert.tsx:45–46` |
| PaginationLink | `data-variant` | `ui/pagination.tsx:58–59` |
| Badge | `data-tone` bila `tone` dipakai, selain itu `data-variant`; varian bawaan dimatikan saat `tone` dipakai | `ui/badge.tsx:52–60` |

Aturan uji: asersi string kelas hanya untuk kelas yang memang tertulis sebagai ketentuan tampilan dan untuk penjaga token dan kit; jenis Button, Badge, Alert, dan PaginationLink diuji lewat atribut ini (Vitest `getAttribute`, Browser `dataset`). Pemetaan jenis ke token hanya diuji oleh test kit (`ui/button.test.tsx`, `ui/badge.test.tsx`, `ui/alert.test.tsx`). Warna yang ditimpa `className` pemakai tidak terbaca dari atribut. Daftar asersi kelas lain menunggu keputusan yang tercatat di [../../09-open-items.md](../../09-open-items.md) (OQ-110). Konvensi uji lengkap: [../../06-testing.md](../../06-testing.md).

## 8. Aturan kit lintas komponen

Setiap butir menyatakan aturan yang disetujui, keadaan kode saat ini, dan bahwa penerapannya di kode belum dilakukan serta menjadi pekerjaan terpisah: [../../09-open-items.md](../../09-open-items.md#pekerjaan-kode-terpisah).

- **Primitif paginasi kit.** Aturan: primitif paginasi kit yang tidak dipakai di produksi dihapus beserta test khususnya, dengan cakupan penghapusan diverifikasi. Keadaan kode: hanya pembungkus `Pagination` yang dipakai Data Table (`components/data-table/data-table-pagination.tsx:18,86`); `PaginationContent`, `PaginationItem`, `PaginationLink`, `PaginationPrevious`, `PaginationNext`, dan `PaginationEllipsis` tidak dipakai kode produksi, dan `PaginationPrevious`/`PaginationNext` masih merender teks "Sebelumnya" dan "Berikutnya" mulai 640 px (`ui/pagination.tsx:74–104`) yang diwajibkan test kit (`ui/pagination.test.tsx:101–112`). Pola paginasi yang dipakai: [04-data-table.md](04-data-table.md).
- **Varian kit tak terpakai.** Aturan: varian dan ekspor kit yang tak terpakai dihapus beserta test khususnya; varian bawaan Badge dipertahankan. Keadaan kode: Button `secondary` (`ui/button.tsx:18–19`), Badge `secondary`, `destructive`, `outline` (`ui/badge.tsx:14–19`), dan `SidebarRail` (`ui/sidebar.tsx:317–330,763`) masih ada; Button `secondary` ternyata masih dipakai penanda pilihan cepat di `date-filter-popover.tsx:98–100` ([01-buttons-forms.md](01-buttons-forms.md) §1), jadi penghapusannya menunggu keputusan penanda itu. Badge varian bawaan dipakai penanda "Baru" di kotak kalender (`assistant-calendar/appointment-card.tsx:155–158`). Rel sidebar milik [../03-layout-navigation.md](../03-layout-navigation.md).
- **Ukuran arbitrer kit.** Aturan: ukuran arbitrer di komponen kit diganti padanan skala yang setara, atau token bernama bila pemeriksaan visual menuntut ukuran tetap. Keadaan kode: `ui/tooltip.tsx:49` (`rounded-[2px]`), `ui/checkbox.tsx:15` (`rounded-[4px]`), `ui/select.tsx:68` dan `ui/dropdown-menu.tsx:43,231` (`min-w-[8rem]`), `ui/sidebar.tsx:329` (`w-[2px]`); ditemukan juga `ui/dialog.tsx:58` (`max-w-[calc(100%-2rem)]`) dan lebar/tinggi berbasis variabel Radix di `ui/select.tsx:85`, serta `ui/sidebar.tsx:240,253`, yang mungkin harus tetap karena mengikuti elemen lain.
- **Notasi token dan kelas tata letak.** Aturan: lihat bagian 4, butir notasi ukuran; bentuk berumus diganti kelas standar bila setara. Keadaan kode: tiga contoh di bagian 4 masih berumus.
- **Keadaan kosong.** Aturan umum tanpa ilustrasi dengan satu pengecualian animasi Data Table: [05-overlays-feedback.md](05-overlays-feedback.md) §8.

## Komponen terkait

- Token warna, tipografi, bayangan, jarak: [../02-design-tokens.md](../02-design-tokens.md).
- Kerangka halaman, sidebar, breadcrumb, tab menu: [../03-layout-navigation.md](../03-layout-navigation.md).
- Teks baku, label status, tanggal, pola pesan: [../05-ux-writing.md](../05-ux-writing.md).
- Fokus, kontras, ukuran sentuh, pembaca layar: [../06-accessibility.md](../06-accessibility.md).
- Nomor HP memakai komponen kit yang sudah ada tanpa komponen atau paket baru ([01-buttons-forms.md](01-buttons-forms.md) §7).
- Strategi dan konvensi test: [../../06-testing.md](../../06-testing.md). Struktur folder dan alur request: [../../02-architecture.md](../../02-architecture.md).

## Keputusan & alasan

- D-420 — Primitif paginasi kit yang tak dipakai dihapus beserta test khususnya agar kode produksi dan test memandu pembaca ke pola paginasi yang benar-benar dipakai.
- D-422 — Varian dan ekspor kit yang tak terpakai dihapus beserta test khususnya, varian bawaan Badge dipertahankan, agar kode baru tidak memakai ulang varian yang belum punya ketentuan tampilan proyek.
- D-423 — Ukuran arbitrer kit diganti padanan skala atau token bernama bila cek visual menuntut ukuran tetap, supaya ukuran tidak bersumber ganda.
- D-426 — Notasi ukuran memakai skala atau token bernama dan kelas grid standar bila setara, supaya pola berulang punya satu rujukan dan tanda kurung siku tidak otomatis dianggap pelanggaran.
- D-404 — Varian dibuat lewat `cva` dan jenisnya dibaca test dari `data-variant`/`data-tone`, bukan dari kelas warna.
- D-474 — Setiap topik punya satu pemilik; README ini hanya indeks dan menautkan ke pemilik.
