# Kalender asisten — antarmuka

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: seperti apa halaman kalender asisten, panel bertumpuk, dialog Pindahkan, dan drag; bagaimana kotak dan pita sesi dimuat di layar; teks apa yang tampil; dan bagaimana tiap keadaan serta lebar layar ditangani. |
| Sumber kebenaran | `resources/js/pages/staff/assistant-dashboard.tsx`, `resources/js/components/assistant-calendar/` (termasuk `panels/`), `resources/js/components/live/freshness-indicator.tsx`, `resources/js/components/booking/walk-in-patient-field.tsx`, `resources/css/app.css`, `resources/js/types/assistant-calendar.ts` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md), [backend.md](backend.md), [data.md](data.md), [tests.md](tests.md), [ui-calendar-grid.md](ui-calendar-grid.md), [ui-panels.md](ui-panels.md), [../../design/02-design-tokens.md](../../design/02-design-tokens.md), [../../design/04-components/README.md](../../design/04-components/README.md), [../../design/05-ux-writing.md](../../design/05-ux-writing.md), [../../design/06-accessibility.md](../../design/06-accessibility.md), [../04-booking/ui.md](../04-booking/ui.md), [../05-queue/ui.md](../05-queue/ui.md) |

Semua nilai ukuran dan warna di bawah memakai skala spasi dan token warna proyek (kelipatan 4 px; tanpa nilai arbitrer). Nilai yang boleh lewat `style` ada di §3.14.

## 1. Halaman

| Hal | Isi |
|---|---|
| Halaman | `staff/assistant-dashboard`, route `staff.dashboard`; hanya untuk pengguna `usesAssistantCalendar()` (aturan pemilihan halaman: [spec.md](spec.md) §4.1) |
| Judul | `h1` "Dashboard" bertanda `sr-only` di semua lebar; sama dengan `<title>` dan breadcrumb |
| Isi | Toolbar, baris kesegaran, bingkai kalender, lalu panel bertumpuk dan dialog Pindahkan yang dirender halaman. Tidak ada banner pengingat, kartu angka, atau daftar "Sesi hari ini" |
| Pengingat pending | Dipenuhi oleh kotak menunggu persetujuan di kalender ([ui-calendar-grid.md](ui-calendar-grid.md) §3.5) dan tombol "N menunggu" di toolbar |
| Rekap per peran | Halaman pertama berbeda per peran dan rekap harian (REPORT-01): [spec.md](spec.md) §4.1; pemetaan lengkap per peran: [../10-reports-audit/spec.md](../10-reports-audit/spec.md) |
| Tautan keluar | "N menunggu" → `staff.approvals.index`; "Pilih tanggal lain" di dialog Pindahkan → route `staff.walk-in.create` dengan `reschedule_appointment_id`; "Buka halaman kunjungan" dan "Profil pasien" di panel detail → halaman kunjungan dan profil pasien; "Daftar walk-in" di menu samping → `staff/walk-in/create` |
| Pemilik panel lain | Form pasien walk-in ([../04-booking/ui.md](../04-booking/ui.md)), dialog Tolak `RejectDialog` (`components/appointments/reject-dialog.tsx`, dipakai apa adanya), aksi antrean ([../05-queue/ui.md](../05-queue/ui.md)) |
| Pembaruan | Halaman memuat ulang propsnya tiap 10 detik; aturannya di §5 |

## 2. Susunan

### 2.1 Susunan halaman

Dari atas, di dalam lembar konten: (1) `h1` `sr-only`; (2) toolbar; (3) baris kesegaran kecil di bawah toolbar; (4) bingkai kalender. Kalender mulai kira-kira 200 px dari atas layar pada 1440×900 `[VERIFIKASI]` (angka perkiraan dari dokumen desain lama, tidak diturunkan dari kode atau diukur).

### 2.2 Toolbar

Satu baris di ≥1280 px (`xl`); dua baris di bawahnya (baris 1: navigasi tanggal; baris 2: tampilan, filter, menunggu, dan di 768–1279 px juga "perlu ditangani"). Di ≥1280 px tombol "perlu ditangani" berada di baris kecil di bawah toolbar, bukan di toolbar. Tidak ada kontrol yang disembunyikan. Urutan DOM sama dengan urutan tampilan.

