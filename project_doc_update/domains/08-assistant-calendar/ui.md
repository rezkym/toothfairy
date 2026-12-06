# Kalender asisten — antarmuka

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: seperti apa halaman kalender asisten, panel bertumpuk, dialog Pindahkan, dan drag; bagaimana kotak dan pita sesi dimuat di layar; teks apa yang tampil; dan bagaimana tiap keadaan serta lebar layar ditangani. |
| Sumber kebenaran | `resources/js/pages/staff/assistant-dashboard.tsx`, `resources/js/components/assistant-calendar/` (termasuk `panels/`), `resources/js/components/live/freshness-indicator.tsx`, `resources/js/components/booking/walk-in-patient-field.tsx`, `resources/css/app.css`, `resources/js/types/assistant-calendar.ts` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [data.md](data.md), [tests.md](tests.md), [../../design/02-design-tokens.md](../../design/02-design-tokens.md), [../../design/04-components/README.md](../../design/04-components/README.md), [../../design/05-ux-writing.md](../../design/05-ux-writing.md), [../../design/06-accessibility.md](../../design/06-accessibility.md), [../04-booking/ui.md](../04-booking/ui.md), [../05-queue/ui.md](../05-queue/ui.md) |

Semua nilai ukuran dan warna di bawah memakai skala spasi dan token warna proyek (kelipatan 4 px; tanpa nilai arbitrer). Nilai yang boleh lewat `style` ada di §3.14.

## 1. Halaman

| Hal | Isi |
|---|---|
| Halaman | `staff/assistant-dashboard`, route `staff.dashboard`; hanya untuk pengguna `usesAssistantCalendar()` (aturan pemilihan halaman: [spec.md](spec.md) §4.1) |
| Judul | `h1` "Dashboard" bertanda `sr-only` di semua lebar; sama dengan `<title>` dan breadcrumb |
| Isi | Toolbar, baris kesegaran, bingkai kalender, lalu panel bertumpuk dan dialog Pindahkan yang dirender halaman. Tidak ada banner pengingat, kartu angka, atau daftar "Sesi hari ini" |
| Pengingat pending | Dipenuhi oleh kotak menunggu persetujuan di kalender (§3.5) dan tombol "N menunggu" di toolbar |
| Tautan keluar | "N menunggu" → `staff.approvals.index`; "Pilih tanggal lain" di dialog Pindahkan → halaman ubah jadwal; "Buka halaman kunjungan" dan "Profil pasien" di panel detail → halaman kunjungan dan profil pasien; "Daftar walk-in" di menu samping → `staff/walk-in/create` |
| Pemilik panel lain | Form pasien walk-in ([../04-booking/ui.md](../04-booking/ui.md)), dialog Tolak `RejectDialog` (`components/appointments/reject-dialog.tsx`, dipakai apa adanya), aksi antrean ([../05-queue/ui.md](../05-queue/ui.md)) |
| Pembaruan | Halaman memuat ulang propsnya tiap 10 detik; aturannya di §5 |

## 2. Susunan

### 2.1 Susunan halaman

Dari atas, di dalam lembar konten: (1) `h1` `sr-only`; (2) toolbar; (3) baris kesegaran kecil di bawah toolbar; (4) bingkai kalender. Kalender mulai kira-kira 200 px dari atas layar pada 1440×900.

### 2.2 Toolbar

Satu baris di ≥1280 px (`xl`); dua baris di bawahnya (baris 1: navigasi tanggal; baris 2: tampilan, filter, menunggu). Tidak ada kontrol yang disembunyikan. Urutan DOM sama dengan urutan tampilan.

| Posisi | Elemen | Spesifikasi |
|---|---|---|
| Kiri | "N janji temu" | Kotak ikon 40 px `--primary-soft` + ikon `CalendarDays` `--primary` (pengecualian ikon: kotak berwarna untuk penanda ringkasan), angka `text-2xl` 700 `tabular-nums`, label 14 px `--muted-foreground`. N = `appointment_count`; kotak menunggu persetujuan tidak dihitung. Angka berada di live region `aria-live="polite"` `aria-atomic="true"` dan hanya diumumkan saat berubah karena reload |
| Tengah | "Hari ini", panah ‹ › | `Button` `outline`. Panah ber-`aria-label` "Hari sebelumnya" / "Hari berikutnya" (Minggu: "Pekan sebelumnya" / "Pekan berikutnya"); 44 px di ponsel, 40 px di ≥768 px. "Hari ini" nonaktif bila `date` sama dengan `calendar.today` |
| Tengah | Tanggal sebagai judul | Teks 20 px/600 `--foreground` ("Selasa, 1 Desember 2026"; Minggu: rentang "30 Nov – 6 Des 2026", zona sumbu) yang sekaligus pemicu pemilih tanggal: `Button` `ghost` + ikon `ChevronDown` 16 px membuka popover kalender yang sama dengan `DatePickerFilter` (wajib terisi, tanpa pilihan cepat "Hari ini/Besok"). `aria-label` "Tanggal: {tanggal lengkap}, ubah tanggal". Memilih tanggal = kunjungan Inertia dengan parameter `date` |
| Kanan | Hari / Minggu | `ToggleGroup` segmented, peran `radiogroup`, `aria-label` grup "Tampilan kalender" |
| Kanan | Dokter | `DataTableFilterSelect` (pilihan "Semua dokter"; di Minggu memilihnya kembali ke dokter pertama dan pemicu menampilkan nama dokter terpilih). Di ponsel dipakai `ui/select` kit tanpa "Semua dokter" (§6.2) |
| Kanan | "N menunggu" | `Button` `outline` `sm` (32 px di ≥768 px, 44 px di ponsel) berisi titik 8 px `--warning-solid` (`aria-hidden`) + "{N} menunggu" `tabular-nums`; tautan ke `staff.approvals.index`; `aria-label` "{N} pendaftaran menunggu persetujuan, buka Persetujuan". N = `pendingApprovalsReminderCount`; **disembunyikan bila 0**. Menjadi jalan pintas untuk pending di tanggal atau dokter yang tidak tampil |

Tidak ada tombol "Filters", ikon aktivitas, ikon gear, atau pencarian global.

### 2.3 Baris kesegaran

Satu baris di bawah toolbar, rata kanan, teks 12 px `--muted-foreground`, tinggi `min-h-5`. Dirender `FreshnessIndicator` varian `inline` (hanya kalender yang memakai varian ini):

| Keadaan | Tampilan |
|---|---|
| Segar | Titik 6 px `--success-solid` + "Diperbarui {HH.MM.SS}" (zona sumbu) |
| Basi | Ikon `AlertTriangle` 16 px `--warning-foreground` + "Belum diperbarui sejak {HH.MM}" + `Button` `link` `sm` "Muat ulang"; tanpa `Alert`, tanpa mengubah tinggi baris di ≥768 px. Teks "Data belum dapat dimuat" bila belum pernah berhasil |
| Basi di ponsel | Tautan "Muat ulang" setinggi 44 px (`min-h-11 md:min-h-0`), sehingga baris boleh membesar ke 44 px |

`[VERIFIKASI]` tautan "Muat ulang" masih ada di galat sebaris (`resources/js/components/live/freshness-indicator.tsx`, komponen `InlineStale`); sebuah catatan peta menyebut kalender tanpa aksi "Muat ulang" lama. Keadaan di atas adalah keadaan kode sekarang; kepastian arah ada di [09-open-items.md](../../09-open-items.md).

### 2.4 Bingkai kalender dan header kolom

- **Bingkai:** `Card` tanpa padding (`rounded-2xl`, border `--border`, `overflow-x-auto`); satu-satunya kontainer gulir mendatar; hanya kolom sumbu jam yang menempel di kiri; header tidak menempel vertikal; tinggi mengikuti isi. Isi interaktif berjarak ≥4 px dari tepi bingkai.
- **Header kolom Hari:** avatar gradien (`doctor_id % 5`), nama dokter 14 px/600 (nama lengkap di `title`), "Pasien hari ini: N".
- **Header kolom Minggu:** nama hari + tanggal, "N pasien"; kolom hari ini berlatar `--brand-pink-soft`.
- **Pembatas:** kolom 1 px `--border`; garis jam penuh 1 px `--border`; tanpa garis setengah jam. Header kolom ponsel `px-4`.
- **Lebar kolom:** Hari `min-w-64` (256 px; ponsel `min-w-0`, selebar bingkai); Minggu `min-w-36` (144 px; sumbu 56 + 7 × 144 = 1064 px muat di bingkai ±1102 px pada 1440). Di bawah 1440 px bingkai Minggu bergulir mendatar di dalam bingkai; halaman tidak bergulir mendatar. Konstanta: `columnWidthClass` di `resources/js/components/assistant-calendar/calendar-grid-fit.ts`.
- `[VERIFIKASI]` "Pasien hari ini: N" tampil di header Hari untuk tanggal mana pun yang sedang dibuka (teks tidak mengikuti tanggal); arti N di tanggal selain hari ini belum dikonfirmasi.

### 2.5 Sumbu jam

- Skala **80 px per jam**, satu-satunya skala (`--calendar-hour-height` = `--spacing(20)` di `resources/css/app.css:249`; padanan JS `CALENDAR_HOUR_PX` = 80 di `resources/js/components/assistant-calendar/calendar-geometry.ts:21`). Satu skala untuk pita, garis jam, dan garis waktu. Kira-kira 8 jam terlihat pada 1440×900.
- Kolom sumbu jam selebar 56 px (`w-14`); label jam penuh 12 px `--muted-foreground` `tabular-nums`, rata kanan, 4–20 px di bawah garis jamnya; label penutup 4–20 px di atas garis akhir.
- **Rentang tampil.** Minggu: `axis` dari server. Hari: dihitung di klien dari kolom yang tampil (`dayAxis`): jam bulat `floor(awal sesi pertama)` sampai `ceil(akhir sesi terakhir)` dari semua sesi kolom itu, termasuk sesi kosong yang disembunyikan, dipotong 0–24, tanpa jam tambahan. Tanpa sesi di kolom yang tampil = `axis` server. Celah panjang di antara sesi tetap tampil dengan skala yang sama (blok Tidak tersedia, §2.7).
- **Label jam disembunyikan** (`invisible`, tetap di DOM) bila gelembung jam sekarang bertumpuk dengan kotak teks label: label biasa tersembunyi kira-kira 4 menit sebelum sampai 22 menit setelah jamnya; label penutup 0–22 menit sebelum jam akhir. Gelembung ±8 px + ruang kosong 2 px (`HOUR_LABEL_OFFSET_PX`, `HOUR_LABEL_HEIGHT_PX`, `NOW_BUBBLE_HALF_PX`, `NOW_LABEL_GAP_PX`, `nowCoversHourLabel`).

### 2.6 Garis waktu sekarang

Garis 1 px (`h-px`) `--now-line` selebar kolom, **di belakang kotak** (digambar sebelum sesi di DOM, tanpa z-index; kotak opak menutupnya sehingga teks tidak tampak tercoret), melintas di sela kotak, ruang kosong, dan blok Tidak tersedia. Titik 8 px, gelembung jam "14.32" `tabular-nums`, `pointer-events-none`, `aria-hidden`; bingkai `isolate`; sumbu jam `z-30`. Garis tidak digambar bila jam sekarang di luar sumbu. Jam diambil dari jam lokal halaman yang diperbarui tiap menit ([spec.md](spec.md) §4.13).

### 2.7 Blok "Tidak tersedia" dan "Cuti"

