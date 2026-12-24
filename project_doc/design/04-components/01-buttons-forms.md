# Komponen — tombol dan formulir

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana tombol, isian, pilihan, saklar, kolom cari, isian tanggal formulir, dan kotak pilihan banyak dibangun dan berperilaku di semua halaman; apa ukuran, keadaan, teks bawaan, dan aksesibilitasnya; dan komponen kit mana yang tidak dipakai. |
| Sumber kebenaran | `resources/js/components/ui/` (`button`, `toggle`, `toggle-group`, `input`, `textarea`, `label`, `select`, `checkbox`, `switch`), `resources/js/components/form-sheet.tsx`, `input-error.tsx`, `password-input.tsx`, `search-field.tsx`, `list-search.ts`, `text-link.tsx`, `resources/js/hooks/use-debounced-search.ts`, `resources/js/components/schedules/practice-fields.tsx`, `resources/js/components/{date-field,single-date-calendar,time-input,multi-combobox}.tsx`, `resources/js/components/ui/command.tsx`, `resources/js/lib/{time-input-text,popover-collision}.ts` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md), [02-cards-alerts-badges.md](02-cards-alerts-badges.md), [03-tables-lists.md](03-tables-lists.md), [04-data-table.md](04-data-table.md), [05-overlays-feedback.md](05-overlays-feedback.md), [../02-design-tokens.md](../02-design-tokens.md), [../05-ux-writing.md](../05-ux-writing.md), [../06-accessibility.md](../06-accessibility.md), [../../06-testing.md](../../06-testing.md) |

Semua warna, radius, bayangan, dan ukuran huruf di bawah disebut dengan nama token; nilainya ada di [../02-design-tokens.md](../02-design-tokens.md) dan tidak disalin ke sini. Kelas Tailwind yang dikutip dari kode ditulis apa adanya beserta path:baris.

Kerangka tiap komponen: Kapan dipakai / tidak · Anatomi · Varian & semua keadaan · Token · Teks · Aksesibilitas · Path kode · Test penjaga. Bagian yang tidak berlaku ditulis "Tidak ada."

## 1. Button

**Kapan dipakai / tidak.** Dipakai untuk setiap aksi yang mengubah keadaan atau membuka sesuatu (simpan, kirim, tutup, buka panel). Tautan ke halaman lain memakai `asChild` agar elemennya tetap `<a>` (`button.tsx:41,47`). Tautan di dalam kalimat memakai TextLink (§10), bukan Button varian `link`. Aksi yang menghapus atau menolak memakai varian `destructive` dan selalu lewat dialog konfirmasi ([05-overlays-feedback.md](05-overlays-feedback.md) §1). Di halaman biasa, pemicu aksi merusak atau menolak itu berupa `outline` bertuliskan merah (`danger-foreground`).

**Anatomi.** Satu elemen `<button>` (atau elemen anak bila `asChild`), isi teks dan/atau ikon lucide. Ikon tanpa ukuran eksplisit mendapat `size-4` dan tidak menerima klik (`button.tsx:8`). Jarak ikon-teks `gap-2`. Tombol hanya-ikon wajib memberi `aria-label` (§Aksesibilitas).

**Varian dan keadaan.**

| Varian | Tampilan (kelas di `button.tsx`) | Dipakai untuk |
|---|---|---|
| `default` | latar `primary-gradient`, teks `primary-foreground`, bayangan `shadow-primary`, hover/aktif menggelapkan lewat `brightness` (`:13`) | Aksi utama satu per tampilan: Simpan, Kirim, Daftar |
| `destructive` | latar `destructive`, teks `primary-foreground`, hover `destructive/90` (`:15`) | Konfirmasi tolak, batalkan, cabut; dipakai di 12 berkas dialog konfirmasi (mis. `components/appointments/reject-dialog.tsx:123`, `components/assistants/revoke-dialog.tsx:81`) |
| `outline` | tepi `input`, latar `card`, hover `accent` (`:17`) | Aksi sekunder: Kembali, Batal, pemicu filter |
| `ghost` | tanpa latar, hover `accent` (`:20`) | Aksi tersier dan tombol ikon di dalam kolom |
| `link` | teks `primary`, garis bawah saat hover (`:21`) | Aksi sebaris yang berupa teks: tombol teks di sel baris tabel yang membuka detail (`row-open-button.tsx:17`), "Tampilkan selengkapnya" / "Tampilkan lebih sedikit" (`expandable-text.tsx:44–55`; lebar kolom tidak ditentukan tombol, D-955: [03-tables-lists.md](03-tables-lists.md) §Tampilkan selengkapnya) |
| `secondary` | latar `secondary`, teks `secondary-foreground` (`:19`) | Penanda pilihan cepat yang aktif di popover tanggal (`date-filter-popover.tsx:98–100`); varian dipertahankan: Varian kit yang tak terpakai di bawah |