| Posisi | Elemen | Spesifikasi |
|---|---|---|
| Kiri | "N janji temu" | Kotak ikon 40 px `--primary-soft` + ikon `CalendarDays` `--primary` (pengecualian ikon: kotak berwarna untuk penanda ringkasan), angka `text-2xl` 700 `tabular-nums`, label 14 px `--muted-foreground`. N = `appointment_count`; kotak menunggu persetujuan tidak dihitung. Angka berada di live region `aria-live="polite"` `aria-atomic="true"` dan hanya diumumkan saat berubah karena reload |
| Tengah | "Hari ini", panah ‹ › | `Button` `outline`. Panah ber-`aria-label` "Hari sebelumnya" / "Hari berikutnya" (Minggu: "Pekan sebelumnya" / "Pekan berikutnya"); 44 px di ponsel, 40 px di ≥768 px. "Hari ini" nonaktif bila `date` sama dengan `calendar.today` |
| Tengah | Tanggal sebagai judul | Teks 20 px/600 `--foreground` ("Selasa, 1 Desember 2026"; Minggu: rentang "30 Nov – 6 Des 2026", zona sumbu) yang sekaligus pemicu pemilih tanggal: `Button` `ghost` + ikon `ChevronDown` 16 px membuka popover kalender yang sama dengan `DatePickerFilter` (wajib terisi, tanpa pilihan cepat "Hari ini/Besok"). `aria-label` "Tanggal: {tanggal lengkap}, ubah tanggal". Memilih tanggal = kunjungan Inertia dengan parameter `date` |
| Kanan | Hari / Minggu | `ToggleGroup` segmented, peran `radiogroup`, `aria-label` grup "Tampilan kalender" |
| Kanan | Dokter | `DataTableFilterSelect` (pilihan "Semua dokter"; di Minggu memilihnya kembali ke dokter pertama dan pemicu menampilkan nama dokter terpilih). Di ponsel dipakai `ui/select` kit tanpa "Semua dokter" (§6.2) |
| Kanan | "N menunggu" | `Button` `outline` `sm` (32 px di ≥768 px, 44 px di ponsel) berisi titik 8 px `--warning-solid` (`aria-hidden`) + "{N} menunggu" `tabular-nums`; tautan ke `staff.approvals.index`; `aria-label` "{N} pendaftaran menunggu persetujuan, buka Persetujuan". N = `pendingApprovalsReminderCount`; **disembunyikan bila 0**. Menjadi jalan pintas untuk pending di tanggal atau dokter yang tidak tampil |
| Kanan (768–1279 px) / baris kecil (≥1280 px dan ponsel) | "N perlu ditangani" (PK-26, D-529, D-694) | Komponen sama dengan "N menunggu" (`ToolbarAttentionButton` berpola `ToolbarPendingButton`): `Button` `outline` `sm` (bukan tautan: membuka panel "Perlu ditangani", §2.11), 32 px di ≥768 px dan 44 px di ponsel, titik 8 px `--warning-solid` (`aria-hidden`) + "{N} perlu ditangani" `tabular-nums`; `aria-label` "{N} hal perlu ditangani, buka daftar"; data-test `calendar-attention-button`. N = `needsAttention.sessions.total` ditambah `needsAttention.appointments.total` (semua baris dua jenis, bukan hanya yang tampil di panel); **disembunyikan bila 0 atau tanpa prop**. Satu tombol di DOM; letaknya mengikuti lebar lewat `useIsXl` (≥1280 px, pola `useIsPhone`). **768–1279 px:** di kontrol kanan tepat setelah "N menunggu". **≥1280 px:** di baris kecil di bawah toolbar, rata kanan sebelum "Diperbarui …", tanpa menambah tinggi baris itu (`xl:-mt-1 xl:-mb-2`: tombol 32 px dalam baris `min-h-5`; jarak ke kontrol toolbar 4 px dan ke grid 8 px, area kliknya tidak menindih toolbar maupun grid), sehingga toolbar tetap satu baris dan grid tidak bergeser. **Ponsel:** lihat §6.2 |

Tidak ada tombol "Filters", ikon aktivitas, ikon gear, atau pencarian global.

### 2.3 Baris kesegaran

Satu baris di bawah toolbar, rata kanan, teks 12 px `--muted-foreground`, tinggi `min-h-5`. Dirender `FreshnessIndicator` varian `inline` (hanya kalender yang memakai varian ini):

| Keadaan | Tampilan |
|---|---|
| Segar | Titik 6 px `--success-solid` + "Diperbarui {HH.MM.SS}" (zona sumbu) |
| Basi | Ikon `AlertTriangle` 16 px `--warning-foreground` + "Belum diperbarui sejak {HH.MM}" + `Button` `link` `sm` "Muat ulang"; tanpa `Alert`, tanpa mengubah tinggi baris di ≥768 px. Teks "Data belum dapat dimuat" bila belum pernah berhasil |
| Basi di ponsel | Tautan "Muat ulang" setinggi 44 px (`min-h-11 md:min-h-0`), sehingga baris boleh membesar ke 44 px |

Galat sebaris memuat tautan "Muat ulang" (`resources/js/components/live/freshness-indicator.tsx`, komponen `InlineStale`, baris 110–146). Teks "Gagal memuat kalender. Periksa koneksi internet." tidak ada di kode.

### 2.4 Bingkai kalender dan header kolom

- **Bingkai:** `Card` tanpa padding (`rounded-2xl`, border `--border`, `overflow-x-auto`); satu-satunya kontainer gulir mendatar; hanya kolom sumbu jam yang menempel di kiri; header tidak menempel vertikal; tinggi mengikuti isi. Isi interaktif berjarak ≥4 px dari tepi bingkai.
- **Header kolom Hari:** avatar gradien (`doctor_id % 5`), nama dokter 14 px/600 (nama lengkap di `title`), "Pasien hari ini: N".
- **Header kolom Minggu:** nama hari + tanggal, "N pasien"; kolom hari ini berlatar `--brand-pink-soft`.
- **Pembatas:** kolom 1 px `--border`; garis jam penuh 1 px `--border`; tanpa garis setengah jam. Header kolom ponsel `px-4`.
- **Lebar kolom:** Hari `min-w-64` (256 px; ponsel `min-w-0`, selebar bingkai); Minggu `min-w-36` (144 px; sumbu 56 + 7 × 144 = 1064 px muat di bingkai ±1102 px pada 1440). Di bawah 1440 px bingkai Minggu bergulir mendatar di dalam bingkai; halaman tidak bergulir mendatar. Konstanta: `columnWidthClass` di `resources/js/components/assistant-calendar/calendar-grid-fit.ts`.
- `[VERIFIKASI]` "Pasien hari ini: N" tampil di header Hari untuk tanggal mana pun yang sedang dibuka (teks tidak mengikuti tanggal); arti N di tanggal selain hari ini belum dikonfirmasi (`dayHeaderPatients`, `calendar-text.ts:70`); hal terbuka di [spec.md](spec.md) §8.

### 2.5 Sumbu jam