Celah di luar sesi; bukan kontrol. Blok `bg-unavailable` **selebar kolom** (`inset-x-0`, tanpa radius, tanpa inset); pola garis `--border` tiap 12 px. Label 12 px/500 `--muted-foreground` di tengah atas (`pt-2`), tanpa chip berlatar: "Tidak tersedia", "Tidak ada sesi" (tanpa sesi seharian), atau "Cuti · {cabang}" dengan alasan cuti di bawahnya (12 px, maksimal 2 baris). `aria-label` "Cuti {cabang}: {alasan}" (tanpa alasan: "Cuti {cabang}"); blok `aria-hidden` bila hanya dekoratif.

### 2.8 Panel bertumpuk: ukuran dan posisi

- **Lebar** 540 px (`md:w-135`) di ≥768 px; **penuh layar** di <768 px (`inset-0`, tanpa radius). Satu lebar untuk semua panel.
- Tinggi ±92 % layar (`top-4 bottom-4`), jarak kanan `right-4`, `rounded-2xl`, `--shadow-float`, latar `--card`; panel menimpa top bar.
- **Overlay:** satu `--overlay` polos di belakang seluruh tumpukan (dipasang panel pertama); panel di bawahnya tidak diredupkan tambahan dan tidak mengecil.
- **Urutan tumpukan (bawah → atas):** panel daftar pasien sesi selalu paling bawah bila ada; detail di atasnya (atau paling bawah bila dibuka dari kotak); lalu wizard atau riwayat. Walk-in berdiri sendiri (dari slot "Daftarkan") atau tepat di atas panel daftar sesi (tombol "Daftarkan pasien"). Halaman membuka panel satu per satu lewat klik.
- Perilaku geser, intip, tutup, dan fokus: §3.14.

### 2.9 Susunan panel detail

Dari atas ke bawah (rel ikon di kiri di ≥768 px, mendatar di atas isi di ponsel):

| Bagian | Isi |
|---|---|
| Rel ikon | Tiga tombol bulat `outline` ikon 44 px: `History` "Riwayat kunjungan" → panel riwayat; `Paperclip` "Lampiran" → wizard di langkah 3 (nonaktif bila wizard belum aktif, alasan di tooltip); `UserRound` "Profil pasien" → `patient_url` (hanya dirender bila `patient_url` bukan null). Semua ber-`aria-label` dan tooltip. Ponsel: rel mendatar (`flex-row`, garis bawah); ≥768 px vertikal (garis kanan) |
| Header | "No. Referensi" 12 px + `reference_number` 16 px/600 + chip sumber dengan `source_label` lengkap ("Online" / "Langsung (petugas)"); kanan: tombol "×" |
| Kartu pasien | `Avatar` inisial 40 px; nama pasien 16 px/600 + No. RM; kanan: dropdown Status (`ui/dropdown-menu`; pemicu = badge status + chevron) berisi hanya aksi yang diizinkan server (§3.10); tanpa aksi: hanya badge |
| Baris info | Satu kolom di ponsel; dua kolom mulai `sm`: Sesi dan No. antrean berdampingan, "Dokter & cabang" selebar dua kolom. Kotak ikon netral 40 px. Pending: No. antrean "—" |
| Alasan | `Alert` `info`/`danger`: `rejection_reason` atau `cancellation_reason` bila ada |
| Ringkasan simpan | `Alert` `info` "Tersimpan: {bagian}. Menunggu persetujuan dokter: {bagian}." (bagian kosong dihilangkan); hilang saat panel ditutup |
| Informasi umum | Grid dua kolom label 12 px + nilai: nama lengkap, No. RM, cabang, dokter, sumber, status. Tanpa NIK, nomor HP, e-mail, alamat, tanggal lahir |
| Kaki panel | (1) Dua tombol `outline` putus-putus (`border-dashed`, `min-h-11`, `h-auto`, teks boleh membungkus): catatan pemeriksaan dan "Buka halaman kunjungan" (nonaktif bila `visit_url` null); satu kolom di ponsel, dua kolom sama lebar mulai `sm`. (2) Tombol "Selesai" penuh lebar 44 px. (3) Keterangan di bawahnya. "Pindahkan…" berada di baris tombol putus-putus atau baris sendiri di atas "Selesai" |

### 2.10 Susunan panel wizard

Dari atas: (1) header "Catatan Pemeriksaan" (`text-section` 20 px/600) + tombol `>` `ghost` ber-`aria-label` "Tutup panel" + garis pemisah; (2) stepper; (3) kotak info; (4) isi langkah — satu-satunya area yang bergulir (`overflow-y-auto`, `tabindex="0"` bila isi melebihi tinggi, `aria-label` "Isi langkah {n}"); (5) footer menempel di bawah dengan garis pemisah. Header, stepper, kotak info, dan footer tidak ikut bergulir.

## 3. Komponen domain

### 3.1 Pita sesi (rentang waktu sesi di kolom)

Pita adalah kelompok **tanpa permukaan**: tanpa latar, garis, radius, atau bayangan. Satu-satunya permukaan di grid adalah kotak pasien (§3.4, §3.5) dan blok Tidak tersedia/Cuti (§2.7).

- **Posisi:** `--slot-top` dan `--slot-height` dari `start_minute`/`end_minute` × 80 px ÷ 60. Wadah lajur `inset-x-0.5` dan tiap sesi `px-0.5`, jadi kotak berjarak 4 px dari pembatas kolom dan 4 px antar-lajur. Sesi beririsan berdampingan maksimal 4 lajur.
- **Tampilan:** `flex flex-col gap-1 py-1` (ponsel dengan kontrol tunggal `py-0`; ringkasan kolom sempit `py-0.5`); tanpa `overflow-hidden` (supaya cincin fokus kotak tidak terpotong); tanpa gulir di dalam sesi.
- **Baris kepala** `h-4` (16 px): kiri **label sesi** "09.30–10.00 · 5/5" (jam zona cabang, tanpa singkatan zona bila sama dengan sumbu; terisi/kapasitas termasuk pending), 12 px/500 `--muted-foreground` `tabular-nums`, satu baris, elipsis, tanpa latar; kanan tombol teks bila letaknya "kepala". Cabang, status sesi, "Sedang berjalan", "Penuh", dan "Berlanjut…" ada di `title` dan `aria-label` sesi dan di kepala panel daftar sesi.
- **Isi:** kotak janji temu urut `sort_order` lalu `id`, lalu kotak menunggu urut waktu daftar. Jarak kepala→kotak dan antar-kotak 4 px (`gap-1`).
- **Sesi kosong tidak digambar saat diam.** Pita tanpa satu kotak pun (kotak janji temu tampil + kotak menunggu; `isEmptySession`, `calendar-drag.ts`) tidak dirender di Hari dan Minggu, desktop dan ponsel, termasuk sesi yang sudah lewat: tanpa pita, label, slot, tombol teks, teks alasan, maupun perhentian Tab. Sesi berisi pending saja atau pasien berstatus akhir (Selesai, Tidak Hadir) tetap tampil. Tempat sesi kosong berlatar kolom biasa (garis jam), bukan pola Tidak tersedia; celah Tidak tersedia dihitung dari semua sesi. Kolom yang semua sesinya kosong tetap tampil (header + kolom) tanpa teks tambahan. Walk-in ke sesi kosong lewat menu "Daftar walk-in" (`staff/walk-in/create`).
- **Lajur beririsan:** saat diam dihitung hanya dari sesi yang tampil (pita berisi tidak menyisakan lajur lowong untuk sesi kosong tersembunyi); saat drag dihitung dari semua pita yang dirender (termasuk pita samar, §3.6), sehingga sesi beririsan berbagi lajur dan bergeser bila ada sesi kosong beririsan.

#### Aturan muat (deterministik dari tinggi sesi `H`, px = menit × 80 ÷ 60)

Konstanta di `resources/js/components/assistant-calendar/calendar-geometry.ts` (baris 66–74 dan 80–115): kepala `HEAD_PX` 16; padding `PADDING_PX` 8 (4 atas + 4 bawah); jarak `GAP_PX` 4; kotak `BOX_PX` 32 desktop / 44 ponsel; tombol teks di bawah `MORE_PX` 16 desktop / 44 ponsel; lebar minimal tombol teks sebaris `CHIP_MIN_PX` 24 desktop / 44 ponsel; slot "Daftarkan" `SLOT_PX` 24 desktop / 44 ponsel; ringkasan `SUMMARY_PX` 40; nama minimal `NAME_MIN_PX` 48. Angka `_PX` adalah konstanta JS bernama, bukan token CSS; kapan dirapikan menjadi token belum diputuskan ([spec.md](spec.md) §8).

`n` = banyak pendaftaran (berantrean lalu menunggu), `A` = `H` − 8:

1. **Kepala tampil** bila kepala + 1 kotak muat (`16 + 4 + B ≤ A`); walk-in tidak memengaruhi kepala atau kotak.
2. **Kotak ditambah selama muat** (minimal 1 bila `A ≥ B`).
3. **Kotak tersembunyi → tombol teks "+{n−k} lainnya"**: di bawah kotak terakhir (baris sendiri) bila `jarak + MORE` muat; bila tidak, di kanan baris kepala (desktop, kepala tampil); bila tanpa kepala atau di ponsel, sebaris di kanan kotak terakhir (setinggi kotak). Ponsel tidak menaruh tombol teks di kepala 16 px karena targetnya harus 44 px nyata.
4. **Walk-in tanpa kotak tersembunyi:** slot "Daftarkan" di sisa ruang bila sisa ≥ `jarak + SLOT` (28 desktop, 48 ponsel); bila tidak, tombol teks "Daftarkan" di kepala (desktop) atau sebaris (tanpa kepala atau ponsel).
5. **Sesi lebih pendek dari padding + kotak** (`A < B`; desktop ±20 menit): label kiri + satu tombol teks "{n} pasien".
6. **Label jam + kuota di setiap sesi:** bila kepala tidak muat, label kiri "16.00 · 5/5" (jam mulai + kuota) sebaris di kiri kotak pertama, lalu kotak, lalu tombol teks; tepat satu dari kepala atau label kiri tampil. **Kolom sempit** (`narrow`: Minggu, atau Hari dengan sesi tampil lain yang beririsan, dihitung dari keadaan diam agar kotak tidak berubah saat drag dimulai) yang kepala + 1 kotaknya tidak muat: label di atas + tombol teks "{n} pasien" tanpa kotak, padding 2 px (2 + 16 + 4 + 16 + 2 = 40). Sesi berisi pending: "{n} pasien · Belum disetujui" bila muat, bila tidak "{n} pasien" (jumlah tidak pernah digantikan); nama aksesibel "Lihat {n} pasien di sesi {jam}–{jam}, terisi {f} dari {k}" + ", {p} belum disetujui". Ponsel: area sentuh 44 px lewat `after:absolute after:inset-x-0 after:-inset-y-0.5`.
7. **Tanpa pendaftaran (`n = 0`):** tanpa walk-in = kepala bila muat (hanya dipakai pita samar saat drag, §3.6). Dengan walk-in = kepala + slot bila keduanya muat; bila tidak, label kiri + tombol teks "Daftarkan". Karena sesi kosong tidak digambar saat diam, kasus ini tidak muncul di kalender saat diam.
8. **Ponsel, sesi lebih pendek dari 52 px** (`A < 44`; 30 menit = 40 px): tanpa padding atas-bawah, satu baris kontrol setinggi sesi (area sentuh 44 px lewat `after:-inset-y-0.5`): `n ≥ 2` = 1 kotak + "+N" sebaris; `n = 1` dengan walk-in = label kiri + 1 kotak, tanpa tombol.
9. **Lebar minimum nama:** nama setiap kotak tampil ≥ 48 px di semua lebar layar. Lebar kotak diperkirakan dari angka terukur: lebar lajur (kolom terukur ÷ lajur saat diam) − padding pita 4 − label kiri (huruf × 5,6 + 4) − 4 (kotak pertama) − tombol teks sebaris (huruf × 5,6 + 4 + 8, minimal 24 desktop / 44 ponsel) − 4 (kotak terakhir) = `cardPx`. Nama = `cardPx` − dasar kotak (62 + 9 per angka nomor; kotak menunggu 58 / 68) − teks status (jarak 6 + lebar terukur per status 53/62/101/58/42/64; badge 100 / 114) bila tampil. **Urutan lipat**, langkah berikut hanya bila sebelumnya tidak cukup: (a) "+N lainnya" → "+N"; (b) label kiri berupa jam mulai + kuota; (c) teks status kotak yang tidak muat menjadi `sr-only`, **seragam per sesi** (bila satu kotak tampil tidak muat, semua kotak sesi itu tanpa teks status atau badge; `sessionShowsStatus`); (d) kotak terakhir dilipat ke "+N" (letak dihitung ulang: di bawah bila muat); (e) bila kotak tinggal 0, bentuk ringkasan (label di atas + "N pasien"; " · Belum disetujui" hanya bila muat).
10. **Ponsel, sesi berpasien tidak pernah punya tombol teks "Daftarkan"** (kotak nama didahulukan; walk-in tidak pernah melipat kotak). Slot sendiri 44 px muncul bila masih ada sisa ruang setelah semua kotak tampil. Bila sesi punya "+N" atau "N pasien", panel daftar sesi yang dibukanya memuat "Daftarkan pasien" (§3.9). Bila semua kotak tampil tanpa slot, tidak ada jalur walk-in di kalender untuk sesi itu; walk-in lewat menu "Daftar walk-in".

