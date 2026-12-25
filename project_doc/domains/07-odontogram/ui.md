# 07-odontogram — ui

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: halaman mana yang memuat odontogram, bagaimana tata letaknya, komponen domain apa saja (grafik, layar detail gigi, panel probing, legenda, daftar entri), teks UI khusus domain ini, keadaan tampilan, dan perilaku responsif. |
| Sumber kebenaran | `resources/js/components/odontogram/`, `resources/js/components/visits-history/patient-visit-odontogram.tsx`, `resources/js/components/admin/tooth-condition-{table,sheet,color}.tsx`, `resources/js/pages/admin/tooth-conditions.tsx`, `resources/css/odontogram.css` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) · [backend.md](backend.md) §5 Props · [tests.md](tests.md) · [design/02-design-tokens-khusus.md](../../design/02-design-tokens-khusus.md) §13 Token odontogram · [design/04-components/README.md](../../design/04-components/README.md) (tabel dan Data Table, sheet, alert) · [design/03-layout-navigation.md](../../design/03-layout-navigation.md) · [design/03-layout-navigation-tab.md](../../design/03-layout-navigation-tab.md) · [design/05-ux-writing.md](../../design/05-ux-writing.md) |

Komponen odontogram adalah komponen domain; tempatnya di berkas ini, bukan di `design/04-components/`. Nilai token odontogram (palet, ukuran grafik, kurva animasi) dicatat di [design/02-design-tokens-khusus.md](../../design/02-design-tokens-khusus.md) §13; berkas ini menyebut nama token dan menaut. Nilai turunan kode (konstanta `arch-layout.ts`, nilai cadangan, jeda animasi) disebut di §3.10 beserta sumber berkas kodenya. Simbol dan warna kondisi berasal dari katalog klinik ([spec.md](spec.md) §6.7).

## 1. Halaman

| Halaman | Route | Isi odontogram | Pengguna |
|---|---|---|---|
| `staff/visits/show`, tab "Odontogram" | `staff.visits.show` | `OdontogramPanel`: grafik, layar detail gigi, panel probing, legenda, daftar entri, satu tombol utama. Dapat diedit sesuai hak. | Dokter pemilik, asisten (langsung bila berdelegasi, mengajukan bila tidak), dokter lain yang pernah menangani pasien (hanya-baca), Superadmin (hanya-baca). Admin tidak punya akses (403). |
| `patient/visits/show` | `patient.visits.show` | `PatientVisitOdontogram`: grafik hanya-baca, legenda, daftar entri, pengalih "Jenis gigi". Dirender hanya bila server mengirim `odontogram` (ditandai terlihat). | Pasien. |
| `admin/tooth-conditions` | `admin.tooth-conditions.index` | Tabel katalog kondisi gigi dan sheet tambah/ubah. | Pengelola katalog ([spec.md](spec.md) §4.7; keadaan hak sekarang di [backend.md](backend.md) §4.2). |

- Halaman kunjungan staf (header, tab lain, visibilitas, cetak PDF) dimiliki [06-clinical-records/ui.md](../06-clinical-records/ui.md); tab pasien (Ringkasan, Kunjungan, Lampiran, Kontrol) tidak memuat odontogram: odontogram dilihat di halaman kunjungan.
- Halaman `admin/tooth-conditions`: judul h1 "Kondisi gigi", tombol "Tambah kondisi" di kanan header (penuh lebar dan 44 px di ponsel; 40 px mulai 768 px), tabel di bawahnya (§3.9). Item menunya berada di grup admin: [design/03-layout-navigation-sidebar.md](../../design/03-layout-navigation-sidebar.md) §2.1 Sidebar (Katalog item).
- Halaman pasien menampilkan odontogram hanya bila ditandai terlihat; bila tidak, odontogram tidak disebut sama sekali ([spec.md](spec.md) §4.4).

## 2. Susunan

### 2.1 Tab Odontogram staf (atas → bawah)
1. **Alert** (hanya bila berlaku): titik awal (info), galat umum (danger), kondisi tidak tersedia (warning).
2. **Stage** (`odo-stage`, permukaan putih `odo-surface`, `rounded-sheet`, bantalan `p-4` ponsel dan `md:p-6`): isinya salah satu dari dua tampilan.
   - **Tampilan grafik:** catatan "Pilih gigi untuk melihat dan mencatat kondisinya." (hanya-baca: "Pilih gigi untuk melihat kondisinya.") → bar pil (hanya bila data periodontal tersedia) → bar rahang dan jenis gigi → grafik; panel probing berada di kiri grafik bila dibuka.
   - **Layar detail gigi:** menggantikan seluruh isi stage saat satu gigi dibuka (§3.3).
3. Di bawah stage, **hanya saat tampilan grafik**: legenda "Keterangan" → daftar "Entri kunjungan ini". Keduanya disembunyikan selama layar detail terbuka.
4. **Satu tombol utama** ("Simpan" atau "Ajukan perubahan") rata kanan di desktop dan penuh lebar di ponsel, beserta status "Ada perubahan yang belum disimpan." Tidak ditampilkan pada mode hanya-baca.
5. Halaman pasien memakai bagian 2–3 tanpa pil, tanpa tombol, tanpa layar detail: bingkai `rounded-2xl` bertepi, judul h2 "Odontogram", label "Jenis gigi" + pengalih, grafik hanya-baca, legenda, daftar entri.