Aturan warna: gradien `primary` hanya untuk aksi utama (`default`), satu per tampilan; aksi utama halaman laporan adalah menu "Ekspor" (`reports/report-export-menu.tsx:37,58`; penamaan Unduh/Ekspor: [../05-ux-writing.md](../05-ux-writing.md); komponen domain: [../../domains/10-reports-audit/ui.md](../../domains/10-reports-audit/ui.md)). Evaluasi kontras teks pada titik gradien: [../../09-open-items.md](../../09-open-items.md#oq-126).

Ukuran: `default` `h-11 px-4 py-2 md:h-10` (`:24`); `sm` `h-8` (`:25`); `lg` `h-10` (`:26`); `icon` `size-11 md:size-10` (`:27`). Tombol di baris tabel dan di bar kecil menimpa tinggi menjadi `h-11 md:h-8` agar sasaran sentuh ponsel tetap 44 px (mis. `notifications/notification-bell.tsx:198` "Tandai semua dibaca", `live/freshness-indicator.tsx:68` "Muat ulang").

Keadaan: fokus = garis luar solid 2 px, offset 2 px, warna `ring` (`:8`); `disabled` = opasitas 50% dan tidak menerima pointer (`:8`); tidak sah = tepi `destructive` lewat `aria-invalid` (`:8`); memproses = tombol `disabled` dengan Spinner ([05-overlays-feedback.md](05-overlays-feedback.md) §8) di depan label, label tidak berubah (`form-sheet.tsx:145–148`). Alasan tombol nonaktif harus terlihat di dekatnya (alert atau teks bantuan); contoh tombol "Daftar" di alur pendaftaran: [../01-principles-brand.md](../01-principles-brand.md) §Dari video alur pendaftaran.

**Token.** Warna `primary`, `primary-foreground`, `destructive`, `accent`, `secondary`, `input`, `card`, `ring`; gradien `primary-gradient`; bayangan `shadow-primary`; radius kontrol. Nama dan nilai: [../02-design-tokens.md](../02-design-tokens.md); radius: [../02-design-tokens-ukuran.md](../02-design-tokens-ukuran.md) §7.3 Radius.

**Teks.** Label tombol berupa kata kerja Indonesia pendek; teks baku (Simpan, Kembali, Batal, Muat ulang, Tandai semua dibaca) dan penamaan Unduh/Ekspor ada di [../05-ux-writing.md](../05-ux-writing.md). Bawaan `SheetActions`: "Simpan" dan "Kembali" (`form-sheet.tsx:136,155`).

**Aksesibilitas.** Tinggi sentuh 44 px di ponsel, 40 px mulai 768 px. Tombol hanya-ikon memakai `aria-label` (contoh `password-input.tsx:29–31`) dan, bila ada tooltip, tooltip hanya tambahan. Status "memproses" tidak diumumkan oleh tombol; spinner membawa `role="status"`. Aturan fokus dan kontras: [../06-accessibility.md](../06-accessibility.md).

**Atribut penanda.** `data-slot="button"` dan `data-variant` berisi nama varian yang dirender (`default` bila tidak diisi; tidak ada bila `variant={null}`) (`button.tsx:51–52`). Test membaca `data-variant`, bukan kelas warna.

**Path kode.** `resources/js/components/ui/button.tsx`.

**Test penjaga.** `components/ui/button.test.tsx` (varian, `data-variant`, `asChild`, ukuran); `components/form-sheet-control-size.test.tsx` (kelas `CONTROL_SIZE` sama dengan ukuran bawaan Button dan Input); `tests/Browser/TouchTargetSizeTest.php` (tombol kirim dan kolom isian bertinggi 44 px di 390 px dan 40 px mulai 768 px pada halaman Masuk dan Daftar, serta pemicu Select).

**Varian kit yang tak terpakai.**
- *Aturan:* varian dan ekspor kit yang terbukti tak terpakai dihapus beserta test khususnya. Varian Button `secondary` tidak termasuk karena terdaftar di kit dan masih dipakai.
- *Keadaan kode:* varian `secondary` terdaftar di `ui/button.tsx:18–19` dengan warna token `--secondary` (`resources/css/app.css:152`) dan dipakai untuk penanda pilihan cepat yang aktif di popover tanggal (`date-filter-popover.tsx:98–100`). Penanda itu bukan hal terbuka.
- *Sisa penghapusan:* Badge `secondary`, `destructive`, `outline` dan `SidebarRail` beserta test khususnya dikerjakan sebagai [pekerjaan kode terpisah](../../09-open-items.md#pekerjaan-kode-terpisah); Badge: [02-cards-alerts-badges.md](02-cards-alerts-badges.md) §7.

## 2. Toggle dan ToggleGroup

**Kapan dipakai / tidak.** Pilihan satu-dari-beberapa yang langsung berlaku tanpa tombol Simpan dan selalu terlihat semuanya: ganti tampilan tabel/kartu (`data-table/list-view-switch.tsx`), mode odontogram (`odontogram/odontogram-mode-switch.tsx`), tampilan kalender (`assistant-calendar/toolbar-view-toggle.tsx`), pilihan di filter laporan (`reports/report-filters.tsx`), pilihan di dialog pindah akun (`patients/account-transfer-dialog.tsx`). Untuk pilihan dengan banyak opsi atau opsi panjang, pakai Select (§4). Untuk pengaturan hidup/mati dengan arti jelas, pakai Switch (§6).

**Anatomi.** `ToggleGroup` (`type` single atau multiple dari Radix) berisi `ToggleGroupItem`; item di tepi dalam grup tanpa radius, item pertama dan terakhir berradius (`toggle-group.tsx:29,61`). Varian dan ukuran grup diwariskan ke item lewat konteks (`toggle-group.tsx:8–13,49–60`).

**Varian dan keadaan.** Varian `default` (tanpa latar) dan `outline` (tepi `input`, bayangan `shadow-xs`) (`toggle.tsx:11–15`). Ukuran: `default` `h-11 min-w-11 md:h-10 md:min-w-10`, `sm` `h-8`, `lg` `h-10` (`toggle.tsx:16–20`). Aktif = `data-[state=on]` berlatar `accent`; hover = latar `muted`; `disabled` opasitas 50%.

**Token.** `accent`, `accent-foreground`, `muted`, `muted-foreground`, `input`. Lihat [../02-design-tokens.md](../02-design-tokens.md).

**Teks.** Tidak ada teks bawaan; label dari pemakai. Tidak ada.

**Aksesibilitas.** Radix memberi `aria-pressed` (Toggle) atau `role="radio"`/`aria-checked` (grup single) dan navigasi panah. Item hanya-ikon wajib `aria-label`. Arti pilihan aktif tidak boleh hanya warna: ikon atau teks ikut berubah.

**Path kode.** `components/ui/toggle.tsx`, `components/ui/toggle-group.tsx`.

**Test penjaga.** `components/ui/toggle.test.tsx`; `assistant-calendar/calendar-toolbar.test.tsx` (tampilan kalender).

## 3. Label, Input, Textarea

**Kapan dipakai / tidak.** Setiap isian teks punya Label yang terlihat dan terhubung (`htmlFor`/`id`). Pengecualian satu-satunya: kolom cari tabel yang memakai label `sr-only` (§8). Placeholder bukan pengganti label. Isian opsional ditandai "(opsional)" di label; isian wajib tanpa tanda, karena kebanyakan isian wajib. Isian satu baris memakai Input, beberapa baris memakai Textarea. Kata sandi memakai PasswordInput (§7), bukan Input.

**Anatomi.** Label di atas isian; isian; pesan galat di bawah (InputError (§5)). Input berisi satu `<input>` (`input.tsx:7`). Textarea satu `<textarea>` dengan tinggi minimum `min-h-24` (`textarea.tsx:14`).

**Varian dan keadaan.**

| Keadaan | Input (`input.tsx`) | Textarea (`textarea.tsx`) |
|---|---|---|
| Normal | tinggi `h-11 md:h-10`, tepi `input`, latar transparan, teks `text-base` di ponsel dan `md:text-sm` mulai 768 px, bayangan `shadow-xs` (`:11`) | `min-h-24`, tepi `input`, latar `card`, teks `text-base`, radius `rounded-lg` (`:14`) |
| Placeholder | warna `muted-foreground` (`:11`) | warna token `placeholder` (`:14`) |
| Fokus | tepi `ring` + garis luar solid 2 px offset 2 px `ring` (`:12`) | sama (`:15`) |
| Tidak sah | tepi `destructive` lewat `aria-invalid` (`:13`) | sama (`:16`) |
| Nonaktif | opasitas 50%, kursor `not-allowed`, tidak menerima pointer (`:11`) | kursor `not-allowed`, latar `muted` (`:14`) |
| Hanya-baca | Tidak ada gaya khusus di kit; pemakai menimpa: nomor HP hanya-baca di pengaturan profil memakai `readOnly` dengan `bg-muted text-foreground` (`pages/settings/profile.tsx:75–80`) | Tidak ada gaya khusus di kit. |

Input dan Textarea berbeda pada empat hal (tinggi minimum vs tinggi tetap, radius `rounded-md` vs `rounded-lg`, token placeholder, gaya nonaktif). Penyeragaman belum diputuskan: [OQ-153](../../09-open-items.md#oq-153).

**Token.** `input`, `ring`, `destructive`, `card`, `muted`, `muted-foreground`, `placeholder`, `primary` dan `primary-foreground` (warna seleksi teks, `input.tsx:11`). Lihat [../02-design-tokens.md](../02-design-tokens.md).

**Teks.** Label dan placeholder per halaman dimiliki halaman itu (`domains/<x>/ui.md`); aturan umum penulisan label dan pesan di [../05-ux-writing.md](../05-ux-writing.md).

**Aksesibilitas.** Label selalu terhubung ke isian. Galat memakai `aria-invalid` + `aria-describedby` ke id pesan (§5). Ukuran teks 16 px di ponsel mencegah zoom otomatis iOS. Label ikut meredup bila isian pasangannya `disabled` (`label.tsx:14`).

**Path kode.** `components/ui/input.tsx`, `components/ui/textarea.tsx`, `components/ui/label.tsx`.

**Test penjaga.** `components/ui/input.test.tsx`, `components/ui/textarea.test.tsx`, `components/form-sheet-control-size.test.tsx`.

## 4. Select

**Kapan dipakai / tidak.** Pilihan satu dari banyak opsi (cabang, dokter, sesi, peran). Untuk dua sampai empat opsi pendek yang perlu terlihat semuanya, pakai ToggleGroup (§2). Radio tidak ada di kode saat ini; pilihan satu-dari-sedikit memakai ToggleGroup.

**Anatomi.** Pemicu (`SelectTrigger`, nilai terpilih atau placeholder + ikon panah), daftar (`SelectContent`, tampil lewat Portal), butir (`SelectItem`, tanda centang pada yang terpilih), label grup, pemisah (`select.tsx`).

**Varian dan keadaan.** Pemicu: `data-size="default"` `h-11 md:h-10`, `data-size="sm"` `h-8` (`select.tsx:41`); nilai panjang dipotong dengan elipsis (`select.tsx:41`); `data-[placeholder]` berwarna `muted-foreground`; fokus dan tidak sah sama dengan Input. Butir: sorot `accent` saat fokus, `disabled` opasitas 50% (`select.tsx:124`).

*Ukuran sentuh di dalam formulir.* Pemicu pada formulir memakai `SELECT_TRIGGER` (`w-full bg-card text-base`, tinggi sama) dan butirnya `SELECT_ITEM` (`min-h-11 text-base md:min-h-10`) (`schedules/practice-fields.tsx:20–28`). Konstanta ini dipakai lintas domain (mis. `booking/walk-in-patient-field.tsx:407`, `patients/account-transfer-dialog.tsx:312`).

*Pengecualian: nilai panjang membungkus, bukan berelipsis* (istilah **Pemicu Select membungkus**). `SELECT_TRIGGER_WRAP` (`schedules/practice-fields.tsx:27`) membuat pemicu memanjang ke bawah (`min-h-11`, `whitespace-normal`, `text-clip`) agar nilai yang panjang terbaca utuh. Hanya tiga pemakai:
- pilih sesi antrean (`pages/staff/queue/show.tsx:578`; [../../domains/05-queue/ui.md](../../domains/05-queue/ui.md) §3 Komponen domain);
- posisi Pulihkan (`queue/restore-to-queue-dialog.tsx:191`; [../../domains/05-queue/ui.md](../../domains/05-queue/ui.md) §3 Komponen domain);
- posisi dialog Pindahkan kalender (`assistant-calendar/panels/move-position-select.tsx:38`; [../../domains/08-assistant-calendar/ui.md](../../domains/08-assistant-calendar/ui.md) §3 Komponen domain).

Dua pemakai terakhir menambah `md:py-1.5` agar satu baris tetap 40 px mulai 768 px. Pemicu lain tetap memotong dengan elipsis.

**Token.** `input`, `popover`, `popover-foreground`, `accent`, `muted-foreground`, `ring`, `destructive`. Lihat [../02-design-tokens.md](../02-design-tokens.md).

**Teks.** Kit tidak punya placeholder bawaan; setiap pemakai memberi sendiri dalam bahasa Indonesia (contoh "Pilih hubungan", `patients/account-transfer-dialog.tsx:305`).

**Aksesibilitas.** Radix Select: panah atas/bawah, ketik untuk lompat, Esc menutup dan fokus kembali ke pemicu. Pemicu perlu Label (§3) atau `aria-label`. Enter yang memilih butir tidak diteruskan ke elemen yang mendapat fokus sesudahnya (`select.tsx`, `SelectContent`).

**Path kode.** `components/ui/select.tsx`, `components/schedules/practice-fields.tsx`.

**Test penjaga.** `components/ui/select.test.tsx`; `components/form-sheet-control-size.test.tsx` (kelas `CONTROL_SIZE` pada `SelectTrigger` bukan redundan).

**Hal terbuka kit.** Kit memakai ukuran arbitrer pada `min-w-[8rem]` dan dua tinggi/lebar berbasis variabel Radix (`select.tsx:69,91`). Aturan disetujui: ukuran arbitrer kit diganti padanan skala atau token bernama bila pemeriksaan visual menuntut ukuran tetap; keadaan kode adalah masih arbitrer; belum diterapkan di kode; pekerjaan terpisah, lihat [pekerjaan kode terpisah](../../09-open-items.md#pekerjaan-kode-terpisah). Apakah dua nilai berbasis variabel Radix masuk lingkup aturan itu atau dikecualikan karena mengikuti pemicu belum diputuskan: [OQ-154](../../09-open-items.md#oq-154).

## 5. InputError dan penautan galat

**Kapan dipakai.** Setiap galat validasi per kolom. Galat tingkat formulir memakai Alert ([02-cards-alerts-badges.md](02-cards-alerts-badges.md) §3), bukan InputError.

**Anatomi.** Paragraf `text-sm` berwarna `danger-foreground` berisi ikon `CircleAlert` 16 px (`aria-hidden`) dan teks pesan; tidak dirender bila pesan kosong (`input-error.tsx:9–29`).

**Penautan.** `errorProps(errors, field, helpIds?)` mengembalikan `aria-invalid` (hanya saat ada galat) dan `aria-describedby` (`form-sheet.tsx:21–40`). `helpIds` adalah satu id atau daftar id teks bantuan isian. Urutannya galat lalu bantuan: `"{field}-error {id-bantuan}"` saat bergalat, hanya `"{id-bantuan}"` tanpa galat, dan `"{field}-error"` atau tanpa atribut untuk kolom tanpa bantuan. Elemen bantuan tetap ada di DOM dan di `aria-describedby` saat galat. InputError diberi `id="{field}-error"` oleh pemakai. Setelah kiriman gagal, `FocusFirstError` memindahkan fokus ke kolom bergalat pertama menurut urutan `fields` (`form-sheet.tsx:51–77`). Formulir halaman penuh memakai komponen `Form` Inertia (mis. `pages/auth/login.tsx:41`).

**Varian dan keadaan.** Satu tampilan. Pesan hilang saat galat dibersihkan server.

**Token.** `danger-foreground`. Lihat [../02-design-tokens.md](../02-design-tokens.md).

**Teks.** Pesan galat validasi berasal dari server berbahasa Indonesia; pedoman kalimat di [../05-ux-writing.md](../05-ux-writing.md).

**Aksesibilitas.** Galat tidak hanya warna: ada ikon dan teks. Pesan dihubungkan ke kolom lewat `aria-describedby`, dan fokus pindah ke kolom bergalat pertama.

**Path kode.** `components/input-error.tsx`, `components/form-sheet.tsx` (`errorProps`, `FocusFirstError`).

**Test penjaga.** `components/form-sheet.test.tsx`.

## 6. Checkbox dan Switch

**Kapan dipakai / tidak.** Checkbox: persetujuan, daftar centang, pilih beberapa (`booking/booking-checklist.tsx`, `patients/link-account-dialog.tsx`, `admin/user-access-sheet.tsx`). Switch: pengaturan yang hidup/mati dan langsung berlaku di layar yang menyimpannya (`visits/visibility-panel.tsx`, `odontogram/tooth-inspector-levels.tsx`). Jangan memakai Switch untuk pilihan yang baru berlaku setelah tombol Simpan; pakai Checkbox.

**Anatomi.** Checkbox: kotak `size-4` berradius `rounded-[4px]` dengan tanda centang `size-3.5` (`checkbox.tsx:15,24`). Switch: `<button role="switch">` `h-6 w-11` berisi bulatan `size-4` yang bergeser (`switch.tsx:26–53`). Label di samping, terhubung dengan `htmlFor`; teks label membawa arti keadaan.

**Varian dan keadaan.**

| Keadaan | Checkbox | Switch |
|---|---|---|
| Tak dicentang / mati | tepi `input`, latar transparan | tepi `input`, latar `card`, bulatan `muted-foreground` (`switch.tsx:39,50`) |
| Dicentang / hidup | latar dan tepi `primary`, tanda `primary-foreground` (`checkbox.tsx:15`) | tepi dan latar `primary`, bulatan `card` (`switch.tsx:38,49`) |
| Fokus | garis luar solid 2 px offset 2 px `ring` | sama (`switch.tsx:36`) |
| Tidak sah | tepi `destructive` | Tidak ada. |
| Nonaktif | opasitas 50%, kursor `not-allowed` | tepi `input`, latar `muted` (`switch.tsx:35`) |

Switch yang sedang menyimpan tetap bisa difokus dengan `aria-disabled` dan `aria-busy`, sedangkan Switch lain di panel yang sama `disabled` selama penyimpanan berlangsung (`visits/visibility-panel.tsx:157–162`). Switch dibuat tanpa paket tambahan: Spasi dan Enter bawaan tombol, `aria-checked` dari prop `checked`, `data-state` `checked`/`unchecked` (`switch.tsx:28–31`). Prop: `checked` (wajib), `onCheckedChange`.

**Token.** `primary`, `primary-foreground`, `input`, `card`, `muted`, `muted-foreground`, `ring`, `destructive`. Lihat [../02-design-tokens.md](../02-design-tokens.md).

**Teks.** Label per pemakai. Arti hidup/mati selalu juga ditulis dalam teks di dekat Switch (tidak hanya posisi dan warna).

**Aksesibilitas.** Checkbox Radix: `role="checkbox"`, Spasi mengganti. Switch: `role="switch"`, `aria-checked`. Sasaran sentuh Checkbox `size-4` lebih kecil dari 44 px; label ikut menjadi area klik dan wajib dipasang dengan `htmlFor`. Pola baris yang dipakai di sheet akses pengguna: baris `flex min-h-11 items-center gap-3`, Checkbox ditimpa `size-5`, label `min-h-11`; kotak terkunci tetap terbaca (`disabled:opacity-100` dengan isi `muted-foreground` penuh, bukan opasitas 50%) dan alasannya dibaca pembaca layar lewat `aria-describedby` ke petunjuk (`admin/user-access-sheet.tsx:66–87`). Aturan sentuh: [../06-accessibility.md](../06-accessibility.md).

**Path kode.** `components/ui/checkbox.tsx`, `components/ui/switch.tsx`.

**Test penjaga.** `components/ui/switch.test.tsx`. Checkbox tidak punya test khusus; perilakunya diuji lewat halaman pemakai.

**Hal terbuka kit.** Checkbox memakai radius arbitrer `rounded-[4px]` (`checkbox.tsx:15`). Aturan disetujui: ukuran arbitrer kit diganti padanan skala atau token bernama bila pemeriksaan visual menuntut ukuran tetap; keadaan kode adalah masih arbitrer; belum diterapkan di kode; pekerjaan terpisah, lihat [pekerjaan kode terpisah](../../09-open-items.md#pekerjaan-kode-terpisah). Aturan yang sama untuk Select ada di §4.

## 7. PasswordInput dan isian khusus

### PasswordInput

**Kapan dipakai / tidak.** Setiap isian kata sandi; tidak memakai Input biasa (§3) dengan `type="password"`. Aturan minimum sandi dan pesan galatnya dimiliki [../../domains/01-auth-account/spec.md](../../domains/01-auth-account/spec.md).

**Anatomi.** Input dengan tombol ikon `ghost` di kanan yang menukar `type` antara `password` dan `text` (`password-input.tsx:17–38`). Padding kanan `pr-11 md:pr-10` agar teks tidak tertimpa tombol (`:19`).

**Varian dan keadaan.** Dua keadaan: tersembunyi (`type="password"`, ikon `Eye`) dan terlihat (`type="text"`, ikon `EyeOff`). Tombol bertipe `type="button"` sehingga menekannya tidak mengirim formulir; keadaan tombol lain mengikuti Button (§1).

**Token.** `muted-foreground` dan `foreground` (tombol); token Input (§3).

**Teks.** Nama aksesibel tombol "Tampilkan password" atau "Sembunyikan password" (`:29–31`).

**Aksesibilitas.** Tombol dapat dijangkau keyboard dan bernama aksesibel yang berganti sesuai keadaan (`:29–31`); aturan umum: [../06-accessibility.md](../06-accessibility.md).

**Path kode.** `components/password-input.tsx`.

**Test penjaga.** `components/password-input.test.tsx`.

### Isian nomor HP dan kode OTP

**Kapan dipakai / tidak.** Bukan komponen sendiri; memakai Input (§3) dengan atribut tambahan. Nomor HP memakai komponen kit yang sudah ada tanpa komponen atau paket baru.

**Anatomi.** Input dengan `type="tel"` untuk nomor HP (`pages/auth/login.tsx:74`, `pages/auth/reset-code.tsx:104`), `inputMode="numeric"` untuk isian angka (`schedules/schedule-sheet.tsx:111`, `schedules/quota-capacity-field.tsx:46`), dan `autoComplete="one-time-code"` untuk kode (`pages/auth/reset-code.tsx:137`).

**Varian dan keadaan.** Tidak ada; keadaan mengikuti Input (§3).

**Token.** Token Input (§3).

**Teks.** Label dan petunjuk per layar: [../../domains/01-auth-account/ui.md](../../domains/01-auth-account/ui.md).

**Aksesibilitas.** Atribut `inputMode` dan `autoComplete` di atas membantu papan ketik dan pengisian otomatis; aturan umum: [../06-accessibility.md](../06-accessibility.md).

**Path kode.** Tidak ada berkas komponen; atribut dipasang di halaman pemakai (path pada Anatomi).

**Test penjaga.** Tidak ada test khusus komponen; dicakup test halaman auth: [../../domains/01-auth-account/tests.md](../../domains/01-auth-account/tests.md).

## 8. SearchField (kolom cari daftar)

**Kapan dipakai / tidak.** Satu kolom cari di bar atas Data Table untuk daftar yang dicari lewat server. Pola umum: **cari otomatis** (jeda 300 ms setelah berhenti mengetik, atau Enter; tanpa tombol Cari) dipakai di bar atas tabel; **cari manual** dipakai di form walk-in, yang punya dua kolom dengan tombol "Cari" (cari pasien dan cari akun keluarga; tombol kedua bernama aksesibel "Cari akun", `booking/walk-in-patient-field.tsx:270–278,350–358,656–664`) sehingga hasil hanya muncul setelah tombol atau Enter. Kedua pola berlaku di tempat masing-masing; form walk-in dimiliki [../../domains/04-booking/ui.md](../../domains/04-booking/ui.md). Cakupan pencarian dan aturan minimal huruf per daftar dimiliki domainnya (daftar pasien: [../../domains/01-auth-account/ui.md](../../domains/01-auth-account/ui.md); pencarian pasien di panel walk-in: [../../domains/04-booking/ui.md](../../domains/04-booking/ui.md)); komponen ini hanya menyusun tampilan dan alamat. Perilaku bar atas, filter, dan paginasi: [04-data-table.md](04-data-table.md).

**Anatomi.** `<form role="search">` berisi Label `sr-only`, ikon cari 16 px di kiri (berganti Spinner "Memuat hasil" saat mengirim, di tempat yang sama agar tata letak tidak bergeser), Input `type="search"` `bg-card pl-9 text-base md:text-base` (teks tetap 16 px di semua lebar, berbeda dari Input kit yang mengecil ke `md:text-sm`), dan InputError di bawah (`search-field.tsx:84–112`). Prop: `id`, `label` (nama aksesibel), `placeholder`, `url`, `name` (bawaan `q`), `value`, `params`, `maxLength`, `minLength`, `error` (`:13–32`).

**Perilaku.**
- Mengetik memicu kunjungan `router.get` setelah `LIST_SEARCH_DEBOUNCE_MS` = 300 ms; Enter mengirim seketika (`hooks/use-debounced-search.ts:160–163`, `list-search.ts:11`).
- Kata cari kosong menghapus parameter cari (daftar penuh); parameter `page` selalu dibuang sehingga hasil kembali ke halaman 1 (`search-field.tsx:59–66`).
- Kunjungan memakai `replace`, `preserveState`, dan `preserveScroll` agar tombol Kembali tidak melewati tiap pencarian, fokus dan isi kolom terjaga (`use-debounced-search.ts:88–90`).
- Kata cari lebih pendek dari `minLength` tidak dikirim (`search-field.tsx:28–29`). Batas panjang: `LIST_SEARCH_MAX_LENGTH` = 100 untuk daftar admin dan operasional; `PATIENT_LIST_SEARCH_MAX_LENGTH` = 150 dan `PATIENT_LIST_SEARCH_MIN_LENGTH` = 2 untuk pasien, riwayat, dan kontrol (`list-search.ts:2,5,8`); nilainya sama dengan konstanta `FormRequest` sisi server.
- Galat validasi server ditampilkan di bawah kolom dan fokus kembali ke kolom (`search-field.tsx:72–76`).

**Token.** `card`, `muted-foreground` (ikon), `danger-foreground` (galat). Lihat [../02-design-tokens.md](../02-design-tokens.md).

**Teks.** Placeholder dan label per daftar (mis. "Cari …"), diberikan pemakai; pola kalimat di [../05-ux-writing.md](../05-ux-writing.md).

**Aksesibilitas.** Label `sr-only` ("nama aksesibel kolom"); landmark `role="search"`; Spinner memakai `role="status"`; galat lewat `aria-describedby` (§5).

**Path kode.** `components/search-field.tsx`, `components/list-search.ts`, `hooks/use-debounced-search.ts`.

**Test penjaga.** `components/search-field.test.tsx`.

## 9. Pemilih tanggal dan isian tanggal formulir

Pemilih tanggal filter (`DatePickerFilter`, `DateRangeFilter`, dan Kalender) dimiliki [04-data-table.md](04-data-table.md) §Pemilih tanggal (Kalender: subbagian §Kalender di bagian itu); berkas ini tidak mengulangnya. Penanda pilihan cepat yang aktif memakai Button `secondary`: lihat Varian kit yang tak terpakai di §1. Kalender satu tanggal `SingleDateCalendar` dipakai bersama oleh `DatePickerFilter` dan `DateField`.

### Isian tanggal dan jam di formulir

**Kapan dipakai / tidak.** Tanggal di formulir atau sheet memakai `DateField`; jam memakai `TimeInput`; isian yang memerlukan tanggal dan jam memakai keduanya berdampingan. `type="date"` dan `type="datetime-local"` tidak dipakai di formulir. Filter di bar atas daftar tetap `DatePickerFilter` dan `DateRangeFilter` (tautan di atas).

**Anatomi.**

- `DateField` (`components/date-field.tsx`): Label kit (`id` `{id}-label`, `htmlFor` = `id`), lalu `Popover` dengan satu `Button` `outline` (`id` = kunci galat formulir, `type="button"`). Isi tombol: ikon `CalendarDays`, teks nilai (`id` `{id}-value`), ikon `ChevronDown`. Isi popover: `SingleDateCalendar` dan, bila `optional` dan ada nilai, tombol "Hapus tanggal" yang sama dengan filter. Pemanggil membungkus Label, tombol, teks bantuan, dan `InputError` dalam satu `grid gap-2`; `DateField` tidak merender galat atau bantuan sendiri.
- Nilai selalu string tanggal kalender `Y-m-d`, atau `""` bila kosong. Terkontrol (`value` + `onChange`) atau tak terkontrol (`defaultValue` + `name`, dikirim lewat `<input type="hidden">`). `onChange` dipanggil hanya bila nilai berubah, juga pada mode tak terkontrol. `label` boleh berupa elemen (mis. penanda "(opsional)").
- `SingleDateCalendar` (`components/single-date-calendar.tsx`): `Calendar` kit mode `single`, locale Indonesia, Senin di awal pekan; `today` dari zona klinik (`todayInZone(timeZone)`; prop `timeZone` wajib). Konversi `Date` lokal hanya lewat `calendarDateToLocal` dan `localToCalendarDate`.
- `TimeInput` (`components/time-input.tsx`): pembungkus `relative` berisi Input kit berjenis teks (`type="text"`, `inputMode="numeric"`, `autoComplete="off"`, tanpa atribut `maxLength`) dan ikon `Clock` di kiri dalam isian. Isian ini bukan kontrol `time` bawaan peramban, karena kontrol itu mengikuti bahasa peramban dan di peramban berbahasa Inggris (AS) tampil 12 jam dengan AM/PM. `id`, `aria-invalid`, `aria-describedby`, `disabled`, `className`, dan prop input lain diteruskan ke isian yang terlihat; `type`, `step`, `inputMode`, `maxLength`, `min`, `max`, dan `placeholder` tidak dapat diubah pemanggil (`maxLength` selalu tidak dipasang). Nilai selalu string `HH:mm`, `""` bila kosong, atau teks apa adanya bila belum lengkap atau tidak sah. Terkontrol (`value` + `onChange(value)`) atau tak terkontrol (`defaultValue` + `name`, dikirim lewat `<input type="hidden" name>`; isian yang terlihat tidak ber-`name` supaya hanya satu nilai yang terkirim).

**Varian dan keadaan.**

- Kosong: teks "Pilih tanggal" redup. Berisi: tanggal ringkas `d MMM yyyy`. Galat: pemanggil memberi `aria-invalid` dan `aria-describedby` (galat dulu, lalu bantuan; `errorProps` di `form-sheet.tsx`). Nonaktif: `disabled` diteruskan ke tombol.
- Memilih tanggal menutup popover dan mengembalikan fokus ke tombol; memilih tanggal yang sama tidak memanggil `onChange`. "Hapus tanggal" (hanya `optional` dan ada nilai) mengosongkan nilai, menutup popover, dan mengembalikan fokus ke tombol.
- Batas `min` dan `max` (`Y-m-d`): hari di luar batas nonaktif, hari batas sendiri tetap dapat dipilih. Nilai tersimpan di luar batas tetap tampil dan terkirim apa adanya.
- Bulan yang dibuka: bulan nilai; tanpa nilai bulan hari ini, atau bulan `max` bila `max` sebelum hari ini, atau bulan `min` bila `min` sesudah hari ini.
- Kalender di dalam sheet atau dialog tidak melewati tepi atas footer tombol yang memuat isiannya, sehingga "Simpan" dan "Kembali" tetap terlihat dan dapat ditekan. Bila di bawah isian tidak muat sampai footer, kalender tampil di atas isian; bila di atas juga tidak muat, kalender dipendekkan dan bergulir di dalam bingkainya, dengan bulan dan tahun serta sedikitnya satu baris tanggal tetap terlihat. Footer dicari saat kalender dibuka dan dibaca ulang setiap layar berubah ukuran atau diputar selama kalender terbuka (kalender tidak ditutup, karena bilah alamat ponsel juga mengubah ukuran), dari dialog terdekat tombol isian (`[data-slot="sheet-footer"]`, `[data-slot="dialog-footer"]`, atau `<footer>` panel; yang terakhir dalam dialog), tanpa prop di pemakai; jarak tabrakan bawah kalender = jarak dari tepi bawah layar ke tepi atas footer, tidak kurang dari 16 px (`lib/popover-collision.ts:9–26`; `date-field.tsx` membacanya saat dibuka di `:110–116` dan saat ukuran layar berubah di `:119–130`, dan memasangnya di `:199–204`). Di halaman biasa, atau di dialog tanpa footer, batasnya tetap tepi layar dengan jarak 16 px. Kalender isian di dialog yang tidak memuat area gulir (pengecualian jam buka cabang) memakai aturan yang sama.
- Lompat tahun (`yearNavigation={{ fromYear: BIRTH_DATE_EARLIEST_YEAR }}`, untuk tanggal lahir): kalender memakai dropdown bulan dan tahun; tahun dari 1900 sampai tahun berjalan menurut zona isian. Hari sesudah hari ini di tahun berjalan tetap dapat dipilih (tanpa `max` otomatis); tahun sesudah tahun berjalan tidak ditawarkan walau server menerimanya. Nilai tersimpan di luar rentang melebarkan rentang agar tetap dapat dibuka. Awal dan akhir rentang selalu eksplisit (bawaan 100 tahun react-day-picker tidak dipakai).
- `TimeInput`: tampil 24 jam `HH.mm` dengan pemisah titik di semua peramban, tanpa detik. Nilai awal `14:30` tampil "14.30"; nilai awal yang tidak sah tampil apa adanya. Kosong: placeholder "--.--".
  - *Penyuntingan per ketikan:* hanya angka, titik, dan titik dua yang diterima, dan titik dua menjadi titik. Jam sah 0–23 dan menit 00–59.
    - Angka pertama 3–9 langsung menjadi jam satu digit berawalan nol: "8" menjadi "08.", "830" menjadi "08.30" (juga saat ditempel; "8:30" ditempel menjadi "08.30"). Angka pertama 0, 1, atau 2 menunggu angka kedua. Begitu jam dua angka lengkap, titik muncul dan kursor berada di belakangnya: "2" lalu "3" menjadi "23.", "0830" menjadi "08.30". Jam 20–23 sah; "24" ke atas tetap tampil apa adanya ("24.", "24.00") dan ditolak server.
    - Bila belum ada pemisah dan sudah ada tiga angka, menit mulai setelah titik ("083" menjadi "08.3"). Jam satu angka 0–2 yang diikuti pemisah yang diketik sendiri tidak diberi nol di depan saat diketik ("1" lalu "." menjadi "1.", "1.30" tetap "1.30"); nol baru ditambahkan saat isian kehilangan fokus.
    - Pemisah yang diketik tepat di samping titik yang sudah ada diabaikan: "8" menjadi "08.", dan "." atau ":" sesudahnya tidak mengubah apa pun dan kursor tetap di belakang titik.
    - Menyisipkan angka jam kedua tepat di depan titik memindahkan kursor ke belakang titik: "0|.30" lalu "9" menjadi "09.|30".
  - *Backspace dan menghapus:*
    - Backspace tepat di belakang titik menghapus angka sebelum titik, bukan titiknya. Titik tetap bila menit masih ada atau jam masih dua angka, selain itu titik ikut hilang. Kursor tetap di tempat angka itu berada dan tidak loncat ke akhir: "08.|" menjadi "0|", "08.|30" menjadi "0|.30", "23.|45" menjadi "2|.45". "0.30" dibaca sementara sebagai 00:30 (seperti "1.30" menjadi 01:30) sampai jam diketik ulang. Kekecualian kursor berlaku untuk semua penghapusan (Backspace, Delete, dan seleksi): bila yang tersisa jam dua angka lalu titik sebagai karakter terakhir, kursor berada di belakang titik ("143|." lalu Backspace menjadi "14.|", dan Delete pada "14|3." memberi hasil yang sama).
    - Backspace di tempat lain adalah Backspace biasa dan kursor tetap di tempatnya, kecuali kekecualian di butir sebelumnya ("08.3|0" menjadi "08.|0"). Saat menghapus, nol tidak ditambahkan lagi di depan jam satu angka 3–9, supaya "08.30" dapat disunting menjadi "18.30" (hapus "0", ketik "1").
    - Delete (maju) tepat di depan titik tidak mengubah apa pun dan kursor tetap di tempatnya, juga pada jam satu angka ("0|.30", "1|.30") dan isian tanpa menit ("1|.", "08|.").
    - Menghapus teks yang diseleksi mengikuti aturan yang sama: kursor jatuh di bekas seleksi, dan hasil yang tidak sah tidak diubah menjadi jam lain. Kekecualian kursor di butir Backspace berlaku juga di sini: bila yang tersisa jam dua angka lalu titik sebagai karakter terakhir ("08.30" dengan ".30" diseleksi lalu dihapus menjadi "08."), kursor berada di belakang titik, sehingga mengetik "45" menjadi "08.45" (08:45). Huruf yang ditolak tidak memindahkan kursor.
  - *Jenis ubahan, teks sekaligus, dan teks berhuruf:* batas panjang ketikan ditegakkan pengolah teks (`lib/time-input-text.ts`), bukan atribut `maxLength`, karena peramban memotong teks sekaligus sebelum diterima isian ("02:30 PM" menjadi "02:30", jam sah yang berbeda dari maksud petugas). Tiap ubahan isian digolongkan menurut `inputType` peramban:
    - *Ketikan satu karakter:* `insertText` dengan `data` tepat satu karakter, atau `insertCompositionText` yang teks barunya sama dengan teks sebelumnya ditambah tepat satu karakter di posisi mana pun (papan ketik ponsel mengirim ketikan biasa dengan jenis ini, dengan `data` berisi seluruh teks komposisi). Komposisi yang teks barunya bukan itu adalah teks sekaligus: isian "08.30" yang diganti "2:30PM" lewat komposisi tampil "2:30PM" dan ditolak server, tidak tetap "08.30". Hanya ketikan ini yang disaring.
    - *Penghapusan:* jenis `delete*` (aturannya di butir Backspace dan menghapus di atas).
    - *Teks sekaligus:* semua yang lain: tempel, seret, isi otomatis, urungkan (`historyUndo`), ulangi (`historyRedo`), `fill`, `insertText` tanpa `data` atau berdata lebih dari satu karakter, komposisi lain, jenis yang tidak dikenal, dan ubahan tanpa jenis (nilai diganti skrip, ekstensi, atau pengelola isian).
    - *Ketikan yang ditolak* mengembalikan teks dan kursor seperti sebelum ketikan: angka yang membuat isian berisi lebih dari empat angka ("|08.30" lalu "1"); pemisah ("." atau ":") yang menjadi pemisah kedua pada isian yang sudah berisi empat angka ("08.30|" lalu "." tidak mengubah apa pun, dan mengetik "14:30:00" menghasilkan "14.30"); dan huruf, spasi, atau simbol yang tidak menggantikan seleksi ("08|.30" lalu "a" tetap "08|.30"). Huruf yang menggantikan seleksi menghapus seleksi itu dan huruf dibuang. Karakter yang ditolak dihitung per code point, jadi satu emoji ditolak seperti simbol lain dan kursor kembali ke depannya ("08|.30" lalu emoji tetap "08|.30"). Ketikan "1", "a", "4" menjadi "14.". Pemisah kedua pada isian yang belum berisi empat angka tidak ditolak ("1.30" lalu "." menjadi "1.30.", tidak sah dan ditolak server).
    - *Teks sekaligus berhuruf:* teks yang memuat karakter selain angka, titik, dan titik dua (huruf, spasi, simbol) tampil dan terkirim apa adanya dan ditolak server dengan pesan galat yang sudah ada, tanpa konversi AM/PM: tempel "2:30 PM" tampil "2:30 PM", tempel "14.30 pagi" tampil "14.30 pagi". Urungkan dan ulangi mengembalikan teks itu apa adanya, tidak menjadi jam lain. Teks itu disisipkan di kursor atau menggantikan seleksi, seperti tempel biasa, dan tidak dibatasi panjangnya.
    - *Spasi tepi:* spasi putih (spasi, tab, baris baru, spasi tak terputus) di awal dan akhir teks sekaligus dibuang lebih dulu, karena menyalin dari tabel atau dokumen sering membawanya: " 14:30", "14:30 ", dan "14:30" dengan baris baru di akhir tetap menjadi "14.30" = 14:30. Spasi di tengah dan simbol lain tetap apa adanya, sehingga tempelan berspasi di tengah teks yang ada ("08 14 .30") tidak menjadi jam lain, dan " 2:30 PM " tampil "2:30 PM" dan ditolak server.
    - *Urungkan dan ulangi yang hanya angka:* teks dari `historyUndo` atau `historyRedo` yang seluruhnya angka (sesudah spasi tepinya dibuang) tampil dan keluar apa adanya, tanpa titik dan tanpa nol tambahan, karena angka itu berasal dari riwayat peramban dan bukan dari ketikan petugas: "1414" tampil "1414" dan ditolak server, tidak menjadi "14.14" = 14:14 yang tidak pernah dimasukkan. Teks riwayat yang berpemisah atau berhuruf tidak terkena aturan ini: "08.30" tetap 08:30, "14:30" menjadi "14.30", "2:30 PM" apa adanya. Teks riwayat yang berpemisah dan berbentuk jam diterima apa adanya, jadi pada angka jam pertama 3–5 dengan menit belum lengkap, urungkan dua kali lalu ulangi dapat menampilkan jam dari riwayat peramban ("3", "6", urungkan dua kali, ulangi menjadi "03.33"); jam itu terlihat di isian sebelum disimpan.
    - *Teks sekaligus tanpa huruf* dirapikan: "14:30" menjadi "14.30", "08.30" tetap "08.30", dan "830" menjadi "08.30". Jam berdetik dipangkas menjadi jam dan menit hanya bila kedua pemisahnya titik dua dan detiknya 00–59 ("14:30:00" menjadi "14.30"); "17.12.36" (bisa jadi tanggal), "14.30.00", dan "14:30:75" tampil apa adanya dan ditolak server. Teks sekaligus lain dengan lebih dari empat angka ("08.00-12.00", ":15" ditempel di akhir "08.30", "14:" ditempel di depannya) tampil apa adanya dan ditolak server, tidak dipotong menjadi jam.
    - *Menyunting teks berhuruf* ("2:30 PM", Backspace, Delete, atau mengetik di dalamnya): selama hasilnya masih memuat karakter selain angka, titik, dan titik dua, ubahan dipakai apa adanya, tanpa disaring dan tanpa dirapikan. Begitu huruf dan spasi habis karena petugas menghapusnya sendiri, teks diproses seperti biasa ("2:30 PM" dihapus sampai "2:30" menjadi "2.30" = 02:30); itu hanya terjadi lewat tindakan petugas dan hasilnya terlihat di isian. Menghapus "PM" dari "02:30 PM" menyisakan "02:30 " dengan spasi: isian tidak menganggapnya jam sah, tetapi server memangkas spasi tepi lalu menerimanya sebagai 02:30, sama dengan yang terlihat di isian.
  - *Nilai keluar:* teks yang sah keluar `HH:mm` pada tiap ketikan ("1.30" keluar "01:30"); tampilan jam satu angka itu dirapikan menjadi "01.30" saat isian kehilangan fokus. Isian kosong keluar `""`.
  - *Teks tak sah atau belum lengkap* ("08.3", "24.00", "23.60") tidak diubah menjadi jam lain: tampil dan terkirim apa adanya, lalu server menolaknya dengan pesan galat yang sudah ada di bawah isian. Peramban tidak punya pesan galat sendiri.
  - Bila `value` terkontrol berubah dari luar, tampilan ikut berubah. `disabled` diteruskan ke isian yang terlihat dan isian tersembunyi (tidak terkirim). Keadaan lain mengikuti Input (§3).

**Token.** Tombol `DateField`: `w-full justify-start font-normal text-base md:text-sm`, tinggi Button bawaan `h-11 md:h-10`; ikon `text-muted-foreground`; teks kosong `text-muted-foreground`; popover `p-0` dengan `--shadow-float` dan jarak tabrakan 16 di sisi atas, kiri, dan kanan seperti `DateFilterPopover`; jarak sisi bawah di sheet dan dialog sampai tepi atas footer (lihat Varian dan keadaan). Sel kalender `--cell-size` 44 px di ponsel dan 36 px mulai 768 px; dropdown bulan dan tahun setinggi `--cell-size` (`h-(--cell-size)` pada `dropdown_root`, `h-full` pada `caption_label`, lewat `classNames` `SingleDateCalendar` yang menyalin kelas dasar dari `ui/calendar.tsx`). `TimeInput`: tinggi dan teks Input kit (`h-11 md:h-10`, `text-base md:text-sm`), ikon `Clock` 16 px (`size-4`) `text-muted-foreground`, `pl-10`, `tabular-nums` (tetap ada setelah `className` pemanggil digabung).

**Teks.** Tombol kosong "Pilih tanggal"; tombol di popover "Hapus tanggal"; nilai `d MMM yyyy` (`formatShortDate`, mis. "11 Nov 2036"); dropdown kalender berlabel "Pilih bulan" dan "Pilih tahun" (locale Indonesia react-day-picker). Placeholder isian jam kosong "--.--" (konstanta `TIME_INPUT_PLACEHOLDER` di `components/time-input.tsx`). Label per formulir. Aturan teks: [../05-ux-writing.md](../05-ux-writing.md) §4 dan §7, format tanggal dan jam §15.

**Aksesibilitas.** Nama aksesibel tombol = teks Label + nilai (`aria-labelledby="{id}-label {id}-value"`). Enter atau Spasi membuka popover dan fokus langsung ke hari yang dapat difokus (terpilih, atau hari ini, atau tanggal 1); panah memindah hari, Enter memilih. Esc menutup popover tanpa mengubah nilai dan fokus kembali ke tombol; di dalam Dialog atau Sheet Esc hanya menutup popover. Id tombol = kunci galat sehingga `FocusFirstError` memfokuskannya. Target 44 px di ponsel dan 40 px mulai 768 px (sel kalender 44/36 px). Ikon `aria-hidden`. Isian jam adalah isian teks yang diberi Label; `inputMode` numerik memunculkan papan angka di ponsel, tidak ada pemilih jam sehingga jam diketik, dan id isian yang terlihat = kunci galat (galat lalu bantuan di `aria-describedby`). Aturan umum: [../06-accessibility.md](../06-accessibility.md).

**Path kode.** Komponen: `components/date-field.tsx`, `components/single-date-calendar.tsx`, `components/time-input.tsx`. Teks isian jam (tampilan, nilai, penyuntingan per ketikan; fungsi murni tanpa React): `lib/time-input-text.ts`. Batas bawah popover di dalam sheet atau dialog: `lib/popover-collision.ts`. Pemakai `SingleDateCalendar`: `components/date-picker-filter.tsx`. Pemakai `DateField`: `booking/walk-in-patient-field.tsx` (walk-in), `schedules/exception-sheet.tsx` (libur jadwal), `sessions/session-sheet.tsx` (sesi), `follow-ups/follow-up-sheet.tsx` (tindak lanjut), `branches/opening-exception-dialog.tsx` (pengecualian jam buka), `family-members/family-member-sheets.tsx` (anggota keluarga, dan identitas petugas lewat `IdentityFields` yang dipakai `patients/patient-identity-sheet.tsx`), `delegations/delegation-form-fields.tsx` (delegasi). Pemakai `TimeInput`: `TimeField` di `schedules/schedule-sheet.tsx` (dipakai juga `sessions/session-sheet.tsx` dan `onboarding/onboarding-schedule-sheet.tsx`), `branches/branch-opening-hours-sheet.tsx` (jam buka mingguan), `branches/opening-exception-dialog.tsx` (pengecualian jam buka), `delegations/delegation-form-fields.tsx` (delegasi).

**Test penjaga.** `components/date-field.test.tsx` (tampilan, nama aksesibel, galat, memilih, keyboard, Esc, batas, "Hapus tanggal", tak terkontrol, bulan yang dibuka, lompat tahun, di dalam Dialog, jarak tabrakan bawah dari footer sheet atau dialog, dihitung ulang saat ukuran layar berubah selama kalender terbuka dan tidak dibaca saat tertutup; dijalankan juga dengan `TZ` America/Los_Angeles dan Pacific/Kiritimati), `components/time-input.test.tsx`, `lib/time-input-text.test.tsx` (karakterisasi fungsi teks isian jam, termasuk urungkan dan ulangi yang hanya angka, komposisi, dan emoji yang ditolak), `components/date-picker-filter.test.tsx`, `lib/kit-adoption-isian-tanggal-jam.test.tsx` (seluruh sumber dipindai: tanpa isian tanggal atau jam bawaan peramban di mana pun, termasuk komponen bersama itu sendiri), `tests/Browser/FormDateFieldTest.php` (bentuk dan ukuran), `tests/Browser/FormDateFieldFooterTest.php` (di sepuluh tempat sheet dan dialog, di lima ukuran layar dengan isian kosong dan bertanggal: kalender tidak menutupi footer, tombol footer dapat ditekan, bulan dan tahun serta satu baris tanggal terlihat, letak kalender mengikuti aturan batas atas, bawah, dan sisi pada bulan berbaris lima di semua ukuran layar dan berbaris enam di tiga ukuran ponsel, dengan tanggal peramban dan jam server dibekukan), dan `tests/Browser/FormTimeInputTest.php` (Chrome berlocale `en-US`: jam tampil 24 jam tanpa AM/PM, ketikan, nilai tersimpan, teks tak sah ditolak server, tombol sungguhan untuk angka pertama 3–9, Backspace di belakang titik, posisi kursor, angka kelima yang diabaikan, tempel "2:30 PM" sungguhan dengan keyboard yang tampil apa adanya dan ditolak server tanpa menyimpan sesi, urungkan dan ulangi sungguhan (Ctrl/Cmd+Z, Ctrl/Cmd+Shift+Z) yang mengosongkan isian lalu mengembalikan "2:30 PM" apa adanya, tempel, pilih semua, Backspace, lalu urungkan yang mengembalikan "2:30 PM", dan tempel jam berspasi dan berbaris baru di tepi yang tetap tersimpan 14:30). Test formulir: `components/schedules/exception-sheet.test.tsx`, `components/follow-ups/follow-up-sheet.test.tsx`.

## 10. TextLink dan komponen kecil lain

### TextLink

**Kapan dipakai / tidak.** Tautan Inertia di dalam kalimat. Aksi berupa teks di sel baris tabel memakai RowOpenButton, dan teks yang dapat dilipat memakai ExpandableText; keduanya dimiliki [03-tables-lists.md](03-tables-lists.md) (RowOpenButton: §Aksi baris; ExpandableText: §Tampilkan selengkapnya).

**Anatomi.** `Link` Inertia berteks `foreground` dengan garis bawah tipis (`decoration-foreground/20`, `underline-offset-4`) (`components/text-link.tsx:8–11`). Tautan bukan-Inertia (mis. `tel:`) memakai `<a>` biasa dengan kelas `TEXT_LINK_CLASS` yang diekspor `components/text-link.tsx`, karena `Link` Inertia mengirim permintaan XHR.

**Varian dan keadaan.** Satu tampilan; saat hover garis bawah menebal (`hover:decoration-current!`); fokus keyboard berupa garis luar solid 2 px `ring` dengan jarak 2 px.

**Token.** `foreground`, `ring`.

**Teks.** Teks tautan per pemakai.

**Aksesibilitas.** Elemen `<a>` sungguhan lewat `Link`; fokus terlihat (lihat Varian).

**Path kode.** `components/text-link.tsx`.

**Test penjaga.** Tidak ada test khusus.

## 11. Tata letak formulir

- Urutan per kolom: label, isian, galat (InputError (§5)); jarak mengikuti skala spasi, tanpa nilai arbitrer.
- Tinggi kontrol seragam `CONTROL_SIZE` = `h-11 md:h-10` (`form-sheet.tsx:19`): 44 px di ponsel, 40 px mulai 768 px. Konstanta ini dipakai bila kontrol tidak memakai kelas ukuran bawaan komponennya (mis. `booking/date-strip.tsx:226`).
- Formulir di Sheet memakai `FormSheet`, `SheetActions`, dan `FocusFirstError` ([05-overlays-feedback.md](05-overlays-feedback.md) §2). Tombol aksi utama berada di footer; di ponsel penuh lebar dan bertumpuk dengan aksi utama di atas.
- Formulir halaman penuh (login, daftar, ubah sandi) dimiliki domain `01-auth-account`.

## 12. Kotak pilihan banyak (MultiCombobox)

**Kotak pilihan banyak** (`MultiCombobox`) adalah isian untuk memilih lebih dari satu butir dari daftar panjang dengan cara mengetik beberapa huruf.

**Kapan dipakai / tidak.** Dipakai bila pemakai boleh memilih beberapa butir dan daftarnya terlalu panjang untuk dibaca sekilas, misalnya tindakan dari bank tindakan. Untuk satu pilihan, atau daftar pendek, tetap pakai Select (§4). Untuk dua sampai empat pilihan yang perlu terlihat semuanya, pakai ToggleGroup (§2) atau Checkbox (§6).

**Anatomi.**

- Label kit (`id` `{id}-label`, `htmlFor` = `id`), lalu satu `Button` `outline` selebar wadah sebagai pemicu (`id` = kunci galat formulir, `type="button"`): teks ajakan (`id` `{id}-value`) dan ikon `ChevronsUpDown`.
- Popover selebar pemicu berisi kotak cari (`CommandInput`: Input kit dengan ikon `Search` di kiri, seperti SearchField) yang selalu terlihat dan daftar butir (`CommandList`, `CommandItem`) yang bergulir sendiri. Tiap butir punya tanda centang di kanan bila terpilih; ruang tanda itu selalu ada sehingga teks tidak bergeser.
- **Label terpilih:** daftar di bawah pemicu, satu label per butir terpilih, berjejer dan pindah baris bila tidak muat, berlatar `muted`, teks `text-sm`, nama panjang membungkus, dan tombol ikon `X` yang terpisah dari teksnya sehingga menyentuh teks tidak melepas pilihan. Tidak dirender bila belum ada pilihan.
- Komponen tidak merender galat atau bantuan. Pemanggil membungkus komponen, teks bantuan, dan `InputError` dalam satu `grid gap-2` (§5).

**Varian dan keadaan.**

- Terkontrol saja: `value` berisi butir terpilih lengkap dengan namanya dan `onChange` menerima daftar baru. Tidak ada input tersembunyi; formulir pemakai yang mengirim datanya, termasuk daftar kosong.
- Memilih butir menambahkannya di akhir `value`; memilih butir terpilih melepasnya. Daftar tetap terbuka. Kata cari dikosongkan sesudah memilih; bila kotak cari sudah kosong, sorotan tetap di butir itu.
- Kata cari menyaring nama menurut potongan kata, tanpa membedakan huruf besar dan kecil, dengan spasi di ujung diabaikan. Urutan `options` dipertahankan. Kata cari kosong lagi setiap daftar dibuka.
- Tidak ada yang cocok, atau `options` kosong: teks `emptyText` tampil di bawah kotak cari.
- Butir terpilih yang tidak ada di `options` (misalnya sudah dinonaktifkan) tetap tampil di bawah pemicu dan bisa dilepas, tetapi tidak ada di daftar.
- Sesudah sebuah label dilepas, fokus pindah ke tombol lepas berikutnya, bila tidak ada ke yang sebelumnya, bila habis ke pemicu.
- Popover: rata kiri, jarak tabrakan 16 di semua sisi, tinggi paling banyak sebesar ruang yang tersedia. Di dalam sheet atau dialog batas bawahnya tepi atas footer tombol, dihitung ulang saat ukuran layar berubah (`lib/popover-collision.ts`, sama dengan kalender isian tanggal §9). Daftar bergulir dengan roda dan sentuhan juga di dalam sheet atau dialog.
- Galat: pemanggil memberi `aria-invalid` dan `aria-describedby` (`errorProps`, §5) yang diteruskan ke pemicu. Nonaktif: pemicu dan tombol lepas `disabled`; label terpilih tetap terbaca.

**Token.** `popover`, `popover-foreground`, `accent`, `accent-foreground` (butir yang disorot), `muted`, `foreground` (label terpilih), `muted-foreground` (teks ajakan, ikon, teks tidak ditemukan), `ring`, `destructive`, `--shadow-float`. Butir: tinggi 44 px di ponsel dan 40 px mulai 768 px, teks 16 px. Pemicu dan kotak cari 44/40 px. Tombol lepas 44 px di ponsel dan 32 px mulai 768 px.

**Teks.** Pemanggil memberi teks ajakan (`placeholder`), nama dan teks bantu kotak cari (`searchLabel`), teks tidak ditemukan (`emptyText`), serta `name` untuk pembaca layar. Komponen hanya membawa "Lepas {label}", "{name} terpilih", "{label} dipilih.", dan "{label} dilepas.".

**Aksesibilitas.**

- Nama pemicu = teks Label + teks ajakan. Enter atau Spasi membuka daftar dan fokus ke kotak cari. Panah, Home, dan End memindah sorotan, Enter memilih atau melepas, Esc menutup dan fokus kembali ke pemicu; di dalam Dialog atau Sheet Esc pertama hanya menutup daftar.
- Enter di kotak cari tidak pernah mengirim formulir, juga saat tidak ada hasil.
- Klik atau sentuhan pada butir tidak memindahkan fokus dari kotak cari. Sesudah memilih atau melepas butir di daftar, fokus ada di kotak cari.
- `aria-selected` pada butir berarti sedang disorot. Status terpilih dibaca dari `aria-checked` (`true` atau `false`) pada setiap butir.
- Nama kotak cari = `searchLabel`; nama daftar dan popover = `name`; daftar label terpilih bernama "{name} terpilih"; tombol lepas bernama "Lepas {label}".
- Teks tidak ditemukan ada di wadah `role="status"` yang sudah ada sejak daftar dibuka. Memilih dan melepas diumumkan lewat wadah `aria-live="polite"` khusus pembaca layar.
- Tidak ada pintasan Ctrl+N, Ctrl+J, Ctrl+P, atau Ctrl+K, sehingga tombol sunting bawaan sistem tetap berfungsi.

**Path kode.** `components/multi-combobox.tsx`, `components/ui/command.tsx` (pembungkus `cmdk`: `Command`, `CommandInput`, `CommandList`, `CommandItem`), `lib/popover-collision.ts`.

**Test penjaga.** `components/multi-combobox.test.tsx`, `components/ui/command.test.tsx`.

## Komponen terkait

- Alert untuk galat dan peringatan tingkat formulir: [02-cards-alerts-badges.md](02-cards-alerts-badges.md) §3.
- Dialog, Sheet, Tooltip, Toast: [05-overlays-feedback.md](05-overlays-feedback.md).
- Bar atas tabel, filter, pemilih tanggal, dan paginasi: [04-data-table.md](04-data-table.md).
- RowOpenButton dan ExpandableText: [03-tables-lists.md](03-tables-lists.md).
- Token: [../02-design-tokens.md](../02-design-tokens.md). Teks: [../05-ux-writing.md](../05-ux-writing.md). Aksesibilitas: [../06-accessibility.md](../06-accessibility.md).

## Hal terbuka

- [OQ-153](../../09-open-items.md#oq-153): penyeragaman Input dan Textarea (placeholder, nonaktif, tinggi, radius); §3.
- [OQ-154](../../09-open-items.md#oq-154): apakah dua nilai berbasis variabel Radix di `ui/select.tsx` masuk lingkup aturan ukuran arbitrer kit; §4.
- Penggantian ukuran arbitrer kit: [pekerjaan kode terpisah](../../09-open-items.md#pekerjaan-kode-terpisah); §4, §6.

## Keputusan & alasan

- D-183 — Switch dibuat tanpa paket baru (tombol `role="switch"`, Spasi dan Enter bawaan tombol) dan menyimpan per klik; Switch yang sedang menyimpan memakai `aria-disabled` agar fokus keyboard tidak hilang.
- D-251 — Toggle mengikuti ukuran kontrol yang sama dengan komponen lain: 44 px di ponsel dan 40 px mulai 768 px.
- D-283 — Nomor HP hanya-baca di pengaturan profil memakai latar `muted` dan teks `foreground`, karena Input kit dengan `readOnly` tampil sama dengan isian yang bisa diketik sehingga pasien bisa mengira nomor dapat diubah di tempat.
- D-292 — Filter tanggal memakai pilihan cepat di popover berkalender (rentang dan satu tanggal); perilaku pemilih dimiliki [04-data-table.md](04-data-table.md) §Pemilih tanggal.
- D-761 — Isian tanggal formulir memakai satu komponen `DateField` dari `ui/popover`, `ui/button`, dan `ui/calendar` dengan kalender satu tanggal yang sama dengan filter (`SingleDateCalendar`), menggantikan isian bawaan peramban dan bagian D-292 tentang `type="date"`; nilai, nama isian, batas, dan pesan galat tidak berubah, tanggal tidak lagi diketik, dan tanggal lahir mendapat pilihan bulan dan tahun dari 1900 sampai tahun berjalan menurut zona isian (nilai tersimpan di luar rentang itu tetap tampil dan tersimpan ulang apa adanya), sehingga tahun sesudah tahun berjalan tidak dapat dipilih lewat kalender walau server menerimanya; alasan: keputusan user (PK-65), supaya isian tanggal sama di semua peramban dan sama dengan filter daftar.
- D-762 — Isian jam formulir tetap Input kit `type="time"` lewat satu komponen `TimeInput` dengan ikon `Clock`, tanpa ikon bawaan peramban dan tanpa detik; alasan: keputusan user (PK-65), jam lebih cepat diketik daripada dipilih; diganti sebagian D-766 (jenis isian `type="time"`; satu komponen, ikon `Clock`, tanpa detik, dan diketik tetap berlaku).
- D-766 — Isian jam formulir selalu 24 jam `HH.mm` dengan pemisah titik di semua peramban, tidak lagi Input `type="time"`, tetap diketik (nilai terkirim tetap `HH:mm`, teks tak sah dikirim apa adanya dan ditolak server), dan placeholder kosongnya "--.--"; menggantikan sebagian D-762; alasan: keputusan user 17 Des 2026 ("format 24 jam dong bukan 12 jam"), karena kontrol `time` bawaan peramban mengikuti bahasa peramban dan di peramban berbahasa Inggris (AS) tampil 12 jam ("02:30 PM"), dan placeholder "--.--" juga keputusan user 17 Des 2026.
- D-767 — Aturan ketik isian jam: angka pertama 3–9 langsung menjadi jam satu digit berawalan nol ("830" menjadi "08.30"), titik muncul begitu jam dua angka lengkap ("2" lalu "3" menjadi "23."), dan Backspace tepat di belakang titik menghapus angka sebelum titik dengan kursor tetap di tempatnya, titik ikut hilang bila tidak lagi diperlukan; jam 24 ke atas tetap tidak sah dan ditolak server, dan nilai keluar serta placeholder D-766 tidak berubah; pemisah yang diketik di samping titik yang sudah ada diabaikan, dan Delete maju di depan titik tidak mengubah apa pun, sebagai penjabaran aturan ini; alasan: keputusan user 17 Des 2026, karena petugas terbiasa mengetik "830" yang sebelumnya menjadi "83.0" dan ditolak server, dan karena Backspace di belakang titik sebelumnya memunculkan titik lagi dan memindahkan kursor ke akhir.
- D-768 — Hanya ketikan satu karakter (`insertText` satu karakter, atau `insertCompositionText` yang teks barunya teks lama ditambah tepat satu karakter) yang disaring di isian jam; semua ubahan lain (tempel, seret, isi otomatis, urungkan, ulangi, komposisi teks utuh, jenis tak dikenal, tanpa jenis) adalah teks sekaligus: yang memuat huruf ditampilkan dan dikirim apa adanya (ditolak server) tanpa konversi AM/PM, spasi putih di tepinya dibuang lebih dulu, teks tanpa huruf dirapikan, jam berdetik dipangkas hanya bila kedua pemisahnya titik dua dan detiknya 00–59, dan batas empat angka ketikan ditegakkan pengolah teks, bukan atribut `maxLength`; urungkan atau ulangi yang hanya angka tampil apa adanya tanpa titik dan nol tambahan; ketikan yang ditolak mengembalikan teks dan kursor semula; alasan: "2:30 PM" sempat menjadi 02.30 dan "1414" dari riwayat peramban menjadi 14.14 (jam sah tetapi tidak pernah dimasukkan) lewat pemotongan `maxLength` dan lewat urungkan, ulangi, dan komposisi yang dianggap ketikan, kegagalan diam-diam; keputusan orchestrator 17 Des 2026 dalam aturan D-766.
- D-771 — Di dalam sheet atau dialog, kalender isian tanggal tidak melewati tepi atas footer tombolnya: ia tampil di atas isian bila di bawah tidak muat, atau dipendekkan dan bergulir dengan bulan dan tahun serta sedikitnya satu baris tanggal tetap terlihat, dan di halaman biasa batasnya tetap tepi layar; alasan: di 390 px kalender Tanggal lahir menutupi tombol Simpan di halaman Keluarga, padahal tombol footer adalah aksi utama sheet dan dialog (§11); perintah user 17 Des 2026.
- D-293 — Pemilih tanggal memakai `react-day-picker` dan `@radix-ui/react-popover`, karena `Calendar` dan `Popover` shadcn membutuhkan keduanya.
- D-295 — Laporan memakai satu tombol rentang `required` (maksimum 366 hari) berdampingan dengan segmen Periode, tanpa kolom cari; rincian di [../../domains/10-reports-audit/ui.md](../../domains/10-reports-audit/ui.md).
- D-300 — Teks SearchField 16 px di semua lebar, sejalan dengan aturan teks isian 16 px dan filter berlabel 16 px.
- D-334 — Nilai Select yang panjang dipotong dengan elipsis di pemicu agar lembar dan formulir di sheet tidak bisa digeser ke samping; pengecualian yang membungkus ada di §4.
- D-387 — Pengecualian Select yang membungkus punya tiga pemakai dan rangkaian kelasnya satu konstanta bernama `SELECT_TRIGGER_WRAP` di samping `SELECT_TRIGGER`.
- DL-57 — Tombol tampil/sembunyi sandi terjangkau keyboard dengan cincin fokus berbasis token, dan latar tombol `outline` memakai putih (`card`), agar aksesibilitas dan kontrak formulir terpenuhi.
- D-422 — Varian dan ekspor kit yang terbukti tak terpakai (Badge `secondary`/`destructive`/`outline`, SidebarRail) dihapus beserta test khususnya, varian bawaan Badge tetap, supaya kode baru tidak memakai ulang varian yang belum punya ketentuan tampilan proyek; Button `secondary` dikecualikan oleh D-532.
- D-532 — Varian Button `secondary` dipertahankan karena varian terdaftar di kit dan masih dipakai (penanda pilihan cepat aktif di Pemilih tanggal, warna token `--secondary`).
- D-423 — Ukuran arbitrer kit diganti padanan skala (atau token bernama bila tampilan menuntut ukuran tetap) karena ukuran yang ditulis langsung menjadi sumber ganda yang bisa berbeda ketika skala desain berubah.
- D-437 — Pola umum cari otomatis di tabel dan cari manual dijelaskan di satu tempat; cakupan dan batas per daftar tetap milik domain.
- D-1006 — Kotak pilihan banyak memakai `Popover` dan `cmdk` (izin user 23 Des 2026), status terpilih ditandai `aria-checked`, pencarian memakai potongan kata buatan sendiri, dan komponennya terkontrol tanpa input tersembunyi (§12); alasan: `cmdk` memakai `aria-selected` untuk sorotan dan tidak bisa ditimpa, pencarian bawaannya menebak huruf dan memindah urutan butir, dan melepas semua pilihan harus dikirim secara jelas oleh formulir pemakainya.
- D-1007 — `SelectContent` mencegah aksi bawaan tombol Enter (§4), sesudah `onKeyDown` pemakai dipanggil dan tanpa mengubah tombol lain; alasan: tanpa itu, Enter yang memilih nilai juga menekan tombol yang baru mendapat fokus, sehingga dialog konfirmasi masa simpan langsung tertutup sendiri.