**Sifat yang dijaga test** (`calendar-geometry.test.tsx`): sesi yang menerima walk-in punya tepat satu jalur fokus menuju walk-in (slot atau tombol teks) di desktop; di ponsel sesi berpasien paling banyak satu dan tanpa tombol "Daftarkan"; kotak tampil + tersembunyi = `n`; kepala tampil tepat bila kepala + 1 kotak muat; setiap kotak tampil menyisakan ≥48 px nama; sesi ≥ padding + kotak yang berisi pendaftaran selalu menampilkan ≥1 kotak; tinggi yang dipakai tidak pernah melebihi `A`; "di kepala" hanya bila kepala tampil dan hanya desktop, "sebaris" hanya tanpa kepala atau di ponsel.

#### Contoh terhitung (aturan tinggi saja; lebar belum diketahui)

| Sesi | Pendaftaran, walk-in | Desktop | Ponsel |
|---|---|---|---|
| 30 menit (40 px) | 0, ya | label kiri + "Daftarkan" di label | label kiri + "Daftarkan" sebaris |
| 30 menit | 0, tidak | kepala | kepala |
| 30 menit | 1, ya | label kiri + 1 kotak + "Daftarkan" di label | label kiri + 1 kotak, tanpa tombol |
| 30 menit | 5, tidak | label kiri + 1 kotak + "+4 lainnya" sebaris | label kiri + 1 kotak + "+4" sebaris |
| 30 menit, kolom sempit | 3, ya/tidak | kepala + "3 pasien" di bawah, tanpa kotak | sama |
| 45 menit (60 px) | 2, tidak | kepala + 1 kotak + "+1" di kepala | label kiri + 1 kotak + "+1" sebaris |
| 1 jam (80 px) | 0, ya | kepala + slot | kepala + slot |
| 1 jam | 1, ya | kepala + 1 kotak + "Daftarkan" di kepala | kepala + 1 kotak, tanpa tombol |
| 1 jam | 2, tidak | kepala + 1 kotak + "+1" di bawah | kepala + 1 kotak + "+1" sebaris |
| 1,5 jam (120 px) | 2, ya | kepala + 2 kotak + "Daftarkan" di kepala | kepala + 2 kotak |
| 2 jam (160 px) | 2, ya | kepala + 2 kotak + slot | kepala + 2 kotak (sisa 40 < 48, slot tidak muat) |
| 2 jam | 5, tidak | kepala + 3 kotak + "+2" di bawah | kepala + 2 kotak + "+3" sebaris |
| 3 jam (240 px) | 3, ya | kepala + 3 kotak + slot | kepala + 3 kotak + slot |
| 3 jam | 5, ya | kepala + 5 kotak + slot | kepala + 4 kotak + "+1" sebaris |
| 3 jam | 7, ya | kepala + 6 kotak + "+1" di kepala | kepala + 4 kotak + "+3" sebaris |
| 20 menit (≈27 px, desktop) | 3, tidak / 0, ya | label kiri + "3 pasien" / label kiri + "Daftarkan" | — |

Di layar, langkah 9 dapat melipat lebih jauh dari tabel ini (mis. 3 jam 4 pasien + walk-in di ponsel = kepala + 4 kotak, tanpa tombol). Cek tangan: 1 jam, 1, tidak → 16 + 4 + 32 = 52 dari 72, sisa 20 (cukup untuk teks alasan walk-in 4 + 16); 3 jam, 5, ya → 16 + 5 × 32 + 5 × 4 = 196, sisa 36 ≥ 28 → slot.

### 3.2 Tombol teks sesi

`Button` `variant="ghost"` `size="sm"` dengan `h-4 px-1 rounded-sm text-xs font-medium text-muted-foreground tabular-nums`; tanpa border, latar, atau pil; hover `--accent`; fokus memakai cincin bawaan `Button`.

| Jenis | Teks | Nama aksesibel |
|---|---|---|
| Kelebihan | "+{N} lainnya"; kolom sempit (Minggu, lajur beririsan) dan ponsel: "+{N}" | "Lihat {N} pasien lain di sesi {jam}–{jam}" |
| Ringkasan | "{n} pasien" (+ " · Belum disetujui" bila ada pending dan muat) | "Lihat {n} pasien di sesi {jam}–{jam}, terisi {f} dari {k}" (+ ", {p} belum disetujui") |
| Daftarkan | "Daftarkan" | "Buka daftar pasien sesi {jam}–{jam} untuk mendaftarkan pasien" |

- Sebaris dengan kotak: meregang setinggi kotak (`self-stretch`); di bawah kotak di ponsel `h-11`; **ponsel `min-w-11`** (lebar minimal 44 px; target ≥44×44 dan aturan muat menghitung lebarnya 44 + jarak 4); mulai 768 px tanpa lebar minimal.
- N termasuk kotak menunggu yang tersembunyi. Semua tombol teks membuka panel daftar pasien sesi (§3.9).
- Tombol "Daftarkan" di kepala atau label kiri (desktop) tampak saat hover atau fokus sesi (`opacity-0` → `opacity-100`) dan **bertumpuk di sel label**: label dan tombol berbagi satu sel `grid` (`col-start-1 row-start-1`); tombol `w-full justify-start rounded-none bg-card px-0 hover:bg-card hover:text-foreground`. Saat diam tidak memakan lebar; saat tampak menutup label selebar sel tanpa huruf terpotong dan tanpa z-index.
- Tombol di bawah kotak tanpa padding kiri (tepi teks rata dengan label dan kotak).
- Sorot hasil tersembunyi: bila kotak hasil walk-in, pindah sesi, atau urut ulang tersembunyi di tombol "+N", tombol itu disorot "Baru" (isian `--brand-pink-soft`, teks "+N lainnya · Baru"), menerima fokus, nama aksesibelnya ditambah ", Baru", dan wilayah `aria-live` (`calendar-hidden-result-live`) mengumumkan "{nama} ada di daftar +{N} sesi {jam}–{jam}".

### 3.3 Slot "Daftarkan" dan teks alasan walk-in

- **Bisa daftar** (`walk_in.available` dan slot muat): `Button` ghost selebar sesi **24 px** (`h-6`) di sisa ruang di bawah kotak, garis putus-putus 1 px `--input`, `rounded-sm`, ikon `Plus` 16 px + "Daftarkan" 12 px `--muted-foreground`. Desktop: tampak hanya saat hover sesi atau fokus di dalam sesi (`group-hover`/`group-focus-within`/`focus-visible`; hover slot: latar `--card`, garis `--muted-foreground`); selalu fokusabel dengan nama "Daftarkan pasien walk-in di sesi {jam}–{jam}, sisa kuota {n}"; klik membuka panel walk-in (§3.13). Ponsel: selalu tampak, tanpa garis, `h-11` (44 px nyata).
- **Tidak bisa** (`walk_in.reason`): tanpa kontrol; teks alasan 12 px dirender bila sisa ruang ≥20 px (jarak 4 + `h-4`; `SessionFit.spareHeight`), tampak saat hover atau fokus, `aria-disabled`; selalu ada di `title` dan `aria-label` sesi. Teks alasan dari server, tidak ditulis ulang di klien.
- `opacity` hanya dipakai untuk unsur yang muncul saat hover atau fokus ("Daftarkan", teks alasan, aksi cepat kotak menunggu); saat tampak teksnya penuh.

### 3.4 Kotak janji temu

`button` satu baris (satu pasien = satu kotak) yang membuka panel detail.

| Bagian | Spesifikasi |
|---|---|
| Ukuran | Tinggi 32 px (`h-8`) desktop, 44 px (`min-h-11`) ponsel; `shrink-0`; padding `px-2 py-1.5`; `rounded-sm` (8 px) |
| Latar | `-soft` tone status dari `CALENDAR_STATUS_TONE` (`calendar-status.ts`): Terdaftar `--info-soft`, Menunggu `--warning-soft`, Sedang Diperiksa `--primary-soft`, Selesai `--success-soft`, Terlambat `--danger-soft`, Tidak Hadir `--muted`. Peta kalender menimpa tone bersama `APPOINTMENT_STATUS_TONE` untuk `waiting`, `late`, dan `no_show`; badge halaman lain tetap memakai peta bersama. Tanpa border; langsung di atas kolom putih |
| Ikon status | Lucide 16 px tanpa kotak, warna teks tone, `aria-hidden`: Terdaftar `Clock` `--info-foreground` (kontras 8,01 di `--info-soft`); Menunggu `Hourglass` `--warning-foreground` (6,84); Sedang Diperiksa `Stethoscope` `--primary-active` (6,58); Selesai `Check` `--success-foreground` (6,81); Terlambat `AlarmClock` `--danger-foreground` (7,60); Tidak Hadir `UserX` `--neutral-foreground` (10,55). Arti tetap dari teks status. **Terlambat: keadaan menurut kode sekarang, menunggu hasil sesi keterlambatan** |
| Nomor | `queue_number` 14 px/600 `tabular-nums` `--foreground`, tanpa label "No." |
| Nama | 14 px/500 `--foreground`, satu baris, elipsis; Sedang Diperiksa 600; nama lengkap di `aria-label` dan `title` |
| Status (kanan) | Titik 6 px warna `-solid` tone (`aria-hidden`) + `status_label` server 12 px/500 warna `-foreground` tone; tanpa pil. Teks status seragam per sesi (§3.1 langkah 9 (c)): bila satu kotak sesi tidak muat, semua kotak sesi itu hanya ikon + titik dengan `status_label` `sr-only`. `title` kotak selalu "{nama} · {status_label}". Ini pengecualian khusus kalender atas aturan "status = teks + warna" di `DESIGN.md`: status tetap berteks di `title`, `aria-label`, sr-only, dan panel |
| Sedang Diperiksa | Tint `--primary-soft` + nama 600 + ikon `--primary-active`; tanpa garis kiri |
| Tidak ditampilkan | No. RM, chip sumber, label "No.", kotak ikon, badge berisi warna, border berwarna (semuanya tetap di `aria-label`, `title`, dan panel detail). Tidak ada jam per pasien, harga, atau tombol aksi di kotak |
| Aktif (panel terbuka) | Cincin 2 px `--primary` (`ring-2 ring-primary`); `aria-expanded` |
| Fokus | Roving tabindex satu perhentian Tab di seluruh kalender; cincin `--ring` |
| Hover | Cincin 1 px `--input` (`ring-1 ring-input`), latar status tetap; kursor `grab` bila `can_drag`, selain itu `pointer` |
| Sempit (Minggu 144 px, lajur beririsan) | Nama elipsis; teks status disembunyikan (titik tetap, `status_label` `sr-only`); di lebar <120 px (`tiny`: Minggu ≥2 lajur, Hari ≥3 lajur, dihitung dari lebar minimum kolom ÷ jumlah lajur, bukan diukur saat jalan) hanya nomor + inisial nama |
| Sorot "Baru" | Isian `--brand-pink-soft` bertuliskan "Baru" di kanan nama setelah walk-in, pindah sesi, atau urut ulang; hilang sendiri setelah 30 detik |
| `aria-label` | "No. {n}, {nama pasien}, {status_label}, {source_label}" |