### 2.2 Bar pil (hanya bila data periodontal tersedia)
- Dua kelompok radio native: tampilan "Ringkasan | Pemeriksaan Periodontal" dan lapisan "Dental | Perio | Semua" (kanan). Nama aksesibel kelompok: "Tampilan grafik" dan "Lapisan grafik".
- Bentuk: `<label>` + `<input type="radio">` native, border `--input`, latar `--card`; pilihan aktif = latar `--primary` yang meluncur (indikator geser, tidak berkedip) dengan teks putih; cincin fokus hanya bila interaksi terakhir dari keyboard; panah kiri/kanan berpindah pilihan.
- Tinggi 44 px di ponsel dan 32 px mulai 1024 px (teks 14 px; 13 px `--odo-text-label` mulai 1024 px). Tinggi 32 px berada di bawah tinggi kontrol 40 px; belum diputuskan ([spec.md](spec.md) §8; patokan target 24 px WCAG 2.5.8 terpenuhi).
- Lapisan: Dental = hanya gigi dan kondisi; Perio = lapisan periodontal; Semua = keduanya (bawaan).

### 2.3 Bar rahang dan jenis gigi
- Teks tenang, bukan pil. Kiri: pengalih **Rahang** (radio native "Atas | Keduanya | Bawah"; nama aksesibel "Rahang atas", "Kedua rahang", "Rahang bawah"; grup "Rahang yang ditampilkan"; aktif = tebal + garis bawah; 44 px ponsel, 40 px mulai 768 px).
- Kanan: keterangan "Jenis gigi · {dasar}" dan pengalih **Jenis gigi** "Permanen | Susu | Campuran" (`ToggleGroup`, grup "Jenis gigi", garis bawah meluncur, 44 px ponsel, 40 px mulai 768 px).
- Dasar yang ditampilkan: "dipilih manual", "otomatis dari umur {n} tahun", atau dari gigi tercatat ([spec.md](spec.md) §4.6). Tombol tautan "Kembali otomatis" muncul bila pilihan manual dan pengguna boleh menyimpan; teks "(tidak disimpan)" muncul bila pilihan manual tanpa hak simpan.
- Aturan siapa yang boleh menyimpan jenis gigi: [spec.md](spec.md) §4.6.

### 2.4 Grafik (`OdontogramArch`)
- Susunan baris: Permanen = atas 18→11 | 21→28 dan bawah 48→41 | 31→38; Susu = atas 55→51 | 61→65 dan bawah 85→81 | 71→75; **Campuran = empat baris**: permanen atas, susu atas, susu bawah, permanen bawah, rata di garis tengah. Rahang tunggal menampilkan hanya baris rahang itu.
- Satu gigi = satu kolom: nomor, tombol gigi (dua gambar: tampak bukal/labial dan oklusal/insisal; rahang bawah dibalik), chip singkatan setinggi `--odo-chip-slot` di sisi akar, dan (lapisan Perio/Semua) baris titik periodontal Plak, Perdarahan, Pus × [distal, tengah, mesial].
- Garis gusi merah dan garis/area biru dasar poket digambar dari data periodontal: merah pudar = batas gusi normal (belum diukur); merah tegas = data periodontal; biru = dasar poket (batas gusi + kedalaman poket). Tanpa data periodontal hanya garis merah pudar. Warna memakai `--danger-solid` dan `--info-solid`.
- Skala `--odo-mm` (piksel per mm) diturunkan dari lebar wadah dan tinggi ruang tersisa agar seluruh grafik terlihat tanpa gulir vertikal berlebih; rumus dan konstanta ada di `arch-layout.ts` (§3.10).
- Animasi: pergantian rahang tunggal/keduanya, buka/tutup layar detail, dan buka/tutup panel probing dianimasikan lewat View Transitions dan FLIP; semuanya mati bila pengguna meminta kurangi gerak (§5.6).

### 2.5 Layar detail gigi — susunan
- Bar atas kaca (menempel di bawah top bar): tombol "Grafik" (kembali), judul "Gigi {n} · {nama gigi}", dan petunjuk papan ketik mulai 1024 px ("Esc kembali · ↑ ↓ pindah gigi").
- Meja kerja: tiga tampak gigi dengan skala kedalaman, kotak permukaan, legenda arti garis, kartu ringkasan periodontal bila ada data. Kolom mulai 1024 px mengikuti `--odo-detail-columns`; di bawah itu satu kolom.
- Panel kanan dengan tab "Kondisi" (bertingkat) dan "Riwayat" (§3.3).

### 2.6 Panel probing — susunan
- Mulai 1024 px: panel berada di kiri grafik (`--odo-shared-columns`, tinggi `--odo-probe-cell-height`) dan grafik diskalakan ke sisi gigi aktif.
- Di bawah 1024 px: sheet dari bawah (`rounded-t-sheet`, tinggi maksimum `--odo-probe-sheet-max-height`) dengan pratinjau tampak bukal gigi.

## 3. Komponen domain

### 3.1 Pil, pengalih, dan kontrol native
Pil tampilan/lapisan, pengalih rahang, kartu kondisi, kotak permukaan, serta kontrol probing memakai `radio`/`checkbox`/`button` native karena kit tidak punya `radio-group` (pengecualian terbatas untuk odontogram; aturan gaya di [05-code-style-react.md](../../05-code-style-react.md) §4.4 Atribut `style`). Pengalih jenis gigi memakai `ToggleGroup` kit. Roving tabindex dan keyboard: §5.5.