- Skala **80 px per jam**, satu-satunya skala (`--calendar-hour-height` = `--spacing(20)` di `resources/css/app.css:250`; padanan JS `CALENDAR_HOUR_PX` = 80 di `resources/js/components/assistant-calendar/calendar-geometry.ts:31`). Satu skala untuk pita, garis jam, dan garis waktu. Kira-kira 8 jam terlihat pada 1440×900.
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
- **Overlay:** satu `--overlay` polos di belakang seluruh tumpukan (dipasang panel pertama); panel di bawahnya tidak diredupkan tambahan dan tidak mengecil. Panel kedua ke atas memasang lapisan bening (tanpa warna, tanpa gerak, `pointer-events: none`) agar isinya bisa digulir (D-1033).
- **Urutan tumpukan (bawah → atas):** panel daftar pasien sesi selalu paling bawah bila ada; detail di atasnya (atau paling bawah bila dibuka dari kotak); lalu wizard atau riwayat. Walk-in berdiri sendiri (dari slot "Daftarkan") atau tepat di atas panel daftar sesi (tombol "Daftarkan pasien"). Halaman membuka panel satu per satu lewat klik.
- Perilaku geser, intip, tutup, dan fokus: §3.8.

### 2.9 Susunan panel detail

Dari atas ke bawah (rel ikon di kiri di ≥768 px, mendatar di atas isi di ponsel):

| Bagian | Isi |
|---|---|
| Rel ikon | Tiga tombol bulat `outline` ikon 44 px: `History` "Riwayat kunjungan" → panel riwayat; `Paperclip` "Lampiran" → wizard di langkah 3 (nonaktif bila wizard belum aktif, alasan di tooltip); `UserRound` "Profil pasien" → `patient_url` (hanya dirender bila `patient_url` bukan null). Semua ber-`aria-label` dan tooltip. Ponsel: rel mendatar (`flex-row`, garis bawah); ≥768 px vertikal (garis kanan) |
| Header | "No. Referensi" 12 px + `reference_number` 16 px/600 + chip sumber dengan `source_label` lengkap ("Online" / "Langsung (petugas)"); kanan: tombol "×" |
| Kartu pasien | `Avatar` inisial 40 px; nama pasien 16 px/600 + No. RM; kanan: dropdown Status (`ui/dropdown-menu`; pemicu = badge status + chevron) berisi hanya aksi yang diizinkan server ([ui-panels.md](ui-panels.md) §3.10); tanpa aksi: hanya badge |
| Baris info | Satu kolom di ponsel; dua kolom mulai `sm`: Sesi dan No. antrean berdampingan, "Dokter & cabang" selebar dua kolom. Kotak ikon netral 40 px. Pending: No. antrean "—" |
| Alasan | `Alert` `info`/`danger`: `rejection_reason` atau `cancellation_reason` bila ada |
| Ringkasan simpan | `Alert` `info` "Tersimpan: {bagian}. Menunggu persetujuan dokter: {bagian}." (bagian kosong dihilangkan); hilang saat panel ditutup |
| Informasi umum | Grid dua kolom label 12 px + nilai: nama lengkap, No. RM, cabang, dokter, sumber, status. Tanpa NIK, nomor HP, e-mail, alamat, tanggal lahir |
| Kaki panel | (1) Dua tombol `outline` putus-putus (`border-dashed`, `min-h-11`, `h-auto`, teks boleh membungkus): catatan pemeriksaan dan "Buka halaman kunjungan" (nonaktif bila `visit_url` null); satu kolom di ponsel, dua kolom sama lebar mulai `sm`. (2) Tombol "Selesai" penuh lebar 44 px. (3) Keterangan di bawahnya. "Pindahkan…" berada di baris tombol putus-putus atau baris sendiri di atas "Selesai" |

### 2.10 Susunan panel wizard

Dari atas: (1) header "Catatan Pemeriksaan" (`text-section` 20 px/600) + tombol `>` `ghost` ber-`aria-label` "Tutup panel" + garis pemisah; (2) stepper; (3) kotak info; (4) isi langkah — satu-satunya area yang bergulir (`overflow-y-auto`, `tabindex="0"` bila isi melebihi tinggi, `aria-label` "Isi langkah {n}"); (5) footer menempel di bawah dengan garis pemisah. Header, stepper, kotak info, dan footer tidak ikut bergulir.

### 2.11 Kartu "perlu ditangani"