Kontras `--foreground` di atas semua `-soft` ≥14 (`--primary-soft` 15,27).

### 3.5 Kotak menunggu persetujuan

| Bagian | Spesifikasi |
|---|---|
| Bingkai | Latar `--card`, **border 2 px putus-putus `--input`** (`border-2 border-dashed`; kontras 3,44:1), `rounded-sm`, tinggi sama kotak biasa; tanpa `opacity`. Satu-satunya kotak bergaris di grid |
| Isi | Ikon `Hourglass` 16 px `--muted-foreground`, tanpa nomor, nama 14 px/500 `--foreground`, di kanan badge "Belum disetujui" (`ui/badge` tone `warning`, kontras 6,84). Permintaan pindah jadwal (`is_reschedule_request`): label "Pindah jadwal" (12 px/500 `--muted-foreground`, ikon `CalendarClock` 14 px `aria-hidden`) sebelum badge |
| Penanda utuh | Penanda tidak pernah menyusut di tengah huruf: badge `shrink-0`, **utuh atau `hidden`**; label "Pindah jadwal" `shrink-0`, `whitespace-nowrap` (`sr-only` bila tidak muat); ikon `CalendarClock` 16 px selalu utuh. Tampak atau tidaknya diputuskan dari lebar kotak perkiraan (§3.1 langkah 9) dan **seragam per sesi**: badge bila nama ≥48 px dengan badge (dasar 58 + 100; pindah jadwal 68 + 114) dan setiap kotak lain di sesi itu juga menampilkan teks status; teks "Pindah jadwal" per kotak hanya bila badge tampak dan juga muat (+83). Bila badge tidak muat tampil satu penanda: menunggu biasa = titik 6 px `--warning-solid` tanpa pil; pindah jadwal = ikon kalender. Nama satu-satunya yang menyusut. `title` "{nama} · Belum disetujui" (+ " · Pindah jadwal") |
| Posisi | Setelah semua kotak berantrean di sesinya, urut `submitted_at` lalu `id`; ikut aturan muat dan dihitung dalam "+N lainnya" |
| Aksi cepat | Saat hover atau fokus kotak (atau fokus di dalamnya), dua tombol ikon di kanan menggantikan badge, 28 px (`size-7`) desktop / 44 px ponsel, hanya bila `can_approve`/`can_reject`: **Setujui** (`Check`, `outline`, `aria-label` "Setujui {nama}") dan **Tolak** (`X`, `ghost`, `aria-label` "Tolak {nama}"). Setujui = `POST approve` langsung dengan spinner di tombol; Tolak membuka `RejectDialog` (judul "Tolak pendaftaran {nama}?", "Pasien akan menerima notifikasi beserta alasannya.", field "Alasan penolakan" wajib, "Kembali" fokus awal, "Tolak" `destructive`). Di ponsel tombol aksi tidak tampil di kotak; klik kotak membuka panel detail yang selalu memuat Setujui/Tolak di kaki |
| Drag | Tidak bisa (kursor `pointer`, tanpa sensor) |
| `aria-label` | "{nama}, menunggu persetujuan, sesi {jam}–{jam}" (+ ", permintaan pindah jadwal") |
| Galat | 422 approve atau reject: toast `error` dengan pesan server (pada approve toast tetap tampil, `duration: Infinity`) lalu kalender dimuat ulang; 403/404: panel detail menutup tumpukan, selain itu toast akses hilang lalu muat ulang. Satu hook Setujui bersama (`panels/use-approve-appointment.ts`) dipakai kotak menunggu, panel detail, dan panel daftar sesi |

### 3.6 Drag kotak janji temu

`DndContext` satu per bingkai kalender dengan `MouseSensor` (jarak ≥4 px), `TouchSensor` (tekan-tahan 250 ms, toleransi 5 px), dan `KeyboardSensor`; `DragOverlay` untuk hantu. `MouseSensor` dipakai, bukan `PointerSensor`, agar sentuhan yang bergeser 4 px tidak memulai drag dan bentrok dengan gulir. Dari atribut `@dnd-kit` hanya `aria-describedby` yang dipasang ke kotak (`role`, `tabIndex`, `aria-roledescription` tidak dipasang; `tabIndex` tetap roving). Hanya kotak `can_drag` yang punya sensor; kotak menunggu, Sedang Diperiksa, Selesai, dan Tidak Hadir tidak.

| Fase | Tampilan dan aturan |
|---|---|
| Diam | Kursor `grab` saat hover kotak `can_drag`; tanpa pegangan khusus |
| Mulai | Gerak ≥4 px (pointer), tekan-tahan 250 ms dengan toleransi 5 px (sentuh), atau Spasi pada kotak terfokus (keyboard). Kursor `grabbing`. Kotak asal menjadi bayangan di tempatnya (latar `--muted`, border putus-putus `--input`, teks tetap penuh). Hantu (`DragOverlay`) = kotak yang sama, `--shadow-float`, `scale` 1,02, tanpa rotasi. Reload dijeda |
| Di atas pita sesi sama | Sah bila `can_reorder` kotak dan sesi: garis sisip 2 px `--primary` di antara kotak; kotak tersembunyi di "+N" tetap di belakang posisi tampil terakhir. Teks di hantu "Urutan ke-{p}" |
| Di atas pita sesi lain | Sah bila `can_reschedule` kotak dan `move_target.available` sesi tujuan: rentang sesi diberi cincin 2 px `--primary` + latar `--primary-soft` + `rounded-sm` (satu-satunya saat sesi punya permukaan). Teks di hantu "Pindah ke {jam}–{jam} (sisa {n})". Tujuan masuk akhir antrean |
| Di atas tujuan terlarang | Penuh, ditutup, sudah lewat, tidak tersedia/Cuti, di luar pita, atau kotak tanpa hak itu: rentang sesi tidak menyala, kursor `not-allowed`, hantu bergaris `--destructive` + teks `move_target.reason` |
| Sesi kosong saat drag | Setelah drag benar-benar dimulai, sesi kosong yang tujuan sah muncul sebagai **pita samar** (slot putus-putus): tanpa latar, `rounded-sm`, `px-1.5`, garis 1 px putus-putus `--input` di semua sisi (kontras 3,44:1), label "{jam}–{jam} · {terisi}/{kapasitas}" (`--muted-foreground`), tanpa tombol atau alasan, bukan perhentian Tab, tanpa `opacity`. Di bawah pointer atau fokus keyboard tampil sama dengan pita tujuan sah lain (cincin 2 px `--primary` + `--primary-soft`). Sesi kosong tidak sah tetap tersembunyi. Pita samar tetap tampil selama dialog Pindahkan terbuka dan hilang seketika bila dialog ditutup tanpa pindah; saat sukses pita ditahan sampai kalender baru tiba lalu tampil sebagai pita biasa berisi pengganti tanpa kedip |
| Lepas di posisi yang sama | Urut ulang tanpa perubahan dianggap batal: tanpa dialog |
| Lepas di terlarang atau Esc | Kotak kembali ke asal (animasi 200 ms dari `--motion-drop-duration`, kurva `--motion-panel-ease`; `dropAnimation` membaca token saat jalan, 0 pada reduced motion); tanpa dialog; reload dilanjutkan |
| Lepas di tujuan sah | Hantu hilang, bayangan tetap, `MoveAppointmentDialog` terbuka (`source = 'drag'`, `initialIntent` terisi) |
| Sukses | Urut ulang: toast flash server. Pindah sesi: toast dibuat klien "{nama} dipindah ke sesi {jam}–{jam} {zona}, nomor antrean {n}." (jalur JSON reschedule tidak mengirim flash). Kalender dimuat ulang; kotak (pada pindah sesi: kotak pengganti) disorot "Baru" dan menerima fokus; hasil tersembunyi di "+N" ikut aturan §3.2 |
| Galat 422 | Dialog tetap terbuka dengan `Alert` `danger` + pesan server; kapasitas penuh menampilkan sesi alternatif (maksimal 5 tombol; memilih = mengganti sesi tujuan di dialog); kotak di kalender kembali ke asal |

- **Keyboard:** `keyboardCodes` eksplisit `{start: ['Space'], end: ['Space', 'Enter'], cancel: ['Escape', 'Tab']}` dan `coordinateGetter` kustom (atas/bawah = urutan, kiri/kanan = sesi). Spasi mengambil; panah atas/bawah mengubah posisi di sesi; panah kiri/kanan berhenti hanya di pita asal dan pita tujuan sah (pita terlarang dilewati; alasannya diumumkan saat pointer berada di atasnya); kembali ke pita asal = posisi kembali ke awal; Enter atau Spasi melepas (membuka dialog); Esc membatalkan dan menjaga fokus di kotak; Tab membatalkan lalu memindahkan fokus ke elemen berikutnya secara manual (`restoreFocus` `@dnd-kit` dimatikan). Enter pada kotak yang tidak sedang di-drag membuka panel detail. Aturan lengkap tombol: [spec.md](spec.md) §4.9.
- **Penyangga tombol keyboard:** sensor keyboard `@dnd-kit` memasang pendengar `keydown` lewat `setTimeout(0)` setelah drag dimulai, sehingga tombol pada jeda itu hilang. Karena itu `bufferEarlyKeys` (`use-calendar-drag.ts`) menahan tombol di fase tangkap lalu mengirimnya ulang ke elemen aktif setelah sensor siap; hanya tombol `KEYBOARD_CODES` dan panah yang ditahan, tombol dengan Ctrl/Meta/Alt dilewatkan, dan antrean dibuang bila drag sudah tidak aktif saat dikirim ulang.
- **Pengumuman (`aria-live="polite"`, `announcements` `@dnd-kit`)**: teks di §4. Instruksi lewat `screenReaderInstructions` dan `aria-describedby` kotak.
- **Alternatif tanpa drag:** tombol "Pindahkan…" di panel detail dan per baris di panel daftar sesi membuka dialog yang sama (`source = 'button'`). Halaman mencari pendaftaran itu di props kalender terbaru; bila tidak ditemukan, dialog tidak dibuka.
- **`style`:** posisi hantu dan kotak sortable memakai `transform`/`transition` dari `@dnd-kit` (pengecualian gaya; §3.14).