### 3.2 Tombol gigi, chip, dan penanda warna
- **Tombol gigi** = `<button>` native di grafik, `data-test="tooth-{n}"`, `aria-label` lengkap bersumber label server, mis. "Gigi 36, Karies (berlubang), permukaan Oklusal/Insisal; Tambalan, seluruh gigi" atau "Gigi 36, belum ada kondisi".
- **Ukuran:** tombol selebar gambar gigi, tanpa lebar minimum tetap, agar mode Campuran tidak tumpang tindih. Ponsel (390 px): lebar dan tinggi ≥ 44 px. Tablet/desktop: tinggi ≥ 40 px dan lebar mengikuti gigi, minimum 24 px (patokan WCAG 2.5.8). Terukur pada gigi 36: 59×234 (390 px), 36×152 (768 px), 38×157 (1440 px); gigi sempit 29–38 px lebar di 768/1440 px. Ukuran adalah hasil `--odo-mm` (`arch-tooth.tsx`), bukan kelas tetap; batasnya dikunci test Browser ([tests.md](tests.md) §2).
- **Chip singkatan** di dalam tombol: singkatan kondisi ([spec.md](spec.md) §6.7 aturan singkatan), kondisi seluruh gigi didahulukan, kondisi berbeda lainnya "+N"; chip hanya tampil bila ada kondisi. Latar `--card` bertepi `--glass-border` (normal); `--warning-soft` bertepi `--warning-solid` (kondisi tidak tersedia); `--danger-soft` bertepi `--danger-solid` (galat 422).
- **Hover atau fokus keyboard** menampilkan tooltip teks lengkap ("Gigi 36" + "kondisi · permukaan" per entri) tanpa menggeser gigi lain.
- **Penanda warna kondisi:** titik 6 px (`size-1.5`, bulat) di dalam chip, di depan singkatan; warna dari `tooth_conditions.color` lewat variabel `--condition-color` (hanya `#RRGGBB` sah; pengecualian token). `aria-hidden`, `data-test="tooth-condition-marker"`. Satu titik per gigi = warna kondisi yang singkatannya tampil pertama; kondisi tanpa warna sah atau tidak tersedia = tanpa titik. Singkatan tetap penanda utama (WCAG 1.4.1); titik hanya pelengkap sehingga kontras warna data tidak dijamin. Ukuran 6 px hanya tertulis di sini dan di kode; test tidak mengunci ukurannya.
- **Garis detail:** baris titik periodontal dan tanda lain pada kolom gigi: `arch-flags.tsx`, `periodontal-flag-dots.tsx`.

### 3.3 Layar detail gigi (`ToothDetail`)
- **Pembuka:** klik atau Enter pada tombol gigi. Esc atau tombol "Grafik" kembali, dan fokus kembali ke tombol gigi asal. Pada halaman pasien tombol gigi tetap dapat difokus tetapi tidak membuka layar detail.
- **Tiga tampak** (bukal/labial, oklusal/insisal, lingual/palatal) dengan skala nomor kedalaman. Nama tampak menurut jenis gigi: gigi depan "Labial" dan "Insisal", gigi belakang "Bukal" dan "Oklusal", sisi dalam "Palatal" (rahang atas) atau "Lingual" (rahang bawah) (`tooth-detail-views.ts`).
- **Kotak permukaan** (`tooth-surface-picker.tsx`, radio/checkbox native, min-tinggi 44 px): lima `ToothSurface` + "Seluruh gigi" + lima `AdditionalToothSurface` (Akar, Servikal bukal/labial, Servikal lingual/palatal; Kelas 4 mesial dan distal hanya gigi depan) ([spec.md](spec.md) §6.3–6.4).
- **Kapan kotak permukaan tampil** (hanya untuk yang bisa mengubah; tempatnya di meja kerja, di atas panel pada lebar < 1024 px). Pengalih cakupan "Seluruh gigi / Per permukaan" beserta petunjuk di bawah kotak dan kotaknya mengikuti tingkat panel dan cakupan (`odontogram.css`, atribut `data-stage` dan `data-scope` pada meja kerja):

  | Keadaan | < 768 px | ≥ 768 px |
  |---|---|---|
  | Gigi baru dibuka | tidak mengambil tempat | tempat disediakan, tidak terlihat |
  | Kelompok kondisi dipilih | tidak mengambil tempat | kotak putus-putus kosong; pengalih dan petunjuk tidak terlihat |
  | Kondisi dipilih, cakupan "Seluruh gigi" | pengalih dan petunjuk; kotak tidak mengambil tempat | pengalih, petunjuk, dan kotak yang diredupkan |
  | Kondisi dipilih, cakupan "Per permukaan" | pengalih, petunjuk, dan kotak | sama |

  Di ponsel, panel turun saat kondisi dipilih dan naik lagi saat kembali; tidak ada gulir otomatis, dan kotak yang baru mengambil tempat tampil tanpa animasi masuk.
- **Legenda arti garis** (`ToothDetailLineGuide`): menjelaskan garis merah pudar/tegas dan biru/area "Kedalaman poket".
- **Kartu ringkasan periodontal** bila gigi punya data; membuka panel probing (§3.4).
- **Panel kanan** (`ToothInspector`, judul 28 px `--odo-text-title-lg`): tab bergaris "Kondisi" lalu "Riwayat" (`tooth-inspector-tabs.tsx`; [design/03-layout-navigation-tab.md](../../design/03-layout-navigation-tab.md) §7) di atas isi panel, sama di semua lebar, semua tingkat, dan untuk semua peran. Tab terpilih bertahan saat pindah gigi dan kembali ke "Kondisi" saat layar detail ditutup lalu dibuka lagi. Nama wilayah panel mengikuti judul yang terlihat. Isi "Kondisi" tetap terpasang saat tersembunyi, sehingga isian, tingkat panel, dan catatan yang sedang diketik tidak hilang.
- **Tab "Kondisi"**, bertingkat:
  1. "Gigi {n}": kondisi tercatat (dapat dilipat; "Ubah", "Hapus entri", "Kosongkan gigi ini" hanya pada draf), kartu **"Kosongkan"**, dan kelompok kondisi: Hilang atau dicabut, Patologi, Restorasi, Sehat, Lainnya (kelompok berisi satu kondisi langsung menjadi kartu kondisi). Kelompok dihitung dari `code` kondisi (`odontogram-marks.ts`); kondisi tambahan klinik masuk "Lainnya".
  2. "‹ {kelompok}": kartu kondisi (`tooth-condition-cards.tsx`, min-tinggi 6 rem, radio native).
  3. "‹ {kondisi}": ringkasan lokasi, permukaan, isian "Catatan" (maks 255 karakter), tombol **"Batal"** dan **"Terapkan"**.
