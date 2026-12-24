# 10-reports-audit — UI

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: halaman, susunan, komponen, teks, keadaan, dan perilaku responsif apa yang membentuk layar Laporan dan Audit log. |
| Sumber kebenaran | `resources/js/pages/staff/reports/index.tsx`, `resources/js/pages/admin/audit-log.tsx`, `resources/js/components/reports/`, `resources/js/components/admin/audit-log-*.tsx`, `resources/js/components/admin/audit-log-options.ts`, `resources/js/components/nav-items.ts`, `resources/js/components/nav-groups.ts` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) · [backend.md](backend.md) §5 · [tests.md](tests.md) · [design/04-components/04-data-table.md](../../design/04-components/04-data-table.md) · [design/04-components/03-tables-lists.md](../../design/04-components/03-tables-lists.md) · [design/05-ux-writing.md](../../design/05-ux-writing.md) · [design/03-layout-navigation.md](../../design/03-layout-navigation.md) §Istilah navigasi |

Tanda: **Disetujui, belum di kode** = keputusan user sudah ada, kode belum diubah (pekerjaan terpisah, lihat [09-open-items.md](../../09-open-items.md#pekerjaan-kode-terpisah)).

## 1. Halaman

| Route | Berkas page | Judul tab (`<Head>`) | Breadcrumb | Izin |
|---|---|---|---|---|
| `staff.reports.index` (`/staff/reports`) | `resources/js/pages/staff/reports/index.tsx` | Laporan (`:154`) | Laporan (`:290–297`) | `reports.view` |
| `admin.audit-log.index` (`/admin/audit-log`) | `resources/js/pages/admin/audit-log.tsx` | Audit log (`:69`) | Audit log (`:138–145`) | `audit-log.view` |

Item menu:
- **Laporan** (`reportsNavItem`, `components/nav-items.ts:152–157`, `data-test` `nav-practice-reports`): grup Praktik, tampil bila akun punya `reports.view` tanpa syarat role tambahan (`components/nav-groups.ts:175`).
- **Audit log** (`auditLogNavItem`, `nav-items.ts:240–246`, `data-test` `nav-admin-audit-log`): grup Administrasi, izin `audit-log.view` (`nav-groups.ts:232`). Dokter dan asisten melihat hanya item ini di grup Administrasi; Admin cabang melihat Pengguna, Cabang, Dokter, Pengaturan sistem (hanya seksi kuota cabangnya, [11-admin-settings/ui.md](../11-admin-settings/ui.md)), Bank tindakan, WhatsApp, dan Audit log. Aturan menu per peran: [design/03-layout-navigation-sidebar.md](../../design/03-layout-navigation-sidebar.md) §2.1 Sidebar.

Tidak ada halaman detail, halaman tambah, atau halaman ubah. Layar masa simpan audit milik [11-admin-settings/ui.md](../11-admin-settings/ui.md); halaman Antrean pesan WhatsApp dan tabel WhatsApp milik [12-whatsapp-service/ui.md](../12-whatsapp-service/ui.md).

## 2. Susunan

### 2.1 Laporan (`staff/reports/index`)

Dari atas ke bawah (`index.tsx:116–244`):
1. **Header:** h1 "Laporan" hanya mulai 1024 px (di bawah itu h1 ada di top bar); menu **Ekspor** di kanan, satu-satunya tombol utama halaman, hanya bila `auth.user.permissions` memuat `reports.export` (`:120,159–169`).
2. **Bar filter** (`ReportFilters`, `data-test` `report-filters`): Periode (Hari | Minggu | Bulan), satu tombol rentang tanggal, Cabang, Dokter, Status, Sumber, dan Reset. Tanpa kolom cari, tanpa baris paginasi.
3. **Kartu angka**, tiga kelompok (`CountGroup`, `:246–288`): "Pendaftaran" (Terdaftar, Selesai, Dibatalkan, Terlambat, Tidak Hadir), "Pasien" (Pasien baru, Kunjungan ulang), dan "Waktu praktik" (Rata-rata lama pemeriksaan, Diperiksa setelah jam praktik, Sesi jadwal mundur, Rata-rata jadwal mundur). Mulai 1024 px kelompok Pendaftaran dan Pasien satu baris dengan perbandingan lebar 5:2 (`lg:grid-cols-[5fr_2fr]`); kelompok Pendaftaran lima kolom mulai 768 px; kartu ganjil terakhir di ponsel selebar penuh. Kelompok "Waktu praktik" berdiri di baris sendiri di bawah kedua kelompok itu, dua kolom di ponsel (dua baris kartu, kartu sebaris sama tinggi) dan empat kolom mulai 768 px (`md:grid-cols-4`), sehingga keempat kartunya mengisi satu baris penuh.
4. **Tabel ringkas** (`ReportTable`): "Kunjungan per dokter", "Kunjungan per cabang", dan "Tindakan terbanyak" (hanya bila `can_view_treatments` benar). Grid dua kolom mulai 768 px; tiga kolom mulai 1280 px bila ada Tindakan terbanyak (`:200–240`). Bila ada kunjungan yang tindakannya hanya ditulis bebas, tabel Tindakan terbanyak memuat satu baris paling akhir "Ditulis bebas (dari teks bebas, belum sah)" dengan jumlahnya; baris lain tanpa penanda.

Tidak ada grafik. Kartu memakai latar muted tanpa ikon dan tanpa sparkline (`index.tsx:246`).

### 2.2 Audit log (`admin/audit-log`)

Dari atas ke bawah (`audit-log.tsx:71–134`):
1. **Header:** h1 "Audit log" hanya mulai 1024 px, tanpa tombol utama; di bawahnya kalimat lingkup (`AuditLogScopeNote`) bila bukan lingkup semua.
2. **Bar atas** (`DataTableToolbar`, `data-test` `audit-log-filters`): kolom cari "Pengguna", filter "Jenis log", rentang tanggal, Reset.
3. **Data Table** (`AuditLogTable`): kolom Waktu, Pengguna, Aksi, Objek, dan tombol Detail; baris bawah paginasi.
4. **Sheet detail** (`AuditLogSheet`): dibuka dari baris atau tombol Detail; baca-saja.

## 3. Komponen domain

Komponen umum (`DataTable`, `DataTableToolbar`, `DataTableFilterSelect`, `DateRangeFilter`, `Sheet`, `Table`, `Card`, `Alert`) milik [design/04-components/](../../design/04-components/README.md); bagian ini hanya mencatat komponen domain dan cara pakainya.

### 3.1 Laporan (`resources/js/components/reports/`)

| Komponen | Berkas | Tugas |
|---|---|---|
| `ReportFilters` | `report-filters.tsx` | Bar filter yang langsung diterapkan (tanpa tombol Terapkan) lewat `router.get` dengan `preserveScroll`, `preserveState`, `replace` (`:123–128`) |
| `reportQuery`, `reportsUrl`, `isManualRange` | `report-filters.tsx:60–100` | Membentuk query: mode rentang mengirim `date_from` + `date_to` tanpa `period`; mode periode mengirim `period` saja; nilai null ("Semua …") tidak dikirim. Rentang manual = URL halaman memuat `date_from` |
| `ReportExportMenu`, `exportUrl` | `report-export-menu.tsx` | Menu **Ekspor**: tombol utama (`data-test` `report-export`) membuka tiga tautan `<a href download>` (`report-export-pdf`, `report-export-xlsx`, `report-export-csv`); `href` = filter terpakai + `format` |
| `ReportTable` | `report-table.tsx` | Tabel dua kolom (nama, "Kunjungan") di kartu berjudul; selalu berbentuk tabel di semua lebar |

Perilaku:
- **Periode:** memilih Hari/Minggu/Bulan mengirim `period` saja (server menghitung hari, minggu, atau bulan ini); tombol rentang lalu menampilkan rentang dari server (`filters.date_from`/`date_to`). Memilih rentang atau pilihan cepat mengirim `date_from`/`date_to` tanpa `period`; segmen Periode lalu tidak punya pilihan aktif (`value=''`).
- **Rentang tanggal:** `DateRangeFilter` dengan `required` (tanpa "Hapus tanggal"), `maxDays` 366 (`REPORT_MAX_DAYS`, `:15`), zona waktu klinik dari `usePage().props.clinicTimezone`. Pilihan cepat dan kalender: [design/04-components/01-buttons-forms.md](../../design/04-components/01-buttons-forms.md).
- **Reset:** `DataTableToolbar` mengosongkan `period`, `date_from`, `date_to`, `branch_id`, `doctor_id`, `status`, `source` (`REPORT_FILTER_KEYS`, `:18–26`); halaman kembali ke Periode Minggu bawaan server.
- **Galat validasi GET:** tampil di bawah kontrol terkait (`errors.period`, `errors.date_from ?? errors.date_to`, `errors.branch_id`, `errors.doctor_id`, `errors.status`, `errors.source`).
- **Ekspor:** respons berkas, bukan kunjungan Inertia; tautan memakai atribut `download`.
- **Kartu angka:** `Card` dengan `data-test` `report-count-{key}` dan nilai `report-count-{key}-value` untuk tujuh kartu pendaftaran dan pasien; kartu kelompok "Waktu praktik" memakai `report-time-average_exam_minutes`, `report-time-after_hours_exams`, `report-time-marked_sessions`, dan `report-time-average_delay_minutes` dengan nilai `…-value` (awalan `report-count-` tidak dipakai di sana). Gaya kartu sama untuk ketiga kelompok. Angka `tabular-nums`, pemisah ribuan titik (`toLocaleString('id-ID')`, `index.tsx:85,127,138,143`). Server mengirim bilangan bulat; layar tidak membulatkan lagi.
- **Tabel:** kolom nama menempel di kiri (`sticky left-0`), kolom "Kunjungan" rata kanan `tabular-nums`; bingkai `ui/table` adalah kontainer gulir; kepala tabel **tidak** menempel saat digulir vertikal (gagasan kepala menempel masih terbuka: [spec.md](spec.md) §8).

### 3.2 Audit log (`resources/js/components/admin/`)

| Komponen | Berkas | Tugas |
|---|---|---|
| `AuditLogFilters` | `audit-log-filters.tsx` | Filter "Jenis log" dan rentang tanggal (slot `filters` toolbar); langsung berlaku; mengirim `date_from`/`date_to` sebagai pasangan; semua perubahan kembali ke halaman 1 dan membawa urutan serta jumlah baris |
| `AuditLogTable`, `auditLogColumns` | `audit-log-table.tsx`, `audit-log-columns.tsx` | Data Table tanpa kotak pilih; urut server pada Waktu (`time`) dan Pengguna (`causer`); klik baris atau tombol Detail membuka sheet |
| `AuditLogSheet` | `audit-log-sheet.tsx` | Sheet baca-saja tanpa footer dan tanpa tombol aksi; judul = `action_label`, deskripsi = `log_label` |
| `AuditLogDetail` | `audit-log-detail.tsx` | Isi sheet: Keterangan, Sebelum/Sesudah, Bagian yang berubah |
| `AuditLogScopeNote` | `audit-log-scope-note.tsx` | Kalimat lingkup pemirsa (§4.2) |
| `auditLogUrl`, `auditLogHasFilters`, `auditLogLabel` | `audit-log-options.ts` | URL dengan parameter terisi saja, penentu kalimat kosong, nama baris untuk pembaca layar |

Perilaku:
- Kolom cari "Pengguna" memakai kunci query `causer` (bukan `q`); kunci filter pilihan `log_name`, `date_from`, `date_to` (`audit-log-filters.tsx:13–16`). Kata cari, filter, urutan, dan jumlah baris dibaca dari URL.
- Fokus kembali ke tombol Detail baris itu saat sheet ditutup (`focusTrigger`, `audit-log.tsx:130–132`).
- Detail tidak pernah merender `before`/`after` untuk catatan `restricted`; server juga tidak mengirimnya (`audit-log-detail.tsx:152–153`).
- Nilai properti ditampilkan apa adanya dari server: teks (baris baru dipertahankan), angka polos, boolean "Ya"/"Tidak", kosong "—", larik sebagai daftar, objek sebagai daftar berlabel; tanggal ISO tidak diformat (`:12–66`). Label dari `property_labels`; kunci tanpa label tampil dengan nama mentah.
- Blok "Sebelum" memakai latar `bg-danger-soft`, "Sesudah" `bg-success-soft`, dengan label teks (status tidak hanya warna); token di [design/02-design-tokens.md](../../design/02-design-tokens.md).

### 3.3 Kelompok baru dan aksi WhatsApp baru

Keadaan kode sekarang: kelompok "Hak ubah rekam medis" tampil sebagai pilihan di filter "Jenis log" bagi pemirsa yang dulu melihat aksi delegasi di "Hak akses"; opsi filter datang dari server (`options.log_names`) sehingga tidak ada komponen baru. Label kelompok, aksi `update_audit_retention` ("Ubah masa simpan catatan aktivitas"), dan nama properti `log_name` ("Kelompok catatan") dan `retention` ("Masa simpan") sudah ada di `lang/id/audit-log.php`.

Aksi Antrean pesan WhatsApp tampil sebagai baris di kelompok "WhatsApp" dengan komponen yang sama, berlabel "Kirim sekarang pesan WhatsApp" (`send_whatsapp_message_now`) dan "Kirim ulang pesan WhatsApp" (`resend_whatsapp_message`) di `lang/id/audit-log.php` ([backend.md](backend.md) §8).

## 4. Teks UI khusus domain

Teks baku umum (Reset, "Baris per halaman", "Halaman x dari y", format tanggal) ada di [design/05-ux-writing.md](../../design/05-ux-writing.md). Teks di bawah milik domain ini.

### 4.1 Laporan

| Tempat | Teks | Sumber |
|---|---|---|
| Judul halaman, h1, breadcrumb | Laporan | `index.tsx:154,160,293` |
| Label segmen | Periode; Hari; Minggu; Bulan | `report-filters.tsx:49–53,145` |
| Tombol rentang | label "Tanggal" (pemicu "Tanggal: …"); teks pilihan cepat dari komponen rentang | `report-filters.tsx:187` |
| Filter pilihan | Cabang (Semua cabang), Dokter (Semua dokter), Status (Semua status), Sumber (Semua sumber) | `report-filters.tsx:211–265` |
| Kelompok kartu | Pendaftaran; Pasien; Waktu praktik | `index.tsx:182,188,195` |
| Kartu | Terdaftar; Selesai; Dibatalkan; Terlambat; Tidak Hadir; Pasien baru; Kunjungan ulang | `index.tsx:64–74` |
| Kartu waktu praktik | Rata-rata lama pemeriksaan (nilai "{n} menit", mis. "24 menit", "1.234 menit"; "—" bila tidak ada pemeriksaan selesai); Diperiksa setelah jam praktik (bilangan, "0" bila tidak ada); Sesi jadwal mundur (bilangan, "0" bila tidak ada); Rata-rata jadwal mundur (nilai "{n} menit", mis. "28 menit"; "—" bila tidak ada sesi bertanda) | `index.tsx:76–85,129–150` |
| Judul tabel | Kunjungan per dokter; Kunjungan per cabang; Tindakan terbanyak | `index.tsx:208,220,233` |
| Kepala kolom | Dokter / Cabang / Tindakan; Kunjungan | `index.tsx:210,222,234`, `report-table.tsx:63` |
| Catatan tabel kunjungan | Dihitung dari kunjungan yang selesai. | `index.tsx:87` |
| Kalimat kosong tabel kunjungan | Belum ada kunjungan selesai pada rentang ini. | `index.tsx:88` |
| Kalimat kosong Tindakan terbanyak | Tidak ada data (hanya bila tidak ada tindakan maupun tulisan bebas) | `index.tsx:236` |
| Baris kunjungan bertulisan bebas | Ditulis bebas (dari teks bebas, belum sah) | `index.tsx:81`, `lang/id/reports.php` `free_text_treatments` |
| Menu ekspor | Ekspor; Ekspor PDF; Ekspor Excel (XLSX); Ekspor CSV | `report-export-menu.tsx:16–20,58` |

- Kartu **Terlambat** menampilkan `ever_late`: pendaftaran yang pernah berstatus Terlambat dalam rentang, dihitung sekali walau kini selesai atau batal. Arti kartu dan label tetap seperti kode sekarang.
- Empat angka keterlambatan ([spec.md](spec.md) §4.1) tampil sebagai kelompok kartu ketiga "Waktu praktik" dan di empat baris Ringkasan berkas ekspor dengan teks yang sama, dalam urutan Rata-rata lama pemeriksaan, Diperiksa setelah jam praktik, Sesi jadwal mundur, Rata-rata jadwal mundur. Rata-rata lama pemeriksaan dan rata-rata jadwal mundur dalam menit bulat dibulatkan setengah ke atas oleh server ("24 menit", "28 menit"), "—" bila tidak ada data; dua angka lain bilangan ("0" bila tidak ada). Angka sederhana tanpa grafik, tanpa ikon, tanpa tooltip; alasan, catatan, dan pelaku tanda jadwal mundur tidak pernah tampil di halaman maupun berkas.
- Label kartu "Terdaftar" menghitung enam status yang memakan kuota selain Menunggu Persetujuan ([spec.md](spec.md) §4.1).
- Angka "Tindakan terbanyak" berasal dari bank tindakan ([spec.md](spec.md) §4.1). Hanya baris "Ditulis bebas (dari teks bebas, belum sah)" di layar dan berkas ekspor yang memuat penanda itu; judul tetap "Tindakan terbanyak", tanpa kalimat penjelas atau tooltip, dan isi tulisannya tidak pernah tampil.
- Berkas ekspor memakai label yang sama dengan layar; teks berkas di `lang/id/reports.php` (judul "Laporan Operasional", "Dokumen internal klinik", bagian Filter, Ringkasan, dan seterusnya).
- Aturan penulisan "Ekspor" (hasil yang dibuat sistem) dan "Unduh" (berkas yang sudah ada): [design/05-ux-writing.md](../../design/05-ux-writing.md).

### 4.2 Audit log

| Tempat | Teks | Sumber |
|---|---|---|
| Judul halaman, h1, breadcrumb | Audit log | `audit-log.tsx:69,75,141` |
| Kolom cari | Label "Pengguna"; placeholder "Nama pengguna" | `audit-log.tsx:90–91` |
| Filter | Jenis log (Semua jenis log); Tanggal | `audit-log-filters.tsx:56–57,66` |
| Kepala kolom | Waktu; Pengguna; Aksi; Objek | `audit-log-columns.tsx:59,69,79,88` |
| Pelaku kosong | Tanpa pengguna (tamu) | `audit-log-columns.tsx:18`, `audit-log-sheet.tsx:85` |
| Objek | "{jenis objek} #{ID}" atau — | `audit-log-columns.tsx:90–92` |
| Tombol baris | Detail; nama aksesibel "Lihat detail {aksi}, {waktu}" | `audit-log-columns.tsx:47,44` |
| Label paginasi | Halaman daftar catatan audit | `audit-log-table.tsx:41` |
| Kosong, ada filter | Tidak ada catatan yang cocok. Periksa filter atau pilih Semua jenis log. | `audit-log.tsx:115` |
| Kosong, tanpa filter | Belum ada catatan audit. | `audit-log.tsx:116` |
| Sheet: baris | Waktu (zona klinik dengan singkatan zona); Pengguna; Objek | `audit-log-sheet.tsx:74–101` |
| Sheet: catatan pembatasan | Isi klinis tetap butuh izin eksplisit. Halaman ini hanya menampilkan siapa, kapan, dan apa yang dilakukan. | `audit-log-detail.tsx:163–164` |
| Sheet: bagian | Keterangan; Sebelum; Sesudah; Bagian yang berubah | `audit-log-detail.tsx:171,183,192,205` |
| Sheet: tanpa isi | Tidak ada rincian tambahan. | `audit-log-detail.tsx:222` |

Kalimat lingkup (`AuditLogScopeNote`, `audit-log-scope-note.tsx:15–60`; teks bantu muted, tanpa kontrol; tidak tampil untuk lingkup semua):

| Lingkup | Kalimat |
|---|---|
| Admin cabang | Menampilkan catatan yang berkaitan dengan cabang Anda. |
| Dokter | Menampilkan riwayat perubahan praktik Anda, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis. (bagian "termasuk …" hanya bila server mengirim catatan medis, yaitu dokter berprofil) |
| Asisten | Menampilkan riwayat perubahan praktik dokter yang Anda bantu. |
| Dokter + asisten | Menampilkan riwayat perubahan praktik Anda dan praktik dokter yang Anda bantu[, termasuk …]. |
| Admin + dokter/asisten | Menampilkan catatan yang berkaitan dengan cabang Anda dan riwayat perubahan praktik Anda (atau "… praktik dokter yang Anda bantu"; bila kedua peran: "…, riwayat perubahan praktik Anda, dan praktik dokter yang Anda bantu")[, termasuk …]. |

Label kelompok log, aksi, objek, dan properti yang tampil dari server: `lang/id/audit-log.php` (kelompok `:33–50`, aksi `:51–126`, objek `:128–149`, properti `:150–235`); tabel kelompok: [spec.md](spec.md) §6.1.

## 5. Keadaan

| Keadaan | Laporan | Audit log |
|---|---|---|
| Memuat | Navigasi Inertia penuh; tidak ada skeleton khusus; filter memakai `preserveState` sehingga bar tidak hilang saat memuat | Sama; kolom cari, filter, dan tabel tetap di tempat |
| Kosong | Kartu angka tampil "0" (nol yang nyata), kecuali "Rata-rata lama pemeriksaan" dan "Rata-rata jadwal mundur" yang tampil "—" karena tidak ada data untuk dirata-ratakan; tabel dan judul tetap tampil, satu baris isi memuat kalimat kosong (`{testId}-empty`) yang menjangkau kedua kolom (`report-table.tsx:68–82`) | Kalimat kosong di dalam tabel (`data-test` `audit-log-empty`); dua versi bergantung ada tidaknya filter aktif (§4.2) |
| Galat validasi | Pesan 422 di bawah kontrol terkait (mis. tanggal akhir sebelum tanggal mulai, rentang lebih dari 366 hari) | Pesan 422 di bawah kontrol terkait (mis. tanggal akhir sebelum tanggal mulai, jenis log di luar lingkup) |
| Tanpa izin | 403 (halaman galat bahasa Indonesia, [04-security-privacy.md](../../04-security-privacy.md)) | 403; Admin tanpa cabang 403 |
| Di luar lingkup | 404 untuk `doctor_id`/`branch_id` di luar lingkup | Jenis log di luar lingkup ditolak 422 (nilai tidak ditawarkan di pilihan) |
| Tindakan tanpa hak | Bagian "Tindakan terbanyak" tidak dirender sama sekali bila `can_view_treatments` salah (Admin tanpa peran dokter atau asisten) | Isi klinis disembunyikan; catatan pembatasan di sheet |
| Data basi | Halaman statis; tidak ada polling dan tidak ada tanda "terakhir diperbarui" | Sama |

Laporan dan audit log tidak ter-poll; data diperbarui lewat navigasi atau perubahan filter.

## 6. Responsif (390/768/1440)

Diverifikasi Browser test ([tests.md](tests.md) §2): tanpa scroll horizontal di 390, 768, dan 1440; satu h1 yang terlihat.

**Laporan**
- **390 px:** h1 di top bar; menu Ekspor satu baris selebar penuh setinggi 44 px (`h-11 w-full`); tinggi kontrol filter dan segmen minimal 44 px; keempat filter pilihan selebar penuh satu per baris (pembungkus `grid basis-full gap-3 md:contents`, `report-filters.tsx:207`) agar "Label: Semua" tidak terpotong; kartu dua kolom, kartu ganjil terakhir selebar penuh (kelompok "Waktu praktik" empat kartu dalam dua baris dua kolom, kartu sebaris sama tinggi, label boleh dua baris); tabel tetap tabel (bukan daftar dua baris), bergulir di bingkainya dengan kolom pertama menempel.
- **768 px:** Ekspor di kanan (`md:w-auto md:h-10`); pembungkus filter menjadi `contents` sehingga tata letak bar tidak berubah; kartu Pendaftaran lima kolom; kelompok Waktu praktik empat kolom di baris sendiri; tabel dua kolom.
- **390 dan 768 px:** bila label kartu angka membungkus menjadi dua baris, angkanya turun sehingga angka antarkartu sebaris boleh tidak sejajar.
- **1440 px:** h1 di halaman, Ekspor sebaris dengan h1 di kanan; bar filter terukur dua baris; kartu Pendaftaran dan Pasien satu baris (5:2), kelompok Waktu praktik satu baris di bawahnya; tiga tabel sebaris bila ada Tindakan terbanyak (mulai 1280 px).
- Bar atas membungkus otomatis (`flex flex-wrap`, `data-table-toolbar.tsx:97`). Aturan "satu baris hanya mulai 1536 px" tidak ada sebagai kelas khusus dan tidak diuji; yang diuji adalah dua baris di 1440 px. [VERIFIKASI] perilaku di ≥ 1536 px tidak diukur.
- Kontrol memakai target sentuh ≥ 44 px di ponsel dan ≥ 40 px dari 768 px (uji).

**Audit log**
- **390 px:** Data Table menjadi daftar tiga kolom grid: baris 1 aksi + tombol Detail, baris 2 objek, baris 3 waktu · pengguna (`audit-log-table.tsx:10`, `audit-log-columns.tsx:56–106`); sheet muncul dari bawah selebar dan setinggi layar (`h-svh`, `audit-log-sheet.tsx:53–58`).
- **768 px dan 1440 px:** tabel penuh; sheet dari kanan selebar penuh sampai batas `sm:max-w-110`.
- Tombol Detail setinggi 44 px di ponsel, 32 px dari 768 px (`h-11 md:h-8`).
- Fokus keyboard terlihat pada tombol urut dan tombol Detail; Enter pada baris membuka sheet, penutupan sheet mengembalikan fokus ([tests.md](tests.md) §2).