### 3.7 Dialog Pindahkan (`MoveAppointmentDialog`)

Satu komponen untuk drag dan tombol "Pindahkan…" (`ui/dialog`, lebar maksimal 480 px, `--shadow-float`). Dirender halaman; reload dijeda selama terbuka.

| Bagian | Spesifikasi |
|---|---|
| Judul | Urut ulang: "Ubah urutan {nama}?"; pindah sesi: "Pindahkan {nama} ke sesi {jam}–{jam}?" (+ ", {tanggal pendek}" bila beda hari); dari tombol sebelum memilih: "Pindahkan {nama}" |
| Pilihan (hanya `source = 'button'`, atau untuk mengubah pilihan drag) | Kotak tanpa `can_reschedule` (mis. Menunggu) dari tombol langsung berisi pemilih posisi saja. Selain itu grup radio "Tujuan": (a) "Tetap di sesi ini, ubah urutan" + "Posisi di antrean" (`Select`: "Paling depan", "Setelah nomor {n} · {nama}", …; hanya bila `can_reorder`); (b) daftar sesi tujuan dari tampilan yang sedang terbuka (`targetSessions`, unik per `id`): satu radio per sesi "{jam}–{jam} · {doctor_name} · {cabang} · sisa {n}" (tanggal pendek di Minggu), sesi `move_target.available` false nonaktif dengan alasannya; (c) tautan "Pilih tanggal lain" (`Button` `link`) ke halaman ubah jadwal |
| Kalimat akibat | Urut ulang: "Urutan antrean sesi ini berubah. Nomor antrean tidak berubah." Pindah sesi: "Nomor antrean akan berubah: pasien masuk akhir antrean sesi tujuan dengan nomor baru, jadwal lama dibatalkan, dan pasien diberi tahu lewat notifikasi." |
| Alasan | `Textarea` "Alasan perubahan urutan" atau "Alasan pindah jadwal", wajib, maksimal 255, galat di bawah field |
| Tombol | Kiri "Kembali" (`outline`, fokus awal); kanan "Simpan urutan" atau "Pindahkan" (`default`; nonaktif bila tujuan atau alasan kosong; spinner saat mengirim) |
| Kirim | Urut ulang: `router.post` reorder (`ordered_appointment_ids` lengkap, `reason`); pindah: `postJson` reschedule (`appointment_session_id`, `reason`); kontrak di [backend.md](backend.md) |
| Galat | 422 di tempat (`Alert` `danger` di atas tombol; kapasitas penuh + sesi alternatif "Sesi lain yang masih ada kuota" sebagai tombol pengganti tujuan); 403/404: dialog tutup + toast `error` "Anda tidak lagi punya akses ke pendaftaran ini." |
| Tinggi | `max-h-11/12 overflow-hidden`; hanya isi tengah yang bergulir (`data-test="move-dialog-body"`, `min-h-0 overflow-y-auto`); judul, kalimat akibat, dan kaki tetap terlihat |
| Sukses | `onMoved(highlightAppointmentId, result)` dengan `MoveResult = {kind: 'reorder'} \| {kind: 'reschedule'; booking}`; fokus ke kotak hasil. Panel yang terbuka: pindah sesi mengganti id lama di entri tumpukan (detail/wizard/riwayat) dengan id pengganti `result.booking.appointment.id`; urut ulang memuat ulang panel detail lewat prop lokal `detailReloadToken` tanpa memasang ulang panel |
| Galat klien setelah 201 | Pindah sudah terjadi di server: galat dicatat `console.error`, toast sukses "{nama} sudah dipindah. Kalender dimuat ulang.", dialog tutup, `router.reload()`. Galat jaringan sebelum respons: toast "Gagal menyimpan…" dan dialog tetap terbuka |
| Esc / Kembali | Tutup tanpa request; kotak hasil drag kembali ke asal; fokus ke pemicu (kotak atau tombol "Pindahkan…") |

`[VERIFIKASI]` dua hal pada dialog belum dipastikan: (1) untuk kotak Menunggu dari tombol, posisi awal = posisi saat ini dan "Simpan urutan" aktif begitu alasan diisi walau posisi tidak berubah (terkirim sebagai urut ulang tanpa perubahan dan tercatat di audit); (2) bila `onMoved` melempar setelah toast sukses, dua toast sukses tampil. Keduanya diteruskan sebagai usulan ke [09-open-items.md](../../09-open-items.md).

### 3.8 Panel bertumpuk: geser, intip, dan fokus

Dibangun dari `@radix-ui/react-dialog`, satu `Dialog` per panel (bukan `ui/sheet`, karena overlay Sheet tidak memuat panel kedua yang tetap terlihat). Komponen: `panels/calendar-panels.tsx` (`CalendarPanels`), `panels/panel-layer.tsx`, `panels/use-panel-stack.ts`.

- **Panel pertama** masuk dari kanan (geser ke kiri) selama `--motion-panel-duration` (300 ms) dengan `--motion-panel-ease` (`cubic-bezier(0.22, 1, 0.36, 1)`); overlay memudar masuk sedikit lebih dulu.
- **Panel kedua dan ketiga** muncul di sisi kiri panel di bawahnya (mulai transparan), lalu bergeser ke kanan sambil makin jelas ke posisi teratas. Panel di bawahnya terdorong ke kanan hingga hanya tepi kirinya terlihat selebar **112 px** (`w-28`; rel ikon dan sedikit isi); sisanya keluar layar. Antara tepi kanan panel teratas dan tepi kiri bagian intip ada **celah 12 px** (`--spacing(3)`), bayangan `--shadow-float` dan radius 16 px tetap, sehingga panel bawah terbaca sebagai kartu terpisah. Hanya satu panel lama terlihat; panel yang lebih dalam keluar layar sepenuhnya (kelas geser di `panel-layer.tsx:44–49`).
- **Penutupan** panel teratas: bergeser ke kiri sambil memudar; panel di bawahnya meluncur kembali ke posisi penuh; durasi dan kurva sama.
- Panel lama tetap terpasang (state wizard tidak hilang saat riwayat dibuka di atasnya) tetapi `inert` + `aria-hidden`; bagian intip tidak interaktif; kembali hanya lewat `>`, Esc, atau tombol di panel.
- **Ponsel (<768 px):** tanpa intip; tiap panel penuh layar; panel baru masuk dari kanan dan menutupi panel di bawahnya (tetap terpasang tetapi `inert`); tutup = geser balik; satu panel terlihat.
- **Reduced motion:** `prefers-reduced-motion: reduce` mematikan semua geser dan memudar (kelas `motion-reduce:transition-none motion-reduce:animate-none` di komponen); panel langsung muncul atau hilang di posisi akhir; urutan DOM, fokus, dan intip tidak berubah.
- **Tombol tutup:** panel bertumpuk (wizard, riwayat, walk-in) memakai `>` (`ChevronRight`, `aria-label` "Tutup panel") yang menutup hanya panel teratas; panel pertama (detail) memakai "×" (`aria-label` "Tutup") yang menutup seluruh tumpukan dan overlay.
- **Esc** menutup hanya panel teratas (lapisan teratas Radix). Esc di wizard dengan isian berubah memicu dialog konfirmasi yang sama dengan "Batal"; Esc berikutnya menutup dialog dulu. Klik overlay menutup seluruh tumpukan hanya bila tidak ada isian wizard berubah; bila ada, dialog konfirmasi.
- **Fokus:** saat panel terbuka, fokus pindah ke judul panel (`h2`, `tabIndex=-1`), bukan kontrol pertama; fokus terkurung di panel teratas. Saat ditutup, fokus kembali ke pemicunya: detail → kotak yang dibuka; wizard → tombol "Isi catatan pemeriksaan" (tombol pembuka diteruskan dari klik lewat `event.currentTarget` dan disimpan per lapisan; cadangan: elemen fokus saat dibuka, lalu judul panel teratas); riwayat → tombol "Lihat riwayat kunjungan" atau ikon rel; walk-in → slot yang diklik. Fokus dikembalikan **hanya bila fokus hilang** (`document.activeElement` null atau `body`, elemennya terlepas dari DOM, atau masih di dalam panel yang ditutup); perpindahan fokus yang disengaja aplikasi ke elemen terhubung di luar panel tidak ditimpa. **Walk-in sukses:** `onChanged(id)` mengisi `pendingFocusId`; begitu kotak pendaftaran baru muncul di grid ia digulir ke area tampak (`scrollIntoView({ block: 'nearest' })`) dan menerima fokus; bila panel masih terbuka, kotak itu menjadi pemicu fokus-kembali. Reload tidak memindah fokus panel.
- `Select` di dalam panel memakai portal bawaan `ui/select` dan tidak menutupi footer wizard.
- **Simpan dan galat akses:** selama rantai simpan panel memanggil `onSavingChange(true/false)` (reload dijeda); respons 403/404 di tengah jalan menutup seluruh tumpukan dan menampilkan toast `error`; 422 ditangani di tempat.
- **Atribut:** tiap panel `role="dialog"` `aria-labelledby` judul; tumpukan `data-test="calendar-panels"`; panel `data-test="calendar-panel-{detail|wizard|history|walk-in}"`.

### 3.9 Panel daftar pasien sesi

Entri tumpukan `session-list` (`SessionListPanelProps`), dibuka **hanya** dari tombol teks sesi (§3.2). Isi dibaca dari props kalender terbaru (tanpa endpoint).

- **Kepala:** judul "Pasien sesi {jam}–{jam}" (`h2`, `tabIndex=-1`) + baris meta 14 px `--muted-foreground` "{doctor_name} · {cabang} · {tanggal}" dan badge sesi + "Terisi {n}/{m}"; tombol `>` atau "×". Badge status sesi = `state_label` server; "Sedang berjalan" dan "Penuh" adalah teks klien (`panels/panel-text.ts`); semua badge kepala bertone `neutral`. Panel menerima props lokal `isFirst` dan `onOpenWalkIn`.
- **Daftar:** `ol` ber-`aria-label` "Pasien sesi {jam}–{jam}"; semua kotak sesi dengan anatomi §3.4/§3.5, **tinggi 44 px di semua lebar**, nomor, nama, teks status, sumber `source_short_label` dan No. RM boleh tampil di baris kedua; urut `sort_order` lalu pending; klik atau Enter membuka panel detail di atasnya. Baris pending berborder 2 px putus-putus `--input` dan punya Setujui/Tolak yang selalu tampak. Ponsel: baris `flex-wrap`, tombol buka `basis-full md:basis-0`, aksi (Pindahkan, Setujui/Tolak) `ml-auto` turun ke baris kedua rata kanan; isi panel `overflow-x-hidden`. Dialog Tolak dari panel ini menjeda reload (`onSavingChange`).
- **"Daftarkan pasien"** (`outline`) di bawah daftar bila `walk_in.available` (membuka panel walk-in di atasnya); selain itu `walk_in.reason` 14 px.
- **"Atur urutan"** (`outline`, hanya bila sesi `can_reorder` dan ≥2 kotak `can_reorder`): mode urut ulang; hanya kotak `can_reorder` yang bisa dipindah, kotak lain tetap di posisinya dan bertanda "Tidak bisa dipindah". Tiap baris punya pegangan drag (`GripVertical`, `@dnd-kit/sortable`, sensor pointer + keyboard bawaan: Spasi atau Enter mengambil; `aria-label` "Seret {nama}") dan tombol ikon "Naikkan {nama}" / "Turunkan {nama}" (44 px ponsel, 32 px ≥768 px); fokus mengikuti baris yang dipindah + pengumuman `aria-live`. Kolom "Alasan perubahan urutan" (wajib, maksimal 255); "Kembali" (keluar mode tanpa simpan) dan "Simpan urutan" (`default`) → `POST staff/queue/{session}/reorder` dengan seluruh id `can_reorder`. Selama mode, panel memanggil `onSavingChange(true)` dan memakai salinan urutan saat mode dibuka. 422 (daftar berubah): `Alert` `danger` + "Muat ulang".
- **"Pindahkan…"** per baris (tombol ikon `MoveRight`, `aria-label` "Pindahkan {nama}") bila `can_drag` → `onMoveRequest`.