- **Alur:** kelompok → kondisi → permukaan → "Terapkan" → kembali ke grafik. Cakupan bawaan kondisi Sehat dan Hilang = seluruh gigi (`tooth-draft-form.ts`).
- **"Terapkan" hanya mengubah draf di layar.** Simpan ke server hanya lewat tombol tab (§3.7).
- **Hanya-baca:** ringkasan kondisi tanpa kartu kondisi dan tanpa tombol; tab "Riwayat" sama dengan peran lain.
- **Tab "Riwayat"** (`tooth-history.tsx`, `use-tooth-history.ts`; data [backend.md](backend.md) §5.6, isi [spec.md](spec.md) §4.12): judul "Riwayat gigi {n}" dan nama gigi, hanya-baca, tanpa tombol ubah. Daftar kartu kunjungan, terbaru di atas (`tooth-history-visit.tsx`):
  - kepala: tanggal ringkas di zona cabang kunjungan itu, badge `info` "Kunjungan ini" pada kunjungan yang dibuka, lalu nama dokter;
  - entri: titik warna, singkatan, "{kondisi} · {permukaan}", dan catatan, dengan susunan yang sama dengan kartu kondisi tercatat (`EntryLine` di `tooth-recorded-summary.tsx`);
  - "Tidak berubah" atau "Tidak ada kondisi gigi yang dicatat." sebagai teks biasa `muted-foreground`, bukan badge.
  Bagian berikutnya dimuat lewat tombol outline "Tampilkan kunjungan sebelumnya" dan ditempel di bawah.
- **Kapan Riwayat diambil:** bagian pertama diambil setiap kali tabnya dibuka atau gigi berganti, tidak sebelumnya. Sesudah simpan (versi odontogram berubah) diambil ulang dan daftar lama tetap tampil sampai yang baru datang; "Terapkan" tidak memicu apa pun. Tidak ada pengulangan otomatis, karena tiap permintaan dicatat sebagai pembacaan.
- Tinggi panel beranimasi mengikuti tab dan tingkat aktif (`AnimatedHeight`, 300 ms `ease-out`, mati pada kurangi gerak); durasi ini belum memakai durasi/kurva odontogram bernama; hal itu pekerjaan kode terpisah ([09-open-items.md](../../09-open-items.md)).
- Container query tata letak kartu: `@min-[17.5rem]/inspector` (`tooth-inspector-style.ts:6`) memilih tiga kolom bila panel ≥ 17,5 rem. Ambang ini belum menjadi token (CSS tidak menerima variabel di query) dan belum diputuskan ([spec.md](spec.md) §8).

### 3.4 Panel probing periodontal
- **Pembuka:** pil "Pemeriksaan Periodontal" atau kartu ringkasan "Periodontal" di layar detail ("Buka pemeriksaan periodontal"; bila belum ada data: "Belum diukur · mulai pemeriksaan").
- **Isi:**
  - judul "Gigi {n}" (22 px, `--odo-text-title-md`) + status simpan otomatis (`role="status"`);
  - tombol tutup "Tutup pemeriksaan periodontal";
  - kartu per situs untuk enam situs ([spec.md](spec.md) §6.5): kedalaman poket, resesi, penanda Perdarahan/Plak/Pus/Karang gigi, dengan tab "Kedalaman poket" dan "Resesi" dan grid angka;
  - kaki panel (`ProbingFooter`): tombol sekunder rata kiri dan tombol utama rata kanan.
- **Label tombol kaki panel:**

  | Tombol | Teks tampil | `aria-label` | Keadaan |
  |---|---|---|---|
  | Sebelumnya (`data-test="probing-previous"`) | "Gigi {n}" bila ada gigi sebelumnya; "Sebelumnya" bila tidak ada | "Gigi sebelumnya: {n}" atau "Gigi sebelumnya" | Nonaktif bila tidak ada gigi sebelumnya |
  | Berikutnya (`data-test="probing-next"`) | "Gigi {n}" bila ada gigi berikutnya; "Selesai" bila tidak ada | "Gigi berikutnya: {n}" atau "Gigi berikutnya" | Nonaktif (`disabled`) bila tidak ada gigi berikutnya; pada keadaan itu tombol berlabel "Selesai" dan juga nonaktif (`probing-footer.tsx:47–60`); menutup panel lewat tombol tutup di header |

  Urutan = urutan klinis gigi; gigi hilang dilewati (`periodontal-probing-order.ts`). Kata "Sebelumnya" di panel ini adalah label aksi khusus odontogram; larangan "Sebelumnya" untuk paginasi tabel ([design/05-ux-writing.md](../../design/05-ux-writing.md)) tidak berlaku di sini.