Kartu pengingat "perlu ditangani" tampil di kalender asisten bagi pemegang `schedules.manage` dalam lingkup praktiknya ([spec.md](spec.md) §4.14 butir 4). Kedua jenis isi serta aksi pada kartu mengikuti [tampilan dashboard petugas](../04-booking/ui.md#2-susunan). Kedua jenis sudah ada: sesi berpasien (PK-26, D-529, D-694) dan pasien tersisa setelah sesi lewat (PK-38, D-698), keduanya bagian di panel yang sama.

- **Tempat:** tombol "{N} perlu ditangani" ([§2.2](#22-toolbar)) yang membuka panel bertumpuk "Perlu ditangani" ([ui-panels.md](ui-panels.md) §3.14), bukan banner di atas grid. Letaknya menurut lebar: 768–1279 px di kontrol kanan toolbar di sebelah "N menunggu"; ≥1280 px di baris kecil di bawah toolbar sebaris dengan "Diperbarui …"; ponsel di baris kecil ([§6.2](#62-ponsel)).
- **Isi:** daftar yang sama dengan kartu dashboard ([../04-booking/ui.md](../04-booking/ui.md#27-dashboard-petugas-staffdashboard) butir 1a dan 1b; komponen bersama `components/dashboard/needs-attention-session-list.tsx` dan `needs-attention-appointment-list.tsx`), baris di panel berlatar netral `bg-muted`. Tombol baris "Buka tanggal" menuju kalender pada tanggal sesi dan dokter itu (kunjungan Inertia, tampilan Hari/Minggu sekarang dipertahankan) lalu menutup panel. Bagian pasien tersisa: "Pindah jadwal" berupa tautan outline ke halaman ubah jadwal petugas (hanya bila `can_reschedule`) dan "Tandai Tidak Hadir" membuka dialog konfirmasi tanpa menutup panel; selama dialog terbuka polling kalender dijeda (`onSavingChange`), dan setelah sukses fokus kembali ke pemicu atau ke badan panel bila barisnya hilang. Dua aksi ditumpuk di bawah baris meta pada panel. Tanpa baris di kedua jenis: kalimat "Tidak ada lagi yang perlu ditangani." dan tombol toolbar ikut hilang.
- **Data:** `needsAttention` ikut `only` reload periodik (`RELOAD_ONLY` di `use-calendar-reload.ts`), sehingga panel yang terbuka memakai props terbaru tanpa endpoint.
- Kartu tidak menggeser pita sesi dan tidak menambah gulir mendatar di 390, 768, 1440 px. Pengecualian ponsel yang sudah ada: tombol 44 px di baris kecil menambah tinggi baris "N janji temu" ([§6.2](#62-ponsel)); ini berlaku untuk "N menunggu" dan "N perlu ditangani" sama, dan bila keduanya tampil tingginya sama dengan bila hanya "N menunggu" yang tampil. Terukur di Browser (`getBoundingClientRect().top` grid): di 768 dan ≥1280 px (1280 dan 1440 px, bilah samping terbuka atau terlipat, termasuk data basi) keempat keadaan (tanpa tombol, hanya menunggu, hanya perlu ditangani, keduanya) bernilai sama; di 390 px bernilai sama untuk hanya menunggu, hanya perlu ditangani, dan keduanya.

## 3. Komponen domain

Komponen domain dipecah menjadi tiga berkas bertautan. Nomor bagian dipertahankan.

- 3.1 Pita sesi → [ui-calendar-grid.md](ui-calendar-grid.md)
- 3.2 Tombol teks sesi → [ui-calendar-grid.md](ui-calendar-grid.md)
- 3.3 Slot "Daftarkan" dan teks alasan walk-in → [ui-calendar-grid.md](ui-calendar-grid.md)
- 3.4 Kotak janji temu → [ui-calendar-grid.md](ui-calendar-grid.md)
- 3.5 Kotak menunggu persetujuan → [ui-calendar-grid.md](ui-calendar-grid.md)
- 3.6 Drag kotak janji temu → [ui-calendar-grid.md](ui-calendar-grid.md)
- 3.7 Dialog Pindahkan → [ui-calendar-grid.md](ui-calendar-grid.md)
- 3.8 Panel bertumpuk: geser, intip, dan fokus → di bawah, tetap di berkas ini
- 3.9 Panel daftar pasien sesi → [ui-panels.md](ui-panels.md)
- 3.10 Panel detail pendaftaran → [ui-panels.md](ui-panels.md)
- 3.11 Wizard catatan pemeriksaan → [ui-panels.md](ui-panels.md)
- 3.12 Panel riwayat kunjungan → [ui-panels.md](ui-panels.md)
- 3.13 Panel walk-in → [ui-panels.md](ui-panels.md)
- 3.14 Gaya, token, dan pengecualian → di bawah, tetap di berkas ini

### 3.8 Panel bertumpuk: geser, intip, dan fokus

Dibangun dari `@radix-ui/react-dialog`, satu `Dialog` per panel (bukan `ui/sheet`, karena overlay Sheet tidak memuat panel kedua yang tetap terlihat). Komponen: `panels/calendar-panels.tsx` (`CalendarPanels`), `panels/panel-layer.tsx`, `panels/use-panel-stack.ts`.

- **Panel pertama** masuk dari kanan (geser ke kiri) selama `--motion-panel-duration` (300 ms) dengan `--motion-panel-ease` (`cubic-bezier(0.22, 1, 0.36, 1)`); overlay memudar masuk sedikit lebih dulu.
- **Panel kedua dan ketiga** muncul di sisi kiri panel di bawahnya (mulai transparan), lalu bergeser ke kanan sambil makin jelas ke posisi teratas. Panel di bawahnya terdorong ke kanan hingga hanya tepi kirinya terlihat selebar **112 px** (`w-28`; rel ikon dan sedikit isi); sisanya keluar layar. Antara tepi kanan panel teratas dan tepi kiri bagian intip ada **celah 12 px** (`--spacing(3)`), bayangan `--shadow-float` dan radius 16 px tetap, sehingga panel bawah terbaca sebagai kartu terpisah. Hanya satu panel lama terlihat; panel yang lebih dalam keluar layar sepenuhnya (kelas geser di `panel-layer.tsx:45–50`).
- **Penutupan** panel teratas: bergeser ke kiri sambil memudar; panel di bawahnya meluncur kembali ke posisi penuh; durasi dan kurva sama.
- Panel lama tetap terpasang (state wizard tidak hilang saat riwayat dibuka di atasnya) tetapi `inert` + `aria-hidden`; bagian intip tidak interaktif; kembali hanya lewat `>`, Esc, atau tombol di panel.
- **Ponsel (<768 px):** tanpa intip; tiap panel penuh layar; panel baru masuk dari kanan dan menutupi panel di bawahnya (tetap terpasang tetapi `inert`); tutup = geser balik; satu panel terlihat.
- **Reduced motion:** `prefers-reduced-motion: reduce` mematikan semua geser dan memudar (kelas `motion-reduce:transition-none motion-reduce:animate-none` di komponen); panel langsung muncul atau hilang di posisi akhir; urutan DOM, fokus, dan intip tidak berubah.
- **Tombol tutup:** panel bertumpuk (wizard, riwayat, walk-in) memakai `>` (`ChevronRight`, `aria-label` "Tutup panel") yang menutup hanya panel teratas; panel pertama (detail) memakai "×" (`aria-label` "Tutup") yang menutup seluruh tumpukan dan overlay.
- **Esc** menutup hanya panel teratas (lapisan teratas Radix). Esc di wizard dengan isian berubah memicu dialog konfirmasi yang sama dengan "Batal"; Esc berikutnya menutup dialog dulu. Klik overlay menutup seluruh tumpukan hanya bila tidak ada isian wizard berubah; bila ada, dialog konfirmasi.
- **Fokus:** saat panel terbuka, fokus pindah ke judul panel (`h2`, `tabIndex=-1`), bukan kontrol pertama; fokus terkurung di panel teratas. Saat ditutup, fokus kembali ke pemicunya: detail → kotak yang dibuka; wizard → tombol "Isi catatan pemeriksaan" (tombol pembuka diteruskan dari klik lewat `event.currentTarget` dan disimpan per lapisan; cadangan: elemen fokus saat dibuka, lalu judul panel teratas); riwayat → tombol "Lihat riwayat kunjungan" atau ikon rel; walk-in → slot yang diklik. Fokus dikembalikan **hanya bila fokus hilang** (`document.activeElement` null atau `body`, elemennya terlepas dari DOM, atau masih di dalam panel yang ditutup); perpindahan fokus yang disengaja aplikasi ke elemen terhubung di luar panel tidak ditimpa. **Walk-in sukses:** `onChanged(id)` mengisi `pendingFocusId`; begitu kotak pendaftaran baru muncul di grid ia digulir ke area tampak (`scrollIntoView({ block: 'nearest' })`) dan menerima fokus; bila panel masih terbuka, kotak itu menjadi pemicu fokus-kembali. Reload tidak memindah fokus panel.
- **Gulir:** badan panel teratas dan daftar pilihan yang dibukanya bergulir dengan roda dan sentuhan; halaman di belakang diam selama ada panel terbuka. Kunci gulir Radix menempel pada overlay dan hanya mengecualikan panel pemiliknya, sehingga tiap panel di atas panel pertama memasang overlay sendiri yang bening (`panel-layer.tsx`, D-1033).
- `Select` di dalam panel memakai portal bawaan `ui/select` dan tidak menutupi footer wizard.
- **Simpan dan galat akses:** selama rantai simpan panel memanggil `onSavingChange(true/false)` (reload dijeda); respons 403/404 di tengah jalan menutup seluruh tumpukan dan menampilkan toast `error`; 422 ditangani di tempat.
- **Atribut:** tiap panel `role="dialog"` `aria-labelledby` judul; tumpukan `data-test="calendar-panels"`; panel `data-test="calendar-panel-{detail|wizard|history|walk-in}"`.

### 3.14 Gaya, token, dan pengecualian

| Hal | Isi |
|---|---|
| Token gerak | `--motion-panel-duration` 300 ms, `--motion-panel-ease`, `--motion-step-duration` 150 ms, `--motion-stepper-duration` 200 ms, `--motion-stepper-fill` (= `--motion-panel-duration`), `--motion-drop-duration` (= `--motion-stepper-duration`); definisi di [../../design/02-design-tokens-ukuran.md](../../design/02-design-tokens-ukuran.md) §7.5 Gerak panel bertumpuk dan stepper kalender |
| Token warna | `--now-line`, `--unavailable-pattern`, `-soft`/`-solid`/`-foreground` per tone, `--primary-soft`, `--brand-pink-soft`, `--overlay`, `--shadow-float` |
| Nilai lewat `style` | Hanya `--slot-top` dan `--slot-height` (posisi pita, blok Tidak tersedia/Cuti, garis waktu; `slotStyle` dan `axisStyle` di `calendar-geometry.ts`) dan `transform`/`transition` dari `@dnd-kit` |
| `setInterval` | Dua pemakaian di kalender, keduanya pengecualian dari `usePolling`: reload parsial berkala (`use-calendar-reload.ts:69`; [spec.md](spec.md) §4.13 butir 1) dan jam lokal per menit (`use-now-time.ts:18`; [spec.md](spec.md) §4.13 butir 4) |
| Ikon | Lucide; kotak ikon berwarna hanya di ringkasan "N janji temu"; ikon di kotak tanpa kotak |
| `opacity` | Larangan `opacity` pada teks atau kotak berteks yang tampak redup; hanya unsur hover/fokus ([ui-calendar-grid.md](ui-calendar-grid.md) §3.3) yang boleh `opacity-0` → `opacity-100` |
| Modul Wayfinder | Panel mengimpor fungsi route dari `@/routes/...` (mis. `show` dan `visitHistory` dari `@/routes/staff/calendar/appointments`); modul dihasilkan dan tidak masuk git. Daftar impor: [backend.md](backend.md) §8 Path kode |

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
| Pita (`aria-label`, `title`) | "Sesi {jam}–{jam} {zona}, {doctor_name}, {cabang}, {state_label}, terisi {n} dari {m}" + ", sedang berjalan" / ", jadwal mundur sekitar {N} menit" / ", melewati jam praktik, {N} pasien belum dilayani" / ", penuh" / ", berlanjut dari hari sebelumnya" / ", berlanjut ke hari berikutnya" bila berlaku + ", {walk_in.reason}" bila tidak bisa daftar. `{doctor_name}` dipakai apa adanya (sudah berawalan "drg."); singkatan zona dari `zoneAbbreviation(branch_timezone)` (WIB/WITA/WIT) |
| Tombol teks sesi | "+{n} lainnya" · "+{n}" · "{n} pasien" · "{n} pasien · Belum disetujui" · "Daftarkan" ([ui-calendar-grid.md](ui-calendar-grid.md) §3.2) |
| Slot | "Daftarkan"; `aria-label` "Daftarkan pasien walk-in di sesi {jam}–{jam}, sisa kuota {n}" |
| Alasan walk-in (server) | "Kuota penuh." · "Sesi sudah ditutup." · "Sesi sudah selesai." · "Anda tidak punya izin mendaftarkan pasien langsung." |
| Kotak | `aria-label` "No. {n}, {nama pasien}, {status_label}, {source_label}" dan `title` "{nama} · {status_label}", keduanya + ", Baru" selama disorot ([ui-calendar-grid.md §3.4](ui-calendar-grid.md#34-kotak-janji-temu)) |
| Kotak menunggu | Badge "Belum disetujui"; label "Pindah jadwal"; `aria-label` "{nama}, menunggu persetujuan, sesi {jam}–{jam}" (+ ", permintaan pindah jadwal"); "Setujui {nama}" · "Tolak {nama}" |
| Blok tidak tersedia | "Tidak tersedia" · "Tidak ada sesi" · "Cuti · {cabang}" + alasan; `aria-label` "Cuti {cabang}: {alasan}" |
| Kosong | "Belum ada dokter yang Anda tangani." · "Tidak ada sesi pada tanggal ini." |
| Drag: instruksi | "Tekan Spasi untuk mengambil. Panah atas dan bawah mengubah urutan, panah kiri dan kanan memilih sesi lain. Tekan Enter untuk melepas atau Esc untuk membatalkan." |
| Drag: pengumuman | Ambil "Diambil. {nama}, sesi {jam}–{jam}, urutan ke-{p}." · urutan "Urutan ke-{p} di sesi {jam}–{jam}." · sesi lain "Sesi {jam}–{jam}, {doctor_name}, sisa {n}." · terlarang "Tidak bisa dipindah ke sesi {jam}–{jam}: {alasan}" · lepas "Dilepas. Konfirmasi di dialog." · batal "Batal. {nama} kembali ke sesi {jam}–{jam}." |
| Drag: hantu | "Urutan ke-{p}" · "Pindah ke {jam}–{jam} (sisa {n})" · terlarang = `move_target.reason` |
| Dialog Pindahkan | [ui-calendar-grid.md](ui-calendar-grid.md) §3.7 |
| Panel daftar sesi | Judul "Pasien sesi {jam}–{jam}" · "Daftarkan pasien" · "Atur urutan" · "Tidak bisa dipindah" · "Naikkan {nama}" / "Turunkan {nama}" · "Seret {nama}" · "Alasan perubahan urutan" · "Kembali" · "Simpan urutan" · "Pindahkan {nama}"; pegangan: instruksi "Tekan Spasi untuk mengambil. Panah atas dan bawah mengubah urutan. Tekan Spasi atau Enter untuk melepas, atau Esc untuk membatalkan." · "Diambil. {nama}, urutan ke-{p}." · "Urutan ke-{p}." · "Batal. {nama} kembali ke urutan semula." · hasil tombol naik/turun "{nama} dipindah ke posisi {p} dari {n}." |
| Panel detail | Judul "Detail Pendaftaran" · "Tutup" · "Isi catatan pemeriksaan" / "Edit catatan pemeriksaan" · "Buka halaman kunjungan" · "Selesai" · rel "Riwayat kunjungan", "Lampiran", "Profil pasien" · "Jadwal lama" · "Setujui" · "Tolak" · "Pindahkan…" |
| Dialog buang isian | "Buang isian yang belum disimpan?" · "Perubahan pada catatan pemeriksaan {nama} tidak akan disimpan." · "Kembali" · "Buang" |
| Wizard: simpan ditolak atau belum pasti | Teks tolakan dari server ([../../design/05-ux-writing-galat.md](../../design/05-ux-writing-galat.md) §10) · "Belum pasti tersimpan. Salin isian Anda bila masih diperlukan, lalu muat ulang untuk memeriksanya." · "Muat ulang" |
| Wizard | Judul "Catatan Pemeriksaan"; stepper "LANGKAH {n}" + judul [ui-panels.md](ui-panels.md) §3.11; `aria-label` daftar "Langkah catatan pemeriksaan"; footer "Batal" · "Sebelumnya" · "Lanjut" · "Simpan" |
| Kotak info wizard | `direct` tanpa `request_fields`: "Isian diambil dari catatan yang sudah tersimpan. Perubahan Anda langsung disimpan sesuai delegasi dokter." · `direct` dengan `request_fields`: "Isian diambil dari catatan yang sudah tersimpan. Perubahan pada bagian yang didelegasikan langsung disimpan; bagian lain dikirim ke dokter sebagai permintaan." · `request_change`: "Isian diambil dari catatan yang sudah tersimpan. Perubahan Anda dikirim ke dokter sebagai permintaan dan menunggu persetujuan." · `unavailable`: judul "Catatan belum bisa disimpan", "Catatan pemeriksaan belum dibuat dokter. Minta dokter mengisinya atau memberi delegasi." + "Buka halaman kunjungan" |
| Panel riwayat | "Riwayat Kunjungan" · "Catatan kunjungan ini belum diisi." · "Belum ada kunjungan sebelumnya." · "Gagal memuat riwayat kunjungan." + "Coba lagi" · "Buka kunjungan" |
| Panel walk-in | "Daftarkan pasien" · "Pasien terdaftar" · "Daftarkan pasien lain" · "Selesai"; teks form dan checklist mengikuti [../04-booking/ui.md](../04-booking/ui.md) |
| Toast sukses pindah sesi | "{nama} dipindah ke sesi {jam}–{jam} {zona}, nomor antrean {n}." (dibuat klien; urut ulang memakai toast flash server) · galat setelah 201: "{nama} sudah dipindah. Kalender dimuat ulang." |
| Akses hilang | 404 "Anda tidak lagi punya akses ke pendaftaran ini." · 403 simpan catatan "Anda tidak punya izin menyimpan catatan ini." · aksi status memakai teks 404 |
| Sorot hasil tersembunyi | "+{n} lainnya · Baru"; `aria-live` "{nama} ada di daftar +{n} sesi {jam}–{jam}" |
| Alasan tujuan terlarang (server) | "Anda tidak punya izin memindah jadwal." · "Sesi sudah ditutup." · "Sesi sudah selesai." · "Kuota penuh." |
| Status Terlambat | Ikon `AlarmClock`, tone `danger`; tetap seperti kode sekarang |
| Penanda jadwal mundur | Pita: "Mundur {N} menit", "{N} menit", atau ikon saja (bentuk menurut lebar, [ui-calendar-grid.md](ui-calendar-grid.md) §3.1); `aria-label` dan `title` pita memuat ", jadwal mundur sekitar {N} menit". Panel detail: "Jadwal mundur sekitar {N} menit". Teks pita di `calendar-text.ts`, teks panel di `panels/panel-text.ts` (D-717) |
| "Melewati jam praktik, N pasien belum dilayani" | Pita: kalimat penuh, "{N} belum dilayani", "{N}", atau ikon saja (bentuk menurut lebar, [ui-calendar-grid.md](ui-calendar-grid.md) §3.1); `aria-label` dan `title` pita memuat ", melewati jam praktik, {N} pasien belum dilayani". Panel detail: "Melewati jam praktik, {N} pasien belum dilayani". Kalimat penuh satu sumber dengan Antrean (`pastPracticeHoursText` di `resources/js/components/sessions/session-options.ts`); bentuk pita di `calendar-text.ts` (`pastHoursMarkText`) |
| Kartu "perlu ditangani" (PK-26, D-694, PK-38, D-698) | Tombol "{N} perlu ditangani" (N = jumlah dua jenis; `aria-label` "{N} hal perlu ditangani, buka daftar"); judul panel "Perlu ditangani" tanpa subjudul; subjudul bagian "Sesi berpasien terdampak perubahan jadwal" dan "Pasien yang tersisa setelah sesi lewat"; baris pasien tersisa "{nama} · No. {n} · {status}" lalu "{tanggal lengkap} · {jam–jam zona} · {dokter} · {cabang}", tombol "Pindah jadwal" dan "Tandai Tidak Hadir";  baris "{tanggal lengkap} · {jam–jam zona} · {dokter} · {cabang} · {n} pendaftaran · {alasan}"; tombol baris "Buka tanggal"; sisa "{n} lainnya tampil setelah baris di atas ditangani."; kosong "Tidak ada lagi yang perlu ditangani." Teks komponen di `components/dashboard/needs-attention-text.ts`, toolbar di `calendar-text.ts`, judul panel di `panels/panel-text.ts` |

Istilah "Online" dan "Langsung (petugas)" untuk sumber pendaftaran (`AppointmentSource`) berasal dari server; kotak kalender memakai label pendek di `aria-label` dan panel memakai label lengkap. Tidak ada teks "BREAK TIME", "Payment", atau "Send Reminder".

## 5. Keadaan

| Keadaan | Perilaku |
|---|---|
| Memuat pertama | Tanpa skeleton halaman; isi langsung dari props. Panel detail dan riwayat memakai skeleton `bg-muted` saat memuat JSON |
| Memuat ulang | Mempertahankan isi, fokus, dan posisi gulir. Reload tiap 10 detik (`POLLING_INTERVAL_SLOW_MS`); **dijeda** selama drag, dialog Pindahkan terbuka, dialog Tolak/Batal terbuka, dan rantai simpan wizard/walk-in/urut ulang (`onSavingChange`) |
| Basi | Galat reload ≥2 kali berturut-turut, atau lebih dari 3× interval sejak data terakhir (`STALE_AFTER_FAILURES` = 2, `STALE_AFTER_INTERVALS` = 3 di `use-calendar-reload.ts:13–14`) → baris kesegaran basi (§2.3). Tidak ada `Alert` |
| Kosong: tanpa dokter | "Belum ada dokter yang Anda tangani." |
| Kosong: tanpa sesi | "Tidak ada sesi pada tanggal ini." (kolom tetap tampil dengan blok "Tidak ada sesi") |
| Sesi kosong | Tidak digambar saat diam ([ui-calendar-grid.md](ui-calendar-grid.md) §3.1); tampil sebagai pita samar bila tujuan drag yang sah ([ui-calendar-grid.md](ui-calendar-grid.md) §3.6) |
| Sorot "Baru" | [ui-calendar-grid.md §3.4 Kotak janji temu](ui-calendar-grid.md#34-kotak-janji-temu) |
| Fokus kotak hasil | Digulir ke area tampak dan difokus; bila tersembunyi di "+N" yang difokus adalah tombol "+N" ([ui-calendar-grid.md](ui-calendar-grid.md) §3.2) |
| Drag | Fase dan galat di [ui-calendar-grid.md](ui-calendar-grid.md) §3.6 |
| Panel | Memuat, galat, kosong, dan 404/403 di §3.8 dan [ui-panels.md](ui-panels.md) §3.9–§3.13 |
| Tombol nonaktif | "Hari ini" bila sudah di hari ini; "Selesai", "Lampiran", wizard, "Simpan" menurut flag server; alasan dari server ditampilkan di dekat tombol |
| Reduced motion | Semua geser, memudar, gerak stepper, dan animasi kembalinya kotak berdurasi 0 |
| Keterlambatan | Tone dan ikon Terlambat mengikuti kode sekarang, dan aksi pasien Terlambat mengikuti [spec.md §4.7](spec.md#47-aksi-dari-kalender) (sudah di kode). Penanda jadwal mundur sudah ada pada pita sesi ([ui-calendar-grid.md](ui-calendar-grid.md) §3.1) dan panel detail ([ui-panels.md](ui-panels.md) §3.10), tanpa live region dan tanpa polling baru (PK-30, D-717); penanda "Melewati jam praktik" juga ada di tempat yang sama dengan aturan yang sama (PK-37). Kartu "perlu ditangani" dijelaskan di §2.11 |

## 6. Responsif

Diuji di lebar 390, 768, dan 1440 px. Batas ponsel adalah <768 px (`resources/js/hooks/use-is-phone.ts`); `xl` ≥1280 px untuk toolbar satu baris.

### 6.1 Ringkasan per lebar

| Hal | <768 px (ponsel) | 768–1279 px | ≥1280 px |
|---|---|---|---|
| Toolbar | Dua baris (§6.2) | Dua baris | Satu baris |
| Tombol "perlu ditangani" | Baris kecil, sebaris dengan "N menunggu" bila keduanya tampil (§6.2) | Kontrol kanan toolbar, setelah "N menunggu" | Baris kecil di bawah toolbar, sebaris dengan "Diperbarui …" |
| Kolom Hari | Satu dokter per layar, selebar bingkai | `min-w-64`, bingkai bergulir mendatar bila perlu | `min-w-64` |
| Kolom Minggu | 7 kolom `min-w-36` bergulir di dalam bingkai | sama | 7 kolom muat di 1440 px |
| Kotak | `min-h-11` (44 px) | `h-8` (32 px) | `h-8` |
| Panel | Penuh layar, tanpa intip | 540 px, intip 112 px, celah 12 px | sama |
| Rel panel detail | Mendatar | Vertikal | Vertikal |
| Tombol teks "Daftarkan" di sesi berpasien | Tidak ada | Ada ([ui-calendar-grid.md](ui-calendar-grid.md) §3.1) | Ada |
| Drag | Tekan-tahan 250 ms; jalur utama "Pindahkan…" di panel | Mouse atau sentuh | Mouse |

### 6.2 Ponsel

- **Hari = satu dokter per layar.** Pemilih dokter tanpa "Semua dokter" (`ui/select` kit dengan kelas `SELECT_TRIGGER` dan `SELECT_ITEM`); kolom disaring di klien ke dokter terpilih, atau dokter pertama bila filter kosong; tanpa perubahan URL otomatis saat ukuran layar berubah (`phone-doctor-select.tsx`). Fokus yang sudah dipindah pengguna (mis. memilih dokter lalu langsung membuka kalender tanggal-judul) tidak direbut kembali oleh pemicu, jadi kalender itu tidak tertutup sendiri; penjaganya sama dengan filter pilihan Data Table ([design/04-components/04-data-table.md §Filter pilihan](../../design/04-components/04-data-table.md#filter-pilihan)). Minggu di ponsel tetap 7 kolom bergulir di dalam bingkai.
- **Toolbar dua baris.** Baris 1: tanggal pendek 16 px "Sel, 1 Des 2026" (Minggu: rentang) + panah + "Hari ini" (`px-2`, `shrink-0`; judul `min-w-0 flex-1` berelipsis dengan `px-1!`; jarak `gap-1`; judul pendek terlebar "Kam, 20 Agu 2026" utuh di 390 px). Baris 2: Hari/Minggu (segmen `px-3`) + pemilih dokter selebar sisa (`flex-1`, pemicu menampilkan nama dokter saja, nama aksesibel tetap "Dokter", elipsis, tanpa `title` di pemicu). Nilai `Select` dipaksa `block! truncate` oleh pembungkus kalender.
- **Baris kecil di bawah toolbar** berisi "N janji temu" (14 px, tanpa kotak ikon), "N menunggu", "N perlu ditangani", dan kesegaran; wadah `flex-wrap`, jadi boleh dua baris. Bila kedua tombol tampil, keduanya sebaris di baris pertama dan "N janji temu" pindah ke baris kedua bersama kesegaran (tinggi baris 16 px, `leading-4`), sehingga grid tidak turun dibanding hanya "N menunggu"; dengan satu tombol (yang mana pun) susunannya hitungan, tombol, kesegaran; pada saat basi baris kesegaran boleh membesar ke 44 px. Tinggi `min-h-5` hanya berlaku untuk satu baris.
- **Target sentuh 44 px:** kotak `min-h-11`; tombol teks "+N" `min-w-11` dan setinggi 44 px; slot "Daftarkan" `h-11`; tombol aksi kotak menunggu 44 px di panel; pegangan drag dan tombol naik/turun 44 px. Pita yang lebih pendek dari 52 px (30 menit = 40 px): satu kontrol setinggi pita dengan area sentuh diperluas ke 44 px lewat `after:absolute after:-inset-y-0.5`.
- **Panel penuh layar** (§3.8); wizard dan semua panel tanpa gulir mendatar.
- **Drag sentuh** tekan-tahan 250 ms (toleransi 5 px). Walk-in lewat slot bila muat, "+N" atau "N pasien" → panel daftar sesi, atau menu "Daftar walk-in".

### 6.3 Aksesibilitas

- **Keyboard:** satu perhentian Tab di kalender (roving tabindex kotak); Enter membuka panel; drag keyboard [ui-calendar-grid.md](ui-calendar-grid.md) §3.6; fokus panel §3.8. Aturan tombol: [spec.md](spec.md) §4.9.
- **Pengumuman:** live region jumlah janji temu, pengumuman drag, pengumuman hasil tersembunyi, dan `role="status"` baris kesegaran basi.
- **Kontras:** angka kontras di bagian ini dan di [ui-calendar-grid.md](ui-calendar-grid.md) §3.4–§3.5 serta [ui-panels.md](ui-panels.md) §3.11 diambil dari token di [../../design/02-design-tokens.md](../../design/02-design-tokens.md) dan tidak dihitung ulang dari kode `[VERIFIKASI]`. Teks 12 px `--muted-foreground` di putih 7,41; tepi putus-putus `--input` di putih 3,44:1; teks `--foreground` di atas semua `-soft` ≥14; ikon status ≥4,35 di latar `-soft`-nya; teks dan ikon penanda jadwal mundur dan penanda "Melewati jam praktik" `--warning-foreground` di putih 7,09 dan di `--muted` 6,61 (dihitung dari token `oklch(0.4732 0.1247 46.2)`, D-717). Status kotak = ikon berbeda bentuk + titik + teks (teks tidak selalu tampak, §3.4).
- **Target dan hover/fokus:** kotak 32 px dan tombol aksi 28 px di desktop (≥24 px); konten yang muncul saat hover juga muncul saat fokus, tetap tampak selama pointer atau fokus di kotak atau pita, tidak menutupi isi lain, dan selalu ada di DOM.
- **Alternatif tanpa drag:** tombol "Pindahkan…" dan tombol Naikkan/Turunkan; keduanya tersedia di semua lebar.