### 3.10 Panel detail pendaftaran

Data dimuat saat dibuka dari `staff.calendar.appointments.show` ([backend.md](backend.md)). Selama memuat: `Skeleton className="bg-muted"` seukuran isi. Galat: `Alert` `danger` "Gagal memuat detail pendaftaran." + "Coba lagi" (`ghost`); 404 di luar scope: panel menutup dan toast `error` "Pendaftaran tidak ditemukan."

- **Dropdown Status** memuat hanya aksi yang diizinkan server (`actions`): "Check-in", "Panggil", "Tandai Tidak Hadir", "Pulihkan ke antrean", "Batalkan pendaftaran". "Batalkan" dan "Tidak Hadir" membuka dialog konfirmasi yang ditulis khusus di `panels/status-confirm-dialog.tsx` (batal: judul "Batalkan pendaftaran {nama}?", "Kuota sesi akan dibuka untuk pasien lain.", "Alasan pembatalan" wajib, "Kembali", "Batalkan pendaftaran"). "Selesai" tidak ada di dropdown. Respons 403 pada aksi status memakai teks 404 "Anda tidak lagi punya akses ke pendaftaran ini."; 403 saat simpan catatan "Anda tidak punya izin menyimpan catatan ini."; keduanya menutup tumpukan + toast `error`.
- **Tombol catatan pemeriksaan:** belum ada isi (`wizard.has_content` false) = "Isi catatan pemeriksaan" `outline` putus-putus, border `--primary`, teks dan ikon `--primary` di atas `--card`, membuka wizard, nonaktif bila `wizard.active` false (alasan `wizard.reason` di teks bantuan, mis. "Catatan pemeriksaan bisa diisi setelah pasien dipanggil."). Sudah ada isi = latar `--success-solid`, teks putih, ikon `Check` 16 px di kanan, "Edit catatan pemeriksaan"; tetap membuka wizard.
- **"Selesai":** `Button` `default` (gradien `--primary-gradient`) penuh lebar 44 px, **aktif hanya bila `actions.complete`**; klik = `POST` `complete` tanpa dialog. Saat nonaktif (`disabled:opacity-50`) di bawahnya baris keterangan (ikon `Info` 16 px + 14 px `--muted-foreground`) berisi `actions.complete_reason` apa adanya dari server; frontend tidak menurunkan teks atau aturan. Saat aktif keterangan tidak dirender. Panel punya satu tombol utama ("Selesai"). **Keterlambatan: tombol Selesai dan alasan `not_checked_in` untuk pasien Terlambat adalah keadaan kode sekarang, menunggu hasil sesi keterlambatan.**
- **"Pindahkan…":** `Button` `outline` (ikon `MoveRight`) tampil bila `actions.reorder` atau `actions.reschedule`; memanggil `onMoveRequest(id, 'button')`. Jalur utama non-drag dan jalur di ponsel.
- **Pendaftaran menunggu persetujuan:** dropdown Status tanpa aksi antrean; No. antrean "—". Bila `reschedule_from` bukan null: kotak info netral (`--muted`, kotak ikon `CalendarClock`) berjudul "Jadwal lama" dengan "{jam}–{jam} {zona} · {tanggal pendek}", "{doctor_name} · {branch_name}", "{reference_number} · {status_label}", lalu `note` server apa adanya (tidak dirender bila null; mis. "Jadwal lama dibatalkan bila permintaan ini disetujui."); judul panel tetap "Detail Pendaftaran" dengan label "Pindah jadwal" di header. Kaki panel berisi "Setujui" (`default`, penuh lebar 44 px, bila `actions.approve`; sesudah sukses detail dimuat ulang dan `onChanged()`) dan "Tolak" (`outline` bertulisan merah, bila `actions.reject`; dialog alasan §3.5), menggantikan tombol catatan dan "Selesai". Tanpa flag: keterangan alasan server bila ada.

### 3.11 Wizard catatan pemeriksaan

**Stepper (4 langkah).** Empat kolom sama lebar; tiap kolom dari atas: lingkaran → label "LANGKAH n" → judul langkah.

| Langkah | Judul di stepper | Ikon |
|---|---|---|
| 1 | Keluhan & Pemeriksaan | `ClipboardList` |
| 2 | Diagnosis & Tindakan | `Stethoscope` |
| 3 | Obat & Lampiran | `Pill` |
| 4 | Ringkasan & Visibilitas | `ClipboardCheck` |

Judul penuh langkah 4 di isi: "Ringkasan, Rekomendasi & Visibilitas". Label "Langkah n" tampil kapital lewat `uppercase`, `text-caption` 12 px/500 `--muted-foreground` (kontras 7,41), tanpa jarak huruf lebar; ini pengecualian khusus stepper atas aturan "tidak ada label kecil huruf kapital". Judul 14 px/600 `--foreground`, boleh dua baris, rata tengah. Lingkaran `size-8` (32 px), ikon 16 px, tidak interaktif.

| Keadaan | Lingkaran | Kontras ikon |
|---|---|---|
| Belum | Latar `--card`, border 1 px `--input`, ikon `--muted-foreground` | 3,44 / 7,41 |
| Aktif | Latar `--primary-soft`, border 2 px `--primary`, ikon `--primary`; cincin putus-putus 1 px `--primary` berjarak 2 px (dekoratif); `aria-current="step"` | 4,35 |
| Selesai | Latar `--success-soft`, border 1 px `--success-border`, centang `Check` `--success-solid` tergambar (SVG `pathLength=1` + utilitas `stroke-draw`, aktif lewat `data-drawn="true"`); teks tersembunyi "selesai" | 4,79 |

Garis penghubung 2 px antar-lingkaran: belum dilalui `--table-border`; selesai `--success-border`; di kanan langkah aktif lapisan `--primary` `origin-left` berdiri di `scaleX` 1/2, mengisi ke 1 saat Lanjut lalu warnanya berganti `--success-border`. Hanya `transform`, `opacity` (unsur dekoratif), warna, dan `stroke-dashoffset` yang beranimasi; tanpa `width`.

**Gerak Lanjut n→n+1** (total ±450 ms, kurva `--motion-panel-ease`): isi lama memudar keluar 150 ms (`--motion-step-duration`); lingkaran n crossfade ke Selesai 200 ms (`--motion-stepper-duration`) dan centang tergambar; garis n→n+1 mengisi 300 ms (`--motion-stepper-fill`) mulai 100 ms; lingkaran n+1 crossfade ke Aktif + `scale` 0,92→1 mulai 250 ms; isi baru memudar masuk 150 ms. Sebelumnya (n+1→n) kebalikannya. Saat panel baru dibuka tanpa jeda. Saat Simpan sukses semua lingkaran Selesai sesaat sebelum panel menutup. `prefers-reduced-motion: reduce`: semua durasi 0. Pergantian isi langkah memudar keluar → kosong → memudar masuk tanpa skeleton, total ≤0,5 dtk (2 × 150 ms); fokus pindah ke judul langkah (`h3`, `tabIndex=-1`).

**Kotak info** (`Alert` `info`, `rounded-lg`, di semua langkah, tidak bergulir; teks per mode di §4): mode `unavailable` memakai `Alert` `warning` berisi alasan + tautan "Buka halaman kunjungan" (`visit_url`).

**Isi tiap langkah:** satu kolom; label di atas field; field `Textarea` (16 px di ponsel); nilai awal = `wizard.record`. Tiga keadaan field menurut mode: field di `wizard.direct_fields` = simpan langsung (tanpa penanda); field di `wizard.request_fields` = dikirim sebagai permintaan (bantuan 14 px "Dikirim ke dokter sebagai permintaan." dan `Badge` `warning` "Menunggu dokter" bila nilainya berubah); di luar kedua daftar = `readOnly`, latar `--muted`, bantuan "Hanya-baca."

| Langkah | Isi |
|---|---|
| 1 | `complaint` "Keluhan"; `findings` "Hasil pemeriksaan" |
| 2 | `diagnosis` "Diagnosis"; `treatment` "Tindakan"; tombol `outline` "Lihat riwayat kunjungan" (ikon `History`) → panel riwayat. Tanpa odontogram |
| 3 | `medication` "Obat/resep"; "Lampiran": daftar berkas kunjungan (nama, ukuran, "Tampil ke pasien"/"Tidak tampil ke pasien") dan input unggah "Pilih berkas" (JPG, JPEG, PNG, PDF), hanya bila `wizard.can_manage_files`; selain itu "Anda tidak punya izin mengelola lampiran." Lampiran diunggah saat dipilih |
| 4 | `summary` "Ringkasan pemeriksaan"; `recommendation` "Rekomendasi perawatan"; "Visibilitas": satu `Switch` "Tampilkan ke pasien" per bagian (aktif bila `wizard.can_manage_visibility`; selain itu hanya-baca dengan "Anda tidak punya izin mengatur visibilitas."); "Alasan perubahan" (`Textarea`, wajib) hanya bila ada field `request_fields` yang berubah |

Catatan internal (`internal_note`) tidak ada di wizard. Galat validasi server tampil di bawah field dan fokus ke field galat pertama; galat gabungan `change_request` sebagai `Alert` `danger` di atas isi.

**Footer** (garis pemisah di atas):

| Langkah | Kiri | Tengah | Kanan |
|---|---|---|---|
| 1 | "Batal" (`ghost`) | — | "Lanjut" (`default`, ±50 %) |
| 2–3 | "Batal" | "Sebelumnya" (`outline`, ±37 %) | "Lanjut" (`default`, ±37 %) |
| 4 | "Batal" | "Sebelumnya" | "Simpan" (`default`; nonaktif bila mode `unavailable`, alasan terlihat di kotak info) |