- **Simpan otomatis per gigi** ([spec.md](spec.md) §4.5): status "Tersimpan otomatis saat angka diisi." → "Menyimpan…" → "Tersimpan." atau "Belum tersimpan. Periksa koneksi lalu coba lagi." + tombol "Coba lagi". Selama ada gigi yang gagal terkirim, status gagal itu bertahan walau gigi lain berhasil, dan "Coba lagi" mengirim semua gigi yang gagal. Berpindah gigi atau menutup panel menyimpan yang tertunda lebih dulu. Permintaan simpan panel berjalan satu per satu ([spec.md](spec.md) §4.11).
- **Gigi ditolak atau belum pasti** ([spec.md](spec.md) §4.11): baris status memuat "Gigi {n}: {pesan}" dengan tautan "Muat ulang" (pola dan warna "Coba lagi") di baris sendiri dan tidak merebut fokus, karena angka sedang diisi. Di ponsel area sentuh kedua tautan 44 px tinggi dan tidak saling menindih ([design/06-accessibility.md](../../design/06-accessibility.md)). Pesannya tetap tampil walau dokter pindah gigi; beberapa gigi dengan pesan sama ditulis sekali ("Gigi 16 dan 17: …", "Gigi 16, 17, dan 18: …"). Selama panel probing tertutup, pesan yang sama tampil di atas grafik (`data-test="periodontal-conflict"`).
- **Hanya-baca** ("Hanya-baca."): bila pengguna tidak boleh menyimpan periodontal (tanpa delegasi; belum ada jalur pengajuan, [spec.md](spec.md) §8).
- Kontrol angka dan penanda memakai radio/checkbox native, min-tinggi 44 px (`probing-entry-controls.tsx`).

### 3.5 Legenda "Keterangan"
- Dapat disembunyikan: tombol "Sembunyikan"/"Tampilkan" (`aria-expanded`).
- Isi: singkatan + label lengkap semua kondisi aktif, ditambah kondisi tidak tersedia yang masih tampil dengan "(tidak tersedia)"; kolom otomatis (`--odo-legend-columns`, minimum 15 rem).
- **Warna klinik:** kotak `ToothConditionSwatch` 16 px di depan singkatan untuk kondisi berwarna sah. Bila minimal satu kondisi berwarna sah, kondisi tanpa warna diberi cincin putus-putus 12 px dalam slot 16 px agar kolom singkatan sejajar; tanpa teks "Belum diatur"; "(tidak tersedia)" tanpa kotak.
- **Kolom singkatan 48 px (`w-12`)** agar simbol empat karakter tidak menempel ke label. Simbol empat huruf terlebar sungguhan (mis. "WWWW") sengaja tidak dijamin muat.
- Di bawahnya: catatan arti garis ("Garis merah pudar: batas gusi normal, gigi belum diukur" / "…; data periodontal belum dicatat"; garis merah tegas dan biru) dan kunci titik Plak · Perdarahan · Pus (distal, tengah, mesial) bila fitur periodontal tersedia.

### 3.6 Daftar "Entri kunjungan ini"
- Daftar baris tiga kolom (gigi · permukaan; kondisi; catatan), bersumber dari draf di layar. Judul "Entri kunjungan ini". Kosong: "Belum ada kondisi gigi yang dicatat."
- Baris yang berasal dari titik awal diberi "Kondisi terakhir · {tanggal lengkap zona cabang}".
- Entri bernilai kondisi nonaktif diberi badge "Tidak tersedia"; baris yang ditolak server tampil dengan pesan galat di barisnya.
- Daftar ini hanya memuat entri kunjungan yang dibuka. Perbandingan satu gigi antarkunjungan ada di tab "Riwayat" layar detail gigi (§3.3; [spec.md](spec.md) §4.12).

### 3.7 Tombol tab dan permintaan perubahan
- **Satu tombol utama:** "Simpan" (dokter atau asisten berdelegasi `odontogram`) memanggil PUT set lengkap; "Ajukan perubahan" (asisten tanpa delegasi) membuka dialog alasan dengan chip "Odontogram" (`OdontogramRequestDialog`); lainnya tanpa tombol.
- Status draf "Ada perubahan yang belum disimpan." (`data-test="odontogram-dirty"`). Mengajukan tanpa perubahan: alert danger "Tidak ada perubahan odontogram yang diajukan."
- Dialog alasan dan sheet persetujuan serta diff odontogram dimiliki [06-clinical-records/ui.md](../06-clinical-records/ui.md); komponen diff odontogram (`odontogram-diff.tsx`) dipakai di sana.
- Hasil simpan tampil sebagai toast dari pesan flash server ([backend.md](backend.md) §7).

### 3.8 Halaman pasien (hanya-baca)
- `PatientVisitOdontogram` membangun daftar kondisi dari entri portal (`condition_code`, `symbol`, `color`; tanpa ID server), sehingga singkatan dan warna sama dengan staf.
- Pengalih "Jenis gigi" tampil sebagai kontrol sekunder berlabel; mode awal dihitung dari gigi yang tercatat. Pilihan di portal hanya mengubah tampilan, tidak menyimpan.
- Data periodontal hanya-baca (garis, area, titik) ikut tampil bila server mengirim ukuran (visibilitas diwarisi odontogram, [spec.md](spec.md) §4.4).
- Komponen tidak punya tombol unduh atau cetak sendiri. Kontrol halaman yang tersedia: "Sembunyikan"/"Tampilkan" pada legenda.

### 3.9 Halaman admin kondisi gigi
- **Tabel** (`ToothConditionTable`, Data Table dari kit; tanpa bar atas pencarian dan tanpa baris bawah paginasi; daftar referensi kecil yang dimuat utuh): kolom Kode (abu kecil), Label, Simbol, Warna (kotak 16 px + nilai `#RRGGBB`), Status (badge "Aktif"/"Nonaktif"), "Ubah". Ponsel = daftar baris: label + status, kode, simbol, warna. Simbol atau warna kosong ditampilkan "Belum diatur".
- **Keadaan kosong:** tabel dan judul kolom tetap tampil; satu baris isi: "Belum ada kondisi gigi. Tambah kondisi agar dokter bisa mengisi odontogram."
- **Sheet** "Tambah kondisi" / "Ubah kondisi {label}": isian Label; Simbol (opsional, `maxLength` 4, bantuan "Singkatan di grafik odontogram. Disarankan 3 huruf, maksimal 4."); Warna (opsional; teks `#RRGGBB` + pratinjau, `tooth-condition-color.tsx`); kotak centang "Kondisi aktif". Sheet Ubah memuat alert warning "Perubahan label dan simbol juga tampil pada catatan odontogram lama." Setelah sheet ditutup, fokus kembali ke tombol pembukanya.
- Kondisi tidak dihapus: nonaktif tanpa dialog konfirmasi ([spec.md](spec.md) §4.7).

### 3.10 Kode tampilan: geometri, token, kelas tata letak
- **Konstanta grafik** di `arch-layout.ts` (sumber nilai; dikunci `arch-layout.test.tsx`): tinggi baris nomor 16 px, slot chip 18 px (+ margin 2 px), area baris titik 40 px, bantalan vertikal 24 px, rentang `--odo-mm` 3,2–8 (ponsel tetap 5 mm dengan jarak 2,4 mm), isian 0,86 (fokus 0,96), ambang ponsel 768 px, bantalan dalam 32 px (dua sisi `--odo-inner-pad` 16 px), ruang keterangan baris titik 96 px, jarak tumpuk tampak 0,6 mm, bantalan garis tengah 0,6 mm. Kembaran CSS-nya ada di [design/02-design-tokens-khusus.md](../../design/02-design-tokens-khusus.md) §13; kesamaan TS ↔ CSS dikunci test.
- **Kelas tata letak berbasis skala/rumus, keadaan sekarang:** kelas grid memakai nilai arbitrer dan token bernama; contoh: `grid-cols-[minmax(0,1fr)]` (`tooth-detail.tsx:109`, `tooth-inspector.tsx:145`), `grid-cols-[1fr_2fr]` (`tooth-inspector-levels.tsx:227`), `grid-cols-[auto_minmax(0,1fr)]` (`tooth-detail-line-guide.tsx:172`), dan container query `@min-[17.5rem]/inspector`. Penyeragaman notasi (kelas grid standar bila setara) adalah pekerjaan kode terpisah; lihat [09-open-items.md](../../09-open-items.md).
- **Bayangan dan jarak grafik:** penanda baris titik yang kosong memakai cincin dalam 1 px `inset-ring inset-ring-input` (`arch-flags.tsx:55`); jarak tumpuk tampak dan bantalan garis tengah ditulis sebagai rumus di kelas `.odo-tooth-stack`, `.odo-midline-end`, dan `.odo-midline-start` (`odontogram.css`). Ambang lebar panel (17,5 rem) tetap keputusan tersendiri ([spec.md](spec.md) §8).
- **Nilai cadangan dan jeda animasi, sesuai kode:**
  - nilai cadangan `--odo-mm: 5px` pada `.odo-arch-inner` (`odontogram.css:75`) dan `--odo-sheet-tooth-mm: 5px` untuk gigi di sheet probing; keduanya dipakai sebelum JavaScript menghitung skala;
  - jeda animasi garis (`--odo-line-delay`): 480 ms untuk garis dasar poket di grafik; di layar detail (`.odo-detail-view`) 420 ms untuk garis gusi dan 600 ms untuk garis dasar poket dan pita area; durasi garis terukur di layar detail 1,25 s;
  - durasi gerak tata letak (geser indikator pil, FLIP grafik) `LAYOUT_MOTION_MS` = 420 ms dan perubahan bentuk garis (`MorphPath`) `MORPH_MS` = 560 ms (`odontogram-transition.ts`); kurva masuk `EASE_ENTER` sama dengan token `--odo-ease-enter` (dikunci test);
  - rumus turunan: jeda garis = `--odo-line-delay` + `--odo-band-at` × 1,25 s (`odontogram.css:132,156`).
- **Atribut `style`:** variabel `--odo-*` hasil hitung, `--condition-color`, dan properti `fill`, `opacity`, `height`, `strokeWidth` dari data atau pengukuran boleh dipasang lewat `style`; nilai tetap tetap berada di token atau konstanta bernama. Aturan: [05-code-style-react.md](../../05-code-style-react.md) §4.4 Atribut `style`.
- **Gambar gigi:** ilustrasi SVG anatomi (`tooth-art*.tsx`, `tooth-anatomy.ts`, `tooth-path.ts`, `tooth-profile.ts`, `tooth-occlusal.ts`, `tooth-crown-edge.ts`, `tooth-dimensions.ts`); warna anatomi dari token `--odo-enamel-*`, `--odo-root-*`, dan lain-lain (bukan penanda status). Bentuk keluarannya dikunci test golden geometri ([tests.md](tests.md) §3).

## 4. Teks UI khusus domain

Kata baku umum (Simpan, Batal, Ubah, Hapus, Tutup, Coba lagi) mengikuti [design/05-ux-writing.md](../../design/05-ux-writing.md); tabel ini hanya memuat teks khusus odontogram dan katalog kondisi.