- "Lanjut" menampilkan ikon `ArrowRight` 16 px hanya saat hover atau fokus keyboard; "Simpan" tanpa panah. "Lanjut" tidak memvalidasi isi (semua field boleh kosong) kecuali "Alasan perubahan" saat Simpan.
- "Batal" menutup wizard bila tidak ada isian berubah; bila ada, dialog "Buang isian yang belum disimpan?" (kalimat "Perubahan pada catatan pemeriksaan {nama} tidak akan disimpan.", "Kembali" fokus awal, "Buang" `destructive`).
- **Simpan:** rantai berurutan `PATCH` (field `direct_fields` yang berubah; atau `PATCH {}` untuk membuat catatan pertama) → `POST` permintaan perubahan (field `request_fields` yang berubah, `proposed_values` + `reason`, butuh catatan yang sudah ada) → `PUT` visibilitas per sakelar yang berubah; mode `request_change` murni hanya langkah kedua (kontrak di [backend.md](backend.md)). Selama rantai tombol Simpan ber-`Spinner` dan `disabled`, dan panel memanggil `onSavingChange(true)`.
- **Setelah Simpan:** lingkaran 4 hijau → wizard menutup → panel detail menampilkan `Alert` `info` ringkasan "Tersimpan: {bagian}. Menunggu persetujuan dokter: {bagian}." + toast flash server per permintaan → tombol detail menjadi hijau "Edit catatan pemeriksaan".
- **Bila permintaan gagal setelah PATCH sukses:** bagian PATCH tetap tersimpan; `Alert` `danger` di atas isi "Perubahan langsung sudah tersimpan, tetapi permintaan perubahan belum terkirim. {galat}"; isian `request_fields` tetap ada dan Simpan berikutnya hanya mengirim yang belum; wizard tidak menutup.

### 3.12 Panel riwayat kunjungan

Dimuat saat dibuka dari `staff.calendar.appointments.visit-history` ([backend.md](backend.md)); skeleton `bg-muted` (tiga entri). Judul "Riwayat Kunjungan" + nama pasien; tombol `>`.

- Latar isi `--muted`; tiap kunjungan satu `Card` putih (border `--border`, `rounded-2xl`, padding 16 px, tanpa bayangan), jarak antar-kartu 12 px. Kiri: tanggal dua baris (bulan singkat 12 px `--muted-foreground`, tanggal 20 px/600 `--foreground` `tabular-nums`; tahun di `aria-label`). Kanan: tanggal lengkap "Selasa, 10 November 2026" (zona cabang) + jam, "drg. Rina · Cabang Utama" (14 px `--muted-foreground`), lalu bagian catatan sebagai daftar label–nilai: Keluhan, Hasil pemeriksaan, Diagnosis, Tindakan, Obat/resep, Ringkasan pemeriksaan, Rekomendasi perawatan. Bagian kosong tidak tampil; seluruhnya kosong: "Catatan kunjungan ini belum diisi." Teks panjang memakai `ExpandableText`. Urutan terbaru lebih dulu, maksimal 10 kunjungan.
- Tiap entri punya tautan "Buka kunjungan" (`visit_url`, `Button` `link`, bila ada).
- Kosong: "Belum ada kunjungan sebelumnya." Galat: `Alert` `danger` "Gagal memuat riwayat kunjungan." + "Coba lagi".
- Tampilan hanya apa yang boleh dibaca asisten menurut scope praktik dan tanpa `internal_note`; bagian catatan tidak disaring menurut `is_visible_to_patient`. Aturan data: [backend.md](backend.md) dan [../06-clinical-records/spec.md](../06-clinical-records/spec.md).

### 3.13 Panel walk-in

Dibuka dari slot "Daftarkan" (§3.3) atau dari tombol "Daftarkan pasien" di panel daftar sesi. Entri tumpukan `{type: 'walk-in', session: CalendarSession | CalendarWalkInAlternative}` membawa ringkasan sesinya sendiri sehingga tetap bekerja untuk sesi alternatif yang tidak tampil di kalender. Memakai form dan route walk-in yang ada: `components/booking/walk-in-patient-field.tsx` (cari pasien, akun sementara, anggota keluarga, pasien tanpa akun; tombol "Cari") dan checklist `booking-checklist` varian petugas.

Susunan dari atas: judul "Daftarkan pasien" + `>` (atau "×" bila panel pertama) → ringkasan sesi hanya-baca (sumur key-value `grid-cols-[auto_minmax(0,1fr)]` di `panels/walk-in-panel.tsx:124`: Dokter, Cabang, Sesi "08.00–12.00 WIB", Tanggal, "Sisa kuota N") → pilih pasien → alert masalah (kuota penuh dengan sesi alternatif, sudah terdaftar) → checklist "Identitas pasien sudah dicek" (wajib) → satu tombol utama "Daftarkan pasien" (nonaktif bila belum ada pasien atau checklist belum dicentang; alasan terlihat).

- Simpan = `POST staff/walk-in` lewat `postJson` (`resources/js/lib/json-post.ts`): sukses `201 {booking}` → ringkasan sukses di panel yang sama ("Pasien terdaftar", badge Terdaftar, "Nomor antrean N", "Daftarkan pasien lain" / "Selesai"); kalender dimuat ulang (`onChanged(id pendaftaran baru)`); kotak baru disorot.
- Galat 422 kapasitas = `Alert` `danger` + sesi alternatif (maksimal 5 tombol); memilih salah satu tidak pindah ke sesi di kalender: panel mengganti `session` pada entri dengan alternatif yang dipilih dan membuka kembali form.
- Panel tidak mendeteksi dini "sudah terdaftar" (tidak menerima `activeAppointments`); keadaan itu muncul sebagai galat 422 dari server setelah "Daftarkan pasien". Pembentuk body `walkInPayload` menyalin `payload()` halaman walk-in (hal terbuka OQ-69 di [09-open-items.md](../../09-open-items.md)). Tanpa wizard dan tanpa langkah.

### 3.14 Gaya, token, dan pengecualian

| Hal | Isi |
|---|---|
| Token gerak | `--motion-panel-duration` 300 ms, `--motion-panel-ease`, `--motion-step-duration` 150 ms, `--motion-stepper-duration` 200 ms, `--motion-stepper-fill` (= `--motion-panel-duration`), `--motion-drop-duration` (= `--motion-stepper-duration`); definisi di [../../design/02-design-tokens.md](../../design/02-design-tokens.md) |
| Token warna | `--now-line`, `--unavailable-pattern`, `-soft`/`-solid`/`-foreground` per tone, `--primary-soft`, `--brand-pink-soft`, `--overlay`, `--shadow-float` |
| Nilai lewat `style` | Hanya `--slot-top` dan `--slot-height` (posisi pita, blok Tidak tersedia/Cuti, garis waktu; `slotStyle` dan `axisStyle` di `calendar-geometry.ts`) dan `transform`/`transition` dari `@dnd-kit` |
| `setInterval` | Satu-satunya pengecualian pemakaian `setInterval` di kalender: jam lokal per menit (`use-now-time.ts`; [spec.md](spec.md) §4.13) |
| Ikon | Lucide; kotak ikon berwarna hanya di ringkasan "N janji temu"; ikon di kotak tanpa kotak |
| `opacity` | Larangan `opacity` pada teks atau kotak berteks yang tampak redup; hanya unsur hover/fokus (§3.3) yang boleh `opacity-0` → `opacity-100` |

## 4. Teks UI khusus domain

Teks tetap dalam bahasa Indonesia, tanpa istilah Inggris. Teks server (`status_label`, `source_label`, `source_short_label`, `walk_in.reason`, `actions.complete_reason`, `move_target.reason`, `reschedule_from.note`) dipakai apa adanya dan tidak ditulis ulang di klien. Teks kalender ada di `resources/js/components/assistant-calendar/calendar-text.ts` (`CALENDAR_TEXT` dan fungsi teks); teks panel, dialog, dan wizard ada di `resources/js/components/assistant-calendar/panels/panel-text.ts`. Format jam dan tanggal: [../../design/05-ux-writing.md](../../design/05-ux-writing.md).