| Tempat | Teks |
|---|---|
| Tab halaman kunjungan staf | "Odontogram" (ikon `Grid2x2`) |
| Judul tersembunyi tampilan grafik | "Grafik odontogram" |
| Catatan stage | "Pilih gigi untuk melihat dan mencatat kondisinya." · "Pilih gigi untuk melihat kondisinya." |
| Pil tampilan | "Ringkasan" · "Pemeriksaan Periodontal" (grup "Tampilan grafik") |
| Pil lapisan | "Dental" · "Perio" · "Semua" (grup "Lapisan grafik") |
| Pengalih rahang | "Atas" · "Keduanya" · "Bawah" (nama aksesibel "Rahang atas", "Kedua rahang", "Rahang bawah"; grup "Rahang yang ditampilkan") |
| Jenis gigi | label "Jenis gigi"; "Permanen" · "Susu" · "Campuran"; keterangan "Jenis gigi · dipilih manual / otomatis dari umur {n} tahun"; tautan "Kembali otomatis"; "(tidak disimpan)" |
| Legenda | "Keterangan"; "Sembunyikan" · "Tampilkan"; "(tidak tersedia)" |
| Daftar entri | "Entri kunjungan ini"; "Belum ada kondisi gigi yang dicatat."; "Kondisi terakhir · {tanggal lengkap}"; badge "Tidak tersedia" |
| Titik awal | "Odontogram kunjungan ini belum disimpan. Grafik menampilkan kondisi terakhir dari kunjungan sebelumnya sebagai titik awal." (hanya-baca: "Grafik menampilkan kondisi terakhir dari kunjungan sebelumnya sebagai titik awal.") |
| Kondisi tidak tersedia | "Kondisi {label} pada gigi {n} sudah tidak tersedia. Ganti kondisinya sebelum menyimpan." |
| Layar detail | "Grafik" (kembali) · "Gigi {n}" · "Kosongkan" · "Kosongkan gigi ini" · "Hapus entri" · "Ubah" · "Batal" · "Terapkan" · isian "Catatan" |
| Tab panel kanan | "Kondisi" · "Riwayat" (nama aksesibel daftar tab "Bagian gigi {n}") |
| Tab Riwayat | "Riwayat gigi {n}" · "Kunjungan ini" · "Tidak berubah" · "Tidak ada kondisi gigi yang dicatat." · "Belum ada riwayat untuk gigi {n}." · "Memuat riwayat gigi {n}" (tersembunyi) · "Gagal memuat riwayat gigi." · "Tampilkan kunjungan sebelumnya" · "Gagal memuat kunjungan sebelumnya." · "Coba lagi" |
| Panel probing | "Gigi {n}" · tab "Kedalaman poket" / "Resesi" · "Perdarahan" · "Plak" · "Pus" · "Karang gigi" · "Pemeriksaan periodontal" · "Tutup pemeriksaan periodontal" · "Gigi sebelumnya: {n}" · "Sebelumnya" · "Gigi {n}" · "Selesai" · "Hanya-baca." · "Tersimpan otomatis saat angka diisi." · "Menyimpan…" · "Tersimpan." · "Belum tersimpan. Periksa koneksi lalu coba lagi." · "Coba lagi" |
| Kartu ringkasan periodontal | "Periodontal" · "Buka pemeriksaan periodontal" · "Belum diukur · mulai pemeriksaan" |
| Tombol tab | "Simpan" · "Ajukan perubahan" · "Ada perubahan yang belum disimpan." · "Tidak ada perubahan odontogram yang diajukan." |
| Simpan ditolak atau belum pasti | Teks tolakan dari server · "Belum pasti tersimpan. Salin isian Anda bila masih diperlukan, lalu muat ulang untuk memeriksanya." · "Gigi {n}: …" · "Muat ulang" |
| Admin kondisi gigi | h1 "Kondisi gigi" · "Tambah kondisi" · "Ubah kondisi {label}" · kolom "Kode", "Label", "Simbol", "Warna", "Status" · "Aktif"/"Nonaktif" · "Belum diatur" · "Kondisi aktif" · bantuan simbol "Singkatan di grafik odontogram. Disarankan 3 huruf, maksimal 4." · peringatan "Perubahan label dan simbol juga tampil pada catatan odontogram lama." · kosong "Belum ada kondisi gigi. Tambah kondisi agar dokter bisa mengisi odontogram." |

Teks singkatan grafik: [spec.md](spec.md) §6.7 dan §4.9; nama kondisi dan permukaan berasal dari server, bukan dari berkas bahasa antarmuka.

## 5. Keadaan

Memuat: odontogram tidak punya keadaan memuat sendiri; props datang bersama halaman (Inertia) dan tampilan langsung terisi, kecuali tab "Riwayat" (§5.8). Kosong: §3.6, §3.9, dan §5.8. Galat: §5.3 dan §5.8. Simpan: §5.4.

### 5.1 Hak pengguna
| Pengguna | Grafik | Layar detail | Panel probing | Tombol tab |
|---|---|---|---|---|
| Dokter pemilik / asisten berdelegasi `odontogram` | Dapat diedit | Kartu kondisi, "Terapkan" | Dapat diedit, simpan otomatis | "Simpan" |
| Asisten tanpa delegasi | Dapat diedit sebagai draf | Kartu kondisi, "Terapkan" | Hanya-baca | "Ajukan perubahan" |
| Dokter lain, pasien | Hanya-baca | Ringkasan tanpa kartu (staf); tidak membuka (pasien) | Hanya-baca (staf) | Tanpa tombol |

### 5.2 Titik awal
Kunjungan tanpa entri aktif tetapi punya kondisi terakhir: draf awal = salinan kondisi terakhir, alert info (§4), baris diberi "Kondisi terakhir · {tanggal}". Draf awal belum tersimpan; "Simpan" harus ditekan ([spec.md](spec.md) §4.2).

### 5.3 Kondisi tidak tersedia dan galat
- Entri dengan kondisi yang dinonaktifkan: tombol gigi dan chip bertepi warning, badge "Tidak tersedia" di baris, alert warning, dan simpan harus didahului penggantian kondisi.
- Galat 422 dari server: pesan di baris entri + alert danger; fokus pindah ke gigi bergalat (chip danger).
- Galat umum: alert danger `odontogram-error`.
- Simpan atas catatan yang sudah berubah, atau belum pasti: pesan dengan tombol "Muat ulang" di tempat yang sama ([design/04-components/05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md) §8); draf tetap ada.

### 5.4 Simpan, draf, dan toast
- Draf hidup di layar; `dirty` menyalakan status "Ada perubahan yang belum disimpan."; tombol menunjukkan keadaan memproses sejak diklik, termasuk selama menunggu antrean.
- Panel memegang versi yang dibukanya ([spec.md](spec.md) §4.11). "Muat ulang" membuka ulang halaman pada tab yang sama sesudah simpanan yang tertunda terkirim, lalu fokus ke tab aktif; bila salah satunya gagal karena jaringan, halaman tidak dimuat ulang, dan klik berikutnya memuat ulang. Gigi periodontal yang gagal terkirim ikut dikirim ulang pada klik pertama ([spec.md](spec.md) §4.11).
- Simpan sukses memuat ulang props; toast dari flash server. Pindah halaman dengan draf yang belum disimpan tidak diblokir oleh komponen ini.

### 5.5 Keyboard dan fokus
- **Roving tabindex:** satu gigi masuk urutan Tab; panah kiri/kanan berpindah gigi menurut urutan visual baris demi baris; Enter atau Spasi membuka layar detail; Esc di layar detail kembali dan fokus kembali ke gigi asal; di layar detail panah atas/bawah pindah gigi (`use-arch-roving-focus.ts`, `use-tooth-detail-session.ts`).
- Pil dan pengalih radio: panah kiri/kanan berpindah pilihan.
- Tab panel kanan: panah kiri/kanan berpindah tab; Tab dari tab aktif masuk ke isinya. Panel "Riwayat" ikut urutan Tab (`tabIndex={0}`) supaya bisa digulir dengan keyboard. "Coba lagi" dan "Tampilkan kunjungan sebelumnya" hilang atau nonaktif saat ditekan, jadi fokus pindah ke judul "Riwayat gigi {n}" (tanpa menggulir). Sesudah bagian berikutnya dimuat, fokus pindah ke kunjungan pertama yang baru; bila gagal dan fokus masih di judul, ke "Coba lagi". Membuka Riwayat, pindah gigi, dan ambil ulang sesudah simpan tidak memindah fokus. Esc tetap menutup layar detail.
- Cincin fokus pada pil hanya muncul untuk interaksi keyboard.

### 5.6 Gerak
Seluruh animasi odontogram (View Transitions untuk buka/tutup layar detail dan pindah gigi, FLIP grafik saat panel probing, indikator geser pil, garis gusi, `AnimatedHeight`, `motion-reduce:` pada kelas) mati bila `prefers-reduced-motion: reduce` (pengecualian khusus odontogram terhadap kebijakan gerak umum; [design/02-design-tokens.md](../../design/02-design-tokens.md) §10). Perubahan data polling tidak dianimasikan.

### 5.7 Aksesibilitas
- Warna bukan satu-satunya penanda (WCAG 1.4.1): singkatan teks, legenda teks, badge "Tidak tersedia".
- Tombol gigi punya `aria-label` lengkap; penanda warna `aria-hidden`.
- Status simpan otomatis probing memakai `role="status"`.
- Warna oranye-merah seleksi sementara `--odo-pending` hanya penanda tambahan; artinya disampaikan teks (kontras 3,03 di atas putih, tidak dijadikan penanda tunggal).

### 5.8 Tab Riwayat
| Keadaan | Tampilan |
|---|---|
| Memuat pertama dan pindah gigi | Kerangka tiga kartu (`Skeleton` `bg-muted`), `aria-busy`, teks tersembunyi "Memuat riwayat gigi {n}". Isi gigi sebelumnya tidak pernah tampil di bawah judul gigi baru. |
| Kosong | "Belum ada riwayat untuk gigi {n}." |
| Gagal | "Gagal memuat riwayat gigi." (`role="alert"`) dan "Coba lagi". Jawaban yang bukan JSON dihitung gagal. Bila terjadi saat ambil ulang, daftar lama tetap tampil di bawah pesan. |
| Bagian berikutnya sedang dimuat | Tombol nonaktif dengan spinner; tombol juga nonaktif selama ambil ulang. |
| Gagal memuat bagian berikutnya | "Gagal memuat kunjungan sebelumnya." dan "Coba lagi"; daftar tetap tampil. |

## 6. Responsif

Diuji di 390, 768, dan 1440 px ([tests.md](tests.md) §2).

| Lebar | Perilaku |
|---|---|
| Ponsel (< 768 px) | Grafik bergulir horizontal di dalam bingkainya sendiri (tetap dapat dibaca); `--odo-mm` tetap 5 mm dengan jarak antargigi 2,4 mm; tombol gigi ≥ 44 px; pil dan pengalih 44 px; tombol tab penuh lebar; di layar detail, kotak permukaan baru mengambil tempat setelah cakupan "Per permukaan" (§3.3). Pengeditan diutamakan di desktop/tablet. |
| Tablet (768–1023 px) | Grafik muat tanpa gulir horizontal; tombol gigi tinggi ≥ 40 px, lebar ≥ 24 px; panel probing sebagai sheet dari bawah; layar detail satu kolom. |
| Desktop (≥ 1024 px) | Pil 32 px; panel probing di kiri grafik; layar detail dua kolom (tiga tampak + panel kanan) dengan petunjuk papan ketik; bar atas kaca menempel di bawah top bar (`--odo-detail-sticky-top`). |

- Di bawah 1024 px, sidebar staf berupa sheet kiri dan halaman tetap dapat dipakai di 390 px: [design/03-layout-navigation.md](../../design/03-layout-navigation.md) §3.2 Petugas/Admin di ponsel dan tablet.
- Halaman `admin/tooth-conditions`: tabel menjadi daftar empat baris di ponsel (§3.9); tombol "Tambah kondisi" penuh lebar 44 px.
- Tab panel kanan layar detail setinggi 44 px di ponsel dan 40 px mulai 768 px; catatan dan nama dokter di tab Riwayat membungkus.
- Tidak ada gulir horizontal pada halaman; gulir horizontal hanya di dalam bingkai grafik ponsel.