| Elemen | Teks |
|---|---|
| `h1`, `<title>`, breadcrumb | Dashboard |
| Jumlah di toolbar | "{n} janji temu" |
| Tombol hari ini, panah | "Hari ini"; `aria-label` "Hari sebelumnya" · "Hari berikutnya" (Minggu: "Pekan sebelumnya" · "Pekan berikutnya") |
| Pemilih tanggal | Label "Tanggal"; `aria-label` "Tanggal: {tanggal lengkap}, ubah tanggal"; di ponsel bila teks tampak lebih pendek: "Tanggal: {pendek} ({lengkap}), ubah tanggal" |
| Segmen dan filter | "Hari" · "Minggu"; grup "Tampilan kalender"; "Dokter", "Semua dokter" |
| Tombol menunggu | "{n} menunggu"; `aria-label` "{n} pendaftaran menunggu persetujuan, buka Persetujuan" |
| Header kolom | Hari "Pasien hari ini: {n}"; Minggu "{n} pasien" |
| Kesegaran | "Diperbarui {HH.MM.SS}" · "Belum diperbarui sejak {HH.MM}" · "Data belum dapat dimuat" · "Muat ulang" |
| Label sesi | "{jam}–{jam} · {terisi}/{kapasitas}"; label kiri "{jam mulai} · {terisi}/{kapasitas}" (+ singkatan zona bila zona cabang beda dari sumbu) |
| Pita (`aria-label`, `title`) | "Sesi {jam}–{jam} {zona}, {doctor_name}, {cabang}, {state_label}, terisi {n} dari {m}" + ", sedang berjalan" / ", penuh" / ", berlanjut dari hari sebelumnya" / ", berlanjut ke hari berikutnya" bila berlaku + ", {walk_in.reason}" bila tidak bisa daftar. `{doctor_name}` dipakai apa adanya (sudah berawalan "drg."); singkatan zona dari `zoneAbbreviation(branch_timezone)` (WIB/WITA/WIT) |
| Tombol teks sesi | "+{n} lainnya" · "+{n}" · "{n} pasien" · "{n} pasien · Belum disetujui" · "Daftarkan" (§3.2) |
| Slot | "Daftarkan"; `aria-label` "Daftarkan pasien walk-in di sesi {jam}–{jam}, sisa kuota {n}" |
| Alasan walk-in (server) | "Kuota penuh." · "Sesi sudah ditutup." · "Sesi sudah selesai." · "Anda tidak punya izin mendaftarkan pasien langsung." |
| Kotak | `aria-label` "No. {n}, {nama pasien}, {status_label}, {source_label}"; `title` "{nama} · {status_label}" |
| Kotak menunggu | Badge "Belum disetujui"; label "Pindah jadwal"; `aria-label` "{nama}, menunggu persetujuan, sesi {jam}–{jam}" (+ ", permintaan pindah jadwal"); "Setujui {nama}" · "Tolak {nama}" |
| Blok tidak tersedia | "Tidak tersedia" · "Tidak ada sesi" · "Cuti · {cabang}" + alasan; `aria-label` "Cuti {cabang}: {alasan}" |
| Kosong | "Belum ada dokter yang Anda tangani." · "Tidak ada sesi pada tanggal ini." |
| Galat memuat | "Gagal memuat kalender. Periksa koneksi internet." + "Muat ulang" `[VERIFIKASI]` teks ini tertulis di dokumen desain; baris kesegaran sebaris di kode memakai kalimat di §2.3 |
| Drag: instruksi | "Tekan Spasi untuk mengambil. Panah atas dan bawah mengubah urutan, panah kiri dan kanan memilih sesi lain. Tekan Enter untuk melepas atau Esc untuk membatalkan." |
| Drag: pengumuman | Ambil "Diambil. {nama}, sesi {jam}–{jam}, urutan ke-{p}." · urutan "Urutan ke-{p} di sesi {jam}–{jam}." · sesi lain "Sesi {jam}–{jam}, {doctor_name}, sisa {n}." · terlarang "Tidak bisa dipindah ke sesi {jam}–{jam}: {alasan}" · lepas "Dilepas. Konfirmasi di dialog." · batal "Batal. {nama} kembali ke sesi {jam}–{jam}." |
| Drag: hantu | "Urutan ke-{p}" · "Pindah ke {jam}–{jam} (sisa {n})" · terlarang = `move_target.reason` |
| Dialog Pindahkan | §3.7 |
| Panel daftar sesi | Judul "Pasien sesi {jam}–{jam}" · "Daftarkan pasien" · "Atur urutan" · "Tidak bisa dipindah" · "Naikkan {nama}" / "Turunkan {nama}" · "Seret {nama}" · "Alasan perubahan urutan" · "Kembali" · "Simpan urutan" · "Pindahkan {nama}"; pegangan: instruksi "Tekan Spasi untuk mengambil. Panah atas dan bawah mengubah urutan. Tekan Spasi atau Enter untuk melepas, atau Esc untuk membatalkan." · "Diambil. {nama}, urutan ke-{p}." · "Urutan ke-{p}." · "Batal. {nama} kembali ke urutan semula." · hasil tombol naik/turun "{nama} dipindah ke posisi {p} dari {n}." |
| Panel detail | Judul "Detail Pendaftaran" · "Tutup" · "Isi catatan pemeriksaan" / "Edit catatan pemeriksaan" · "Buka halaman kunjungan" · "Selesai" · rel "Riwayat kunjungan", "Lampiran", "Profil pasien" · "Jadwal lama" · "Setujui" · "Tolak" · "Pindahkan…" |
| Dialog buang isian | "Buang isian yang belum disimpan?" · "Perubahan pada catatan pemeriksaan {nama} tidak akan disimpan." · "Kembali" · "Buang" |
| Wizard | Judul "Catatan Pemeriksaan"; stepper "LANGKAH {n}" + judul §3.11; `aria-label` daftar "Langkah catatan pemeriksaan"; footer "Batal" · "Sebelumnya" · "Lanjut" · "Simpan" |
| Kotak info wizard | `direct` tanpa `request_fields`: "Isian diambil dari catatan yang sudah tersimpan. Perubahan Anda langsung disimpan sesuai delegasi dokter." · `direct` dengan `request_fields`: "Isian diambil dari catatan yang sudah tersimpan. Perubahan pada bagian yang didelegasikan langsung disimpan; bagian lain dikirim ke dokter sebagai permintaan." · `request_change`: "Isian diambil dari catatan yang sudah tersimpan. Perubahan Anda dikirim ke dokter sebagai permintaan dan menunggu persetujuan." · `unavailable`: judul "Catatan belum bisa disimpan", "Catatan pemeriksaan belum dibuat dokter. Minta dokter mengisinya atau memberi delegasi." + "Buka halaman kunjungan" |
| Panel riwayat | "Riwayat Kunjungan" · "Catatan kunjungan ini belum diisi." · "Belum ada kunjungan sebelumnya." · "Gagal memuat riwayat kunjungan." + "Coba lagi" · "Buka kunjungan" |
| Panel walk-in | "Daftarkan pasien" · "Pasien terdaftar" · "Daftarkan pasien lain" · "Selesai"; teks form dan checklist mengikuti [../04-booking/ui.md](../04-booking/ui.md) |
| Toast sukses pindah sesi | "{nama} dipindah ke sesi {jam}–{jam} {zona}, nomor antrean {n}." (dibuat klien; urut ulang memakai toast flash server) · galat setelah 201: "{nama} sudah dipindah. Kalender dimuat ulang." |
| Akses hilang | 404 "Anda tidak lagi punya akses ke pendaftaran ini." · 403 simpan catatan "Anda tidak punya izin menyimpan catatan ini." · aksi status memakai teks 404 |
| Sorot hasil tersembunyi | "+{n} lainnya · Baru"; `aria-live` "{nama} ada di daftar +{n} sesi {jam}–{jam}" |
| Alasan tujuan terlarang (server) | "Anda tidak punya izin memindah jadwal." · "Sesi sudah ditutup." · "Sesi sudah selesai." · "Kuota penuh." |
| Status Terlambat | Ikon `AlarmClock`, tone `danger`; **keadaan kode sekarang, menunggu hasil sesi keterlambatan** |

Istilah "Online" dan "Langsung (petugas)" untuk sumber pendaftaran (`AppointmentSource`) berasal dari server; kotak kalender memakai label pendek di `aria-label` dan panel memakai label lengkap. Tidak ada teks "BREAK TIME", "Payment", atau "Send Reminder".

## 5. Keadaan

| Keadaan | Perilaku |
|---|---|
| Memuat pertama | Tanpa skeleton halaman; isi langsung dari props. Panel detail dan riwayat memakai skeleton `bg-muted` saat memuat JSON |
| Memuat ulang | Mempertahankan isi, fokus, dan posisi gulir. Reload tiap 10 detik (`POLLING_INTERVAL_SLOW_MS`); **dijeda** selama drag, dialog Pindahkan terbuka, dialog Tolak/Batal terbuka, dan rantai simpan wizard/walk-in/urut ulang (`onSavingChange`) |
| Basi | Galat reload ≥2 kali berturut-turut, atau lebih dari 3× interval sejak data terakhir (`STALE_AFTER_FAILURES` = 2, `STALE_AFTER_INTERVALS` = 3 di `use-calendar-reload.ts:9–10`) → baris kesegaran basi (§2.3). Tidak ada `Alert` |
| Kosong: tanpa dokter | "Belum ada dokter yang Anda tangani." |
| Kosong: tanpa sesi | "Tidak ada sesi pada tanggal ini." (kolom tetap tampil dengan blok "Tidak ada sesi") |
| Sesi kosong | Tidak digambar saat diam (§3.1); tampil sebagai pita samar bila tujuan drag yang sah (§3.6) |
| Sorot "Baru" | Kotak hasil walk-in, pindah sesi, atau urut ulang disorot `--brand-pink-soft` + "Baru" dan menerima fokus; sorot hilang sendiri setelah 30 detik (`use-highlighted-appointments.ts:4`) |
| Fokus kotak hasil | Digulir ke area tampak dan difokus; bila tersembunyi di "+N" yang difokus adalah tombol "+N" (§3.2) |
| Drag | Fase dan galat di §3.6 |
| Panel | Memuat, galat, kosong, dan 404/403 di §3.8–§3.13 |
| Tombol nonaktif | "Hari ini" bila sudah di hari ini; "Selesai", "Lampiran", wizard, "Simpan" menurut flag server; alasan dari server ditampilkan di dekat tombol |
| Reduced motion | Semua geser, memudar, gerak stepper, dan animasi kembalinya kotak berdurasi 0 |
| Keterlambatan | Tone, ikon, dan tombol untuk pasien Terlambat mengikuti keadaan kode sekarang; aturan akhirnya menunggu hasil sesi keterlambatan |

## 6. Responsif

Diuji di lebar 390, 768, dan 1440 px. Batas ponsel adalah <768 px (`resources/js/hooks/use-is-phone.ts`); `xl` ≥1280 px untuk toolbar satu baris.

### 6.1 Ringkasan per lebar

| Hal | <768 px (ponsel) | 768–1279 px | ≥1280 px |
|---|---|---|---|
| Toolbar | Dua baris (§6.2) | Dua baris | Satu baris |
| Kolom Hari | Satu dokter per layar, selebar bingkai | `min-w-64`, bingkai bergulir mendatar bila perlu | `min-w-64` |
| Kolom Minggu | 7 kolom `min-w-36` bergulir di dalam bingkai | sama | 7 kolom muat di 1440 px |
| Kotak | `min-h-11` (44 px) | `h-8` (32 px) | `h-8` |
| Panel | Penuh layar, tanpa intip | 540 px, intip 112 px, celah 12 px | sama |
| Rel panel detail | Mendatar | Vertikal | Vertikal |
| Tombol teks "Daftarkan" di sesi berpasien | Tidak ada | Ada (§3.1) | Ada |
| Drag | Tekan-tahan 250 ms; jalur utama "Pindahkan…" di panel | Mouse atau sentuh | Mouse |

### 6.2 Ponsel

- **Hari = satu dokter per layar.** Pemilih dokter tanpa "Semua dokter" (`ui/select` kit dengan kelas `SELECT_TRIGGER` dan `SELECT_ITEM`); kolom disaring di klien ke dokter terpilih, atau dokter pertama bila filter kosong; tanpa perubahan URL otomatis saat ukuran layar berubah (`phone-doctor-select.tsx`). Minggu di ponsel tetap 7 kolom bergulir di dalam bingkai.
- **Toolbar dua baris.** Baris 1: tanggal pendek 16 px "Sel, 1 Des 2026" (Minggu: rentang) + panah + "Hari ini" (`px-2`, `shrink-0`; judul `min-w-0 flex-1` berelipsis dengan `px-1!`; jarak `gap-1`; judul pendek terlebar "Kam, 20 Agu 2026" utuh di 390 px). Baris 2: Hari/Minggu (segmen `px-3`) + pemilih dokter selebar sisa (`flex-1`, pemicu menampilkan nama dokter saja, nama aksesibel tetap "Dokter", elipsis, tanpa `title` di pemicu). Nilai `Select` dipaksa `block! truncate` oleh pembungkus kalender.
- **Baris kecil di bawah toolbar** berisi "N janji temu" (14 px, tanpa kotak ikon), "N menunggu", dan kesegaran; wadah `flex-wrap`, jadi boleh dua baris; pada saat basi baris kesegaran boleh membesar ke 44 px. Tinggi `min-h-5` hanya berlaku untuk satu baris.
- **Target sentuh 44 px:** kotak `min-h-11`; tombol teks "+N" `min-w-11` dan setinggi 44 px; slot "Daftarkan" `h-11`; tombol aksi kotak menunggu 44 px di panel; pegangan drag dan tombol naik/turun 44 px. Pita yang lebih pendek dari 52 px (30 menit = 40 px): satu kontrol setinggi pita dengan area sentuh diperluas ke 44 px lewat `after:absolute after:-inset-y-0.5`.
- **Panel penuh layar** (§3.8); wizard dan semua panel tanpa gulir mendatar.
- **Drag sentuh** tekan-tahan 250 ms (toleransi 5 px). Walk-in lewat slot bila muat, "+N" atau "N pasien" → panel daftar sesi, atau menu "Daftar walk-in".

### 6.3 Aksesibilitas

- **Keyboard:** satu perhentian Tab di kalender (roving tabindex kotak); Enter membuka panel; drag keyboard §3.6; fokus panel §3.8. Aturan tombol: [spec.md](spec.md) §4.9.
- **Pengumuman:** live region jumlah janji temu, pengumuman drag, pengumuman hasil tersembunyi, dan `role="status"` baris kesegaran basi.
- **Kontras:** teks 12 px `--muted-foreground` di putih 7,41; tepi putus-putus `--input` di putih 3,44:1; teks `--foreground` di atas semua `-soft` ≥14; ikon status ≥4,35 di latar `-soft`-nya. Status kotak = ikon berbeda bentuk + titik + teks (teks tidak selalu tampak, §3.4).
- **Target dan hover/fokus:** kotak 32 px dan tombol aksi 28 px di desktop (≥24 px); konten yang muncul saat hover juga muncul saat fokus, tetap tampak selama pointer atau fokus di kotak atau pita, tidak menutupi isi lain, dan selalu ada di DOM.
- **Alternatif tanpa drag:** tombol "Pindahkan…" dan tombol Naikkan/Turunkan; keduanya tersedia di semua lebar.
