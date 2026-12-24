# 10-reports-audit — Test

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: test apa yang membuktikan laporan operasional dan audit log, di berkas mana, dan test apa yang wajib ada untuk keputusan yang belum di kode. |
| Sumber kebenaran | `tests/Feature/Reports/`, `tests/Feature/Admin/` (berkas audit log), `tests/Feature/Access/`, `tests/Browser/`, `resources/js/**/*.test.tsx` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) · [backend.md](backend.md) · [data.md](data.md) · [ui.md](ui.md) · [06-testing.md](../../06-testing.md) §Konvensi, §Pola Browser · [09-open-items.md](../../09-open-items.md) |

Tanda: **Disetujui, belum di kode** = keputusan user sudah ada, kode dan test belum ditulis. Harapannya ada di §3 (bagian "Harapan test untuk pekerjaan kode yang disetujui, belum di kode") dan diambil dari keputusan, bukan dari perilaku kode.

Aturan umum penulisan dan cara menjalankan test (TDD, test merah dulu, test ringan di Mac dan suite penuh di CI): [06-testing.md](../../06-testing.md). Dokumen ini tidak mengulangnya.

## 1. TC PRD → berkas test

### 1.1 Laporan operasional

| Kebutuhan | Yang dibuktikan | Berkas test |
|---|---|---|
| TC-04, REPORT-04 | Terdaftar memakai enam status, "pernah terlambat" dihitung sekali walau kini selesai atau batal; jumlah query agregat tetap saat data bertambah | `tests/Feature/Reports/OperationalReportTest.php:95`, `:413` |
| REPORT-01 | Hasil kosong punya kontrak lengkap, sembilan status berlabel, angka nol | `OperationalReportTest.php:78` |
| REPORT-05 | Pasien baru dan ulang memakai kunjungan selesai seluruh klinik; tabel kunjungan hanya `completed`, urut jumlah lalu ID | `OperationalReportTest.php:118`, `:141` |
| REPORT-02, TC-35 | Tujuh hari dan bulan konsisten untuk angka yang dapat dijumlah; batas kalender zona klinik (awal inklusif, akhir eksklusif); periode bawaan Minggu ini Senin–Minggu; `period` saja memilih rentang bawaan, rentang manual dipakai persis | `OperationalReportTest.php:165`, `:191`; `tests/Feature/Reports/ReportPageTest.php:77`, `:87` |
| REPORT-03 | Setiap filter berlaku ke seluruh angka, tabel pasien, dan tindakan; rentang 366 hari kalender diterima, 367 hari 422 pada `date_to`; validasi tanggal, `period`, enum, dan ID memberi 422 pada key query | `OperationalReportTest.php:207`; `ReportPageTest.php:101`, `:107`, `:123` |
| REPORT-07 | Pilihan bank tindakan dihitung per nama terbaru (nama sama dari dua cabang digabung, tindakan nonaktif tetap, pilihan yang dilepas tidak, satu kunjungan sekali per nama), sepuluh teratas, urutan stabil; kunjungan berteks bebas saja dihitung di satu baris paling akhir tanpa isinya; "Tidak ada data" bila keduanya kosong | `OperationalReportTest.php:234`, `:248`, `:261`, `:275`, `:282`, `:298`, `:316`; `ReportPageTest.php:204`; `ReportExportTest.php:252`, `:276`; `resources/js/pages/staff/reports/index.test.tsx:320`, `:349`, `:359`, `:365` |
| REPORT-08, TC-36 | Tamu ke login; pasien dan `reports.view` dicabut 403; filter dokter atau cabang di luar lingkup, silang, atau hilang 404; Superadmin hanya 404 untuk ID yang tidak ada; pencabutan penugasan berlaku langsung; `reports.view` wajib termasuk Superadmin | `ReportPageTest.php:51`, `:70`, `:129`, `:142`; `OperationalReportTest.php:360`, `:403` |
| REPORT-08, REPORT-10 | Angka operasional tidak memberi akses tindakan tanpa lingkup dan izin klinis; Superadmin menerima angka beserta tindakan, dan tanpa tindakan bila izin baca klinisnya dicabut | `OperationalReportTest.php:388`; `ReportPageTest.php:193` |
| REPORT-08 (Admin cabang) | Admin cabang hanya melihat dan mengekspor praktik cabangnya; cabang atau dokter cabang lain 404; Admin tanpa cabang 403 | `tests/Feature/Access/AdminBranchWorkAreasTest.php:189–201`; `tests/Feature/Access/AdminWithoutBranchGateTest.php:34` |
| Waktu praktik | Contoh spesifikasi (20 dan 27 menit selesai, satu berjalan sedetik setelah sesi 09.00–12.00) memberi 24 menit dan 1; pembulatan setengah ke atas (23 menit 29 detik jadi 23, 23 menit 30 detik jadi 24); tanpa kunjungan selesai rata-rata `null`; batas `started_at` tepat pada `ends_at` tidak dihitung, sedetik sesudahnya dihitung; dihitung per pemeriksaan (satu pasien dua pemeriksaan dua hitungan); rentang awal inklusif akhir eksklusif zona klinik; filter dokter, cabang, status, sumber; lingkup asisten dan pencabutan penugasan; tujuh angka, `ever_late`, status, dan tabel kunjungan tidak berubah oleh data pemeriksaan | `OperationalReportTest.php:440`, `:451`, `:461`, `:475`, `:488`, `:497`, `:508`, `:533`, `:545`; props: `ReportPageTest.php:233` |
| Jadwal mundur | Contoh spesifikasi (sesi A 20→40→30, B 15 lalu dihapus, C 30/dihapus/10, D tanpa tanda) memberi 3 sesi dan "28 menit"; pembulatan setengah ke atas (22,5 jadi 23, 22,33 jadi 22); tanpa data 0 dan `null`; rentang menurut tanggal sesi (awal inklusif, akhir eksklusif); satu sesi lima pendaftaran dihitung sekali; sesi bertanda yang dibatalkan tetap dihitung; filter dokter, cabang, status, sumber (termasuk Walk-in) dan sesi tanpa pendaftaran; tanda yang salah (60 lalu 10) dihitung 60 dan sesi yang dipindah hari mengikuti tanggal barunya; lingkup asisten dan Admin cabang; angka lain tidak berubah oleh riwayat; kontrak hasil hanya bertambah `session_delays`; props: `ReportPageTest.php:242` | `OperationalReportTest.php:565`, `:582`, `:593`, `:601`, `:611`, `:621`, `:627`, `:652`, `:663`, `:678`, `:694` |
| Kontrak props | Props persis `filters`, `report` (termasuk `practice_time` dan `session_delays`), `options`; hasil lewat Resource whitelist tanpa identitas atau catatan klinis; pilihan dokter dan cabang hanya dalam lingkup | `ReportPageTest.php:149`, `:170`, `:218` |
| REPORT-06, TC-35 | Tiga format mengunduh berkas bernama rentang dengan tipe isi tepat dan tanpa cache; CSV bertitik koma dan BOM, XLSX berisi tabel sama dengan CSV, PDF memakai bagian dan catatan yang sama; angka dan filter sama dengan Action | `tests/Feature/Reports/ReportExportTest.php:131`, `:146`, `:160`, `:169`, `:184`, `:192`, `:205` |
| Waktu praktik di ekspor | Dua baris Ringkasan setelah "Kunjungan ulang" di CSV, XLSX (jumlah bilangan, rata-rata teks "60 menit"), dan PDF; rata-rata 1000 menit atau lebih "1.234 menit"; "—" bila tanpa data; "24 menit" dan "—" jatuh di sel `td.number` (rata kanan) di PDF | `ReportExportTest.php:426`, `:436`, `:450`; baris fixture di `$this->expected` |
| Jadwal mundur di ekspor | Dua baris Ringkasan sesudah "Diperiksa setelah jam praktik" di CSV, XLSX (jumlah bilangan, rata-rata teks "28 menit"), dan PDF; "1.234 menit" untuk 1000 menit atau lebih; "0" dan "—" tanpa data, di sel `td.number` di PDF; catatan tanda tidak ada di berkas | `ReportExportTest.php:462`, `:490`, `:504`; baris fixture di `$this->expected` |
| REPORT-10 | Tindakan terbanyak hanya bagi yang melihatnya di layar; berkas dan log tidak memuat kolom klinis selain nama tindakan agregat; sel teks diawali `=`, `+`, `-`, `@` diberi awalan kutip | `ReportExportTest.php:215`, `:235`, `:405` |
| REPORT-10, NFR-15 | Setiap unduhan menulis satu baris log `reports` tanpa subjek, isi laporan, atau data pasien; gagal menulis log menggagalkan permintaan tanpa berkas dan tanpa log tersisa; ekspor GET tidak mengubah data operasional | `ReportExportTest.php:293`, `:312`, `:327` |
| Izin ekspor | Tanpa `reports.export` 403 walau punya `reports.view`, sebelum validasi dan tanpa log; `reports.view` dicabut 403 walau `reports.export` ada; format kosong atau tak dikenal dan filter tak sah 422; di luar lingkup 404 dan 422 lebih dulu | `ReportExportTest.php:335`, `:347`, `:356`, `:363`, `:383`, `:394` |
| Menu Ekspor | Menu mengikuti izin: `reports.export` ada di `auth.user.permissions` bila dimiliki dan tidak bila dicabut, halaman tetap 200 | `ReportPageTest.php:61` |

### 1.2 Audit log

| Kebutuhan | Yang dibuktikan | Berkas test |
|---|---|---|
| OPS-05, TC-36 | Tamu ke login; pasien dan Admin tanpa cabang 403; Superadmin boleh; izin Superadmin dicabut 403 tanpa bypass role; dokter dan asisten boleh dengan lingkup praktik | `tests/Feature/Admin/AuditLogTest.php:38`, `:52`; `AuditLogPracticeScopeTest.php:170` |
| OPS-05 | Halaman baca-saja: satu route GET, ubah dan hapus 405, tidak ada detail berparameter, membuka halaman tidak menulis log | `AuditLogTest.php:63` |
| OPS-05 | Kontrak props: urut terbaru (`created_at`, lalu `id`), bentuk baris, `filters`, `logs.meta`, opsi jenis log; `logs` berbentuk `{data, meta, links}` | `AuditLogTest.php:83`, `:114`, `:222` |
| OPS-05 | Filter jenis log, pengguna (potongan nama, tanpa huruf besar-kecil, `%` dan `_` literal, anonim tidak ikut), rentang tanggal zona klinik, kombinasi AND; parameter tak valid 422 per key; rentang sangat panjang diterima | `AuditLogTest.php:119`, `:128`, `:145`, `:159`, `:170`, `:187` |
| OPS-05 | Paginasi 10 per halaman dengan filter terbawa; `per_page` pilihan dipakai, di luar pilihan jatuh ke 10 | `AuditLogTest.php:191`, `:206`; `AuditLogSortTest.php:114` |
| OPS-05 | Urut Waktu dan Pengguna menaik dan menurun; waktu kembar berakhir pada urutan bawaan; kolom di luar whitelist dan arah tak valid 422; urutan tidak membuka baris lintas cabang | `tests/Feature/Admin/AuditLogSortTest.php:39`, `:50`, `:64`, `:80`, `:87` |
| NFR-15, OPS-05 | Log klinis dan data pribadi hanya metadata: nilai tidak pernah ada di props; tetap tersembunyi walau pemegang punya izin klinis; `password`, OTP, token, kode, dan hash tidak pernah tampil | `AuditLogTest.php:313`, `:322`, `:447` |
| OPS-05 | Detail non-klinis menampilkan sebelum dan sesudah serta properti whitelist; pelaku dari akun tanpa HP dan role; objek hanya tipe berlabel dan ID | `AuditLogTest.php:413`, `:471` |
| OPS-05 | Setiap `description` literal dan setiap `log_name` yang ditulis aplikasi punya label Indonesia (mencegah aksi baru tampil tanpa label) | `AuditLogTest.php:499`, `:518` |

### 1.3 Frontend (Vitest)

| Area | Berkas test |
|---|---|
| Halaman laporan: judul, kartu, kelompok "Waktu praktik" (empat label berurutan, "24 menit", "28 menit", "—", "0", "1.234 menit", letak di bawah dua kelompok lain), tabel, keadaan kosong, tindakan tidak dirender tanpa `can_view_treatments`, menu Ekspor menurut izin | `resources/js/pages/staff/reports/index.test.tsx` |
| Filter laporan: Periode dan rentang saling meniadakan, filter pilihan, Reset, galat rentang di bawah tombol tanggal | `resources/js/components/reports/report-filters.test.tsx` |
| Menu Ekspor: tautan unduh = filter terpakai + format; null tidak dikirim | `resources/js/components/reports/report-export-menu.test.tsx` |
| Tabel laporan: tetap tabel di ponsel, kolom identitas menempel, angka rata kanan, kalimat kosong | `resources/js/components/reports/report-table.test.tsx` |
| Halaman audit log: judul, jumlah catatan, kalimat kosong tanpa dan dengan filter | `resources/js/pages/admin/audit-log.test.tsx` |
| Filter audit log: label dalam pemicu, jenis log, pilihan cepat tanggal, "Hapus tanggal", galat server, URL membawa urutan dan `per_page` | `resources/js/components/admin/audit-log-filters.test.tsx` |
| Tabel audit log: kepala kolom, baris, urut Waktu dan Pengguna dengan `aria-sort`, tombol Detail, tanpa aksi massal, paginasi, keadaan kosong, tampilan ponsel | `resources/js/components/admin/audit-log-table.test.tsx` |
| Lembar detail dan isi detail: zona waktu, tamu tanpa pelaku, hanya-baca, sebelum dan sesudah, tanpa `before`/`after` bagi log terbatas, nilai rahasia tidak ada di DOM | `resources/js/components/admin/audit-log-sheet.test.tsx`, `audit-log-detail.test.tsx` |
| Catatan lingkup: lingkup `all` tidak menampilkan apa pun | `resources/js/components/admin/audit-log-scope-note.test.tsx` |
| Pemilih tanggal dan toolbar yang dipakai bersama | `resources/js/components/date-range-filter.test.tsx`, `resources/js/components/data-table/data-table-toolbar.test.tsx` |
| Menu: Laporan dan Audit log per peran | `resources/js/components/app-sidebar-nested.test.tsx`, `app-sidebar.test.tsx` |

## 2. Test wajib keamanan/tampilan

Test ini tidak boleh dimatikan atau dilonggarkan agar hijau. Bila gagal, cari akarnya.

### 2.1 Keamanan dan privasi

| Risiko | Harapan | Berkas test |
|---|---|---|
| Nilai klinis atau identitas pasien bocor lewat audit log | Tidak pernah ada di props, di DOM, atau di respons; whitelist menolak secara bawaan; kunci `password`/`otp`/`token`/`secret`/`hash` dibuang di kedalaman berapa pun | `AuditLogTest.php:313`, `:322`, `:447`; `AuditLogFlowTest.php` (DOM) |
| Admin atau pihak lain melihat log medis | Admin tidak pernah melihat `medical-records` dan `medical-files`, juga bila ada baris penghubung (dua lapis) | `AuditLogBranchScopeTest.php:93` |
| Akses lintas lingkup lewat parameter | Filter dokter atau cabang di luar lingkup 404; filter `log_name` di luar kelompok yang boleh dilihat 422; urutan tidak membuka baris lain | `ReportPageTest.php:129`; `AuditLogBranchScopeTest.php:177`; `AuditLogSortTest.php:87` |
| Lingkup salah bila data peran tidak lengkap | Gagal-tertutup: nol baris | `AuditLogFailClosedTest.php` |
| Izin langsung membuka lingkup global | Lingkup ditentukan role; akun tanpa role petugas yang memegang `audit-log.view` mendapat 403 dan lingkupnya kosong (§3, bagian "Hak hanya dari role") | `AuditLogPracticeScopeTest.php` ("pemegang izin tanpa role 403"), `AuditLogTest.php`, `Feature/Access/SuperadminRoleGateTest.php` |
| Ekspor membocorkan kolom sensitif | Berkas dan log tanpa identitas atau catatan klinis; bagian tindakan hanya bagi pemegang hak baca klinis; satu baris log per unduhan tanpa isi laporan | `ReportExportTest.php:215`, `:235`, `:293` |
| Injeksi rumus lewat sel CSV/XLSX | Sel diawali `=`, `+`, `-`, `@` diberi awalan kutip | `ReportExportTest.php:405` |
| Ekspor tanpa jejak | Gagal menulis log menggagalkan permintaan tanpa berkas | `ReportExportTest.php:312` |
| Jejak medis hilang saat pembersihan | `medical-records` dan `medical-files` tidak terhapus oleh pembersihan terjadwal maupun manual | `CleanAuditLogsTest.php:67`, `:79` |
| IDOR pada route berparameter | Route laporan dan audit log tidak berparameter ID; ID dokter dan cabang hanya lewat filter query yang diperiksa lingkup | `ReportPageTest.php:129`; `AuditLogTest.php:63` |
| Audit log dapat diubah dari aplikasi | Hanya satu route GET; ubah dan hapus 405 | `AuditLogTest.php:63` |

### 2.2 Lingkup lihat per cabang dan praktik, penulisan catatan

| Kebutuhan | Yang dibuktikan | Berkas test |
|---|---|---|
| OPS-05 (Admin cabang) | Admin hanya melihat catatan operasional cabangnya; tidak pernah `medical-*`; login, ganti password, dan OTP pengguna tidak tampil; aksi `auth` petugas hanya dua; catatan multi-cabang tampil di tiap cabang terkait dengan detail terbatas ke cabang pemirsa; opsi filter jenis log hanya jenis cabang; jenis di luar cabang 422 | `tests/Feature/Admin/AuditLogBranchScopeTest.php:64`, `:93`, `:102`, `:119`, `:131`, `:150`, `:167`, `:177` |
| OPS-05 (dokter dan asisten) | Dokter melihat praktik sendiri di semua cabang praktiknya, bukan dokter lain; `medical-*` hanya kunjungan yang ia tangani; asisten hanya penugasan aktif, hilang setelah dicabut, tidak pernah `medical-*`; akun ganda = gabungan; izin langsung tidak menjadikan global | `tests/Feature/Admin/AuditLogPracticeScopeTest.php:184`, `:190`, `:206`, `:252`, `:262`, `:273`, `:280`, `:299`, `:315`, `:355` |
| OPS-05 (gagal-tertutup) | Dokter tanpa profil, asisten tanpa penugasan aktif, dan Admin tanpa cabang melihat kosong, tanpa akses `medical-*` | `tests/Feature/Admin/AuditLogFailClosedTest.php:61`, `:71`, `:78`, `:89` |
| OPS-05 (pasien sebagai objek) | Reset password dan akun sementara berobjek pasien dipetakan ke cabang pelaku saat ditulis; akun ganda = gabungan, Superadmin tanpa cabang; Admin cabang A melihat, Admin B tidak; dokter dan asisten tidak melihat; catatan lama tanpa baris tetap tidak tampil bagi Admin | `tests/Feature/Admin/AuditLogPatientTargetBranchTest.php:91`, `:99`, `:113`, `:138`, `:154`, `:173`, `:181` |
| OPS-05 | Config memasang penulis kustom; baris penghubung cabang dan praktik ditulis oleh penulis log (bila dipanggil di dalam transaksi, rollback membatalkan keduanya); penentu murni satu sumber untuk tulis dan isi ulang; isi ulang idempoten dan hanya jenis yang cabangnya pasti | `tests/Feature/Admin/ActivityLogBranchesTest.php:67`, `:189`, `:201`, `:223`, `:251`; `tests/Feature/Admin/ActivityLogPracticesTest.php:108`, `:114`, `:126`, `:143` |
| OPS-05 | Penentu cabang per jenis: lingkup tulis, properti, pendaftaran, cabang aktif dokter, asisten, Admin; log di luar jenis cabang dan `medical-*` tidak pernah diberi baris | `ActivityLogBranchesTest.php:77`, `:83`, `:90`, `:96`, `:105`, `:125`, `:135`, `:148`, `:159`, `:170`, `:182` |

### 2.3 Tampilan (Browser, 390/768/1440)

| Berkas | Yang dibuktikan |
|---|---|
| `tests/Browser/StaffReportsIndexTest.php` | Filter langsung diterapkan dan mengubah angka sesuai laporan; Periode dan rentang tanggal mengirim parameter yang benar; keyboard saja (Tab, panah, Enter); 390/768/1440 tanpa scroll horizontal, satu `h1`, kontrol ≥ 44 px di ponsel; kelompok "Waktu praktik" di bawah dua kelompok lain, empat kartu (dua baris di 390 px, satu baris di 768 dan 1440 px) sama tinggi per baris, angka sama dengan Action, tanpa teks terpotong |
| `tests/Browser/StaffReportsExportTest.php` | `href` tiga tautan unduh = filter terpakai + format dan mengikuti filter yang berubah; menu Ekspor lewat keyboard (buka, panah, Esc, fokus kembali); 390/768/1440 tanpa scroll horizontal, menu tetap di dalam layar |
| `tests/Browser/AuditLogFlowTest.php` | Cari nama pengguna mengubah URL dan daftar; identitas pasien dan nama berkas asli tidak pernah ada di DOM; tombol Detail, lembar, dan penutupan lewat keyboard; menu Administrasi per peran |
| `tests/Browser/AdminAuditLogFlowTest.php` | Audit log Admin di 390/768/1440 tanpa scroll horizontal |
| `tests/Browser/AuditLogDataTableFlowTest.php` | Urut dan Detail terjangkau di 390/768/1440 untuk Superadmin dan Admin; cincin fokus pada tombol urut dan Detail |
| `tests/Browser/AuditLogPracticeFlowTest.php` | Audit log dokter dan asisten di 390/768/1440 tanpa scroll horizontal; fokus keyboard ke menu dan filter |

## 3. Pola khusus domain

- **Pola bukti N+1.** Satu permintaan pemanasan (cache izin dimuat sekali, `UserAuditLogPaginationTest.php:25–27`), lalu jumlah query halaman kecil dibandingkan dengan halaman penuh; pemuatan malas dilarang saat test (`AuditLogSortTest.php:135`, "preventLazyLoading aktif"). Pola umum: [06-testing.md](../../06-testing.md) §Konvensi.
- **Tanpa N+1.** Laporan memakai sembilan `SELECT` agregat dengan jumlah query tetap saat data bertambah (`OperationalReportTest.php:413`). Audit log membuktikan jumlah query tetap saat catatan bertambah untuk Superadmin, Admin, dokter, dan asisten, dengan dan tanpa urut Pengguna, dengan pelaku dimuat batch (`AuditLogTest.php:532`; `AuditLogBranchScopeTest.php:214`; `AuditLogPracticeScopeTest.php:365`; `AuditLogSortTest.php:135`; `tests/Feature/Admin/UserAuditLogPaginationTest.php:87`).
- **Tanpa uji beban.** Folder `tests/Load/` tidak ada dan tidak ada skrip k6. Target performa rekap (REPORT-09, NFR-08, TC-31 bagian performa, TC-38) belum terbukti dan tidak diuji; jangan menulis bahwa target terpenuhi. Target dan jadwal pengukuran menunggu keputusan user ([OQ-112](../../09-open-items.md#oq-112); [spec.md](spec.md) §8).
- **Daftar kelompok dan label.** Test label (`AuditLogTest.php:499`, `:518`) gagal bila aplikasi menulis `description` atau `log_name` baru tanpa label di `lang/id/audit-log.php`. Menambah kelompok atau aksi baru berarti menambah label lebih dulu.
- **Zona waktu.** Fixture rentang tanggal memakai zona klinik (`config('clinic.timezone')`), bukan UTC. Batas awal inklusif dan akhir eksklusif diuji di `OperationalReportTest.php:191` dan `AuditLogTest.php:145`.
- **Berkas ekspor.** Isi CSV dan XLSX dibandingkan dengan hasil Action yang sama (`ReportExportTest.php:146`, `:160`); PDF diperiksa lewat view dan penanda isi, bukan piksel (`:169`, `:184`).
- **Selisih komentar kode.** Komentar di `resources/js/components/reports/report-filters.tsx:17` menyebut Reset "kembali ke Periode Hari", sedangkan perilaku yang diuji membuang parameter dan server memakai `week` (`report-filters.test.tsx:325`). Dokumen mengikuti perilaku yang diuji.
- **Jumlah kelompok.** Komentar di `resources/js/components/admin/audit-log-options.ts:42` menyebut 13 jenis log; test Admin dan Superadmin menyebut 16 (`AuditLogBranchScopeTest.php`) dan katalog di `lang/id/audit-log.php` memuat 16. Dokumen memakai 16.

### Pembersihan catatan audit dan masa simpan per kelompok

| Kebutuhan | Yang dibuktikan | Berkas test |
|---|---|---|
| Masa simpan bawaan | Catatan lebih tua dari 365 hari terhapus untuk dua belas kelompok yang dapat diatur dan `log_name` tak dikenal (dataset `CLEANABLE_LOG_NAMES`, tanpa `system-settings`); `log_name` kosong ikut 365 hari; tepat di batas dan lebih baru tetap | `tests/Feature/Admin/CleanAuditLogsTest.php` |
| Kelompok terkunci | `RETAINED_LOG_NAMES` memuat empat kelompok; `medical-records`, `medical-files`, `medical-edit-rights`, `system-settings` tidak pernah terhapus, termasuk saat peta di database memuat angka untuk mereka dan oleh perintah manual dengan argumen `log` atau `--days` | `CleanAuditLogsTest.php` |
| Masa simpan per kelompok | Tiap kelompok memakai nilainya sendiri (batas tepat N × 365 hari tetap); Selamanya (`null`) tidak terhapus; kelompok yang tidak ada di peta = 365 hari; `--days` hanya untuk `log_name` kosong atau tak dikenal; argumen `log` memakai pengaturan kelompok itu; jumlah terhapus pada keluaran perintah | `CleanAuditLogsTest.php` |
| Jadwal dan konfigurasi | Jadwal harian 03:00 zona klinik tanpa mutex; `clean_after_days = 365`; Action proyek terpasang | `CleanAuditLogsTest.php` |
| Cascade | Pembersihan menghapus baris penghubung lewat cascade FK tanpa yatim; log medis tetap | `ActivityLogBranchesTest.php` |
| Simpan masa simpan | Rute `PATCH admin/settings/audit-retention`: simpan satu kelompok, baris dibuat bila belum ada, pengubah tercatat, audit `update_audit_retention` whitelist, toast server; peta kelompok lain tidak berubah; nilai sama (termasuk bawaan) tanpa tulis dan tanpa audit; memperpendek (termasuk dari Selamanya) wajib `confirm_shorten`, memperpanjang tidak; kelompok terkunci dan `log_name` lain 422; nilai di luar pilihan (30, 365, 400, 0, pecahan, teks, boolean, array) 422; Admin, dokter, asisten, pasien, pemegang izin langsung, dan Superadmin tanpa izin 403; audit gagal membatalkan simpan; simpan tidak menghapus catatan; catatan perubahan tampil di halaman Audit log | `tests/Feature/Admin/AuditRetentionUpdateTest.php` |
| Nilai lama dari baris terkunci | Superadmin lain menyimpan di antara bacaan pertama dan kunci: memperpendek dari nilai yang baru itu tetap wajib `confirm_shorten` dan audit `before` memuat nilai baris terkunci; satu proses, pendengar query pada koneksi bawaan menulis dan commit lewat koneksi kedua tepat setelah SELECT pertama ke `system_settings` (suite Concurrency, tanpa transaksi pembungkus). Pengurai nilai tersimpan `AuditRetention::fromValue` diuji terpisah | `tests/Concurrency/AuditRetentionLockedReadTest.php`; `tests/Unit/Support/AuditRetentionTest.php` |
| Teks pesan galat | Pesan pilihan masa simpan yang tidak sah memuat pilihan dari `AuditRetention::YEARS` dengan teks tetap; `log_name` berspasi di tepi tidak diuji sebagai tak sah karena middleware `TrimStrings` memangkasnya menjadi nama yang sah | `tests/Feature/Admin/AuditRetentionMessageTest.php` |
| Rute lama simpan pengaturan | `PATCH admin/settings` tidak ada (405), jadi kunci `audit_retention` tidak dapat diubah lewat rute itu | `SystemSettingManagementTest.php` |
| Prop layar | `auditRetention` di `GET admin/settings`: 17 baris berurutan (16 kelompok, lalu `whatsapp-deliveries` "Pengiriman WhatsApp" tidak terkunci dengan perkiraan dari `whatsapp_delivery_attempts.created_at`, semua jenis), empat terkunci tanpa `estimates`, nilai tersimpan dibaca, `estimates` hanya pilihan yang lebih pendek dengan hitungan benar (tepat batas tidak dihitung), jumlah query tetap, hanya bidang whitelist, prop kuota tidak berubah | `tests/Feature/Admin/AuditRetentionPropsTest.php` |
| Pembersihan catatan pengiriman WhatsApp | `app:clean-whatsapp-delivery-attempts`: bawaan 1 tahun, batas tepat N × 365 hari dipertahankan (+1 detik terhapus), 2/5/10 tahun, Selamanya tidak menghapus, nilai tak sah dianggap bawaan, jenis `otp` dan `notification` sama-sama, `activity_log`, `otp_challenges`, `notifications`, dan `system_settings` tidak tersentuh, umur dihitung UTC, jadwal harian 03:00 zona klinik satu event terpisah dari `activitylog:clean`; `activitylog:clean` tidak menyentuh catatan pengiriman; filter Jenis log tetap 16 kelompok | `tests/Feature/Admin/CleanWhatsappDeliveryAttemptsTest.php`; penjaga di `CleanAuditLogsTest.php` dan `AuditLogTest.php`; pemilik [12-whatsapp-service/tests.md](../12-whatsapp-service/tests.md) §3.A |
| Kunci pengaturan | `SystemSettingKey` memuat `audit_retention`, `help_contact_phone`, dan `help_contact_hours` (kuota tidak lagi berkunci, D-624) | `tests/Unit/Enums/SystemSettingKeyTest.php` |
| Audit kuota per cabang | catatan `update_branch_session_quota` tampil di Audit log Superadmin (kelompok Pengaturan sistem, `branch_id`, `before`, `after`) dan tidak tampil di Admin cabang (D-625) | `tests/Feature/Admin/SystemSettingManagementTest.php` |

**Kelompok `medical-edit-rights`** ([spec.md](spec.md) §4.4, §6.1)

| Kebutuhan | Yang dibuktikan | Berkas test |
|---|---|---|
| Penulisan | Lima aksi delegasi (termasuk pencabutan berantai dari `revoke_assignment`) tercatat di `medical-edit-rights`; `revoke_assignment` tetap di `access` | `MedicalEditDelegationTest.php`, `MedicalEditDelegationRequestTest.php`, `RevokeAssignmentTest.php` (di `tests/Feature/Assistants/`) |
| Pemindahan catatan lama | Hanya `log_name` yang berubah; `revoke_assignment` dan aksi `access` lain tetap; tidak ada baris dihapus atau ditambah; baris penghubung tetap; idempoten; `down()` mengembalikan; berkas migrasi tanpa DELETE | `tests/Feature/Database/AuditLogGroupMigrationTest.php` |
| Visibilitas | Admin cabang melihat catatan cabangnya saja; dokter dan asisten melihat catatan praktiknya; kelompok tampil di filter Jenis log (16 jenis bagi Superadmin); bukan log medis untuk Admin; pemetaan cabang dan praktik sama seperti dulu di `access` | `AuditLogBranchScopeTest.php`, `AuditLogPracticeScopeTest.php`, `AuditLogFailClosedTest.php`, `AuditLogTest.php`, `ActivityLogBranchesTest.php`, `ActivityLogPracticesTest.php`, `TreatmentManagementTest.php` |

**Jenis gigi** ([spec.md](spec.md) §4.4; D-601)

| Kebutuhan | Yang dibuktikan | Berkas test |
|---|---|---|
| Penulisan dan isi tersembunyi | `update_patient_dentition` ditulis ke `medical-records`; isinya tersembunyi penuh di halaman Audit log (hanya metadata); Admin, dokter, dan asisten tetap tidak melihatnya, juga dengan baris penghubung (pertahanan lapis kedua) | `tests/Feature/Periodontal/PatientDentitionTest.php`, `AuditLogTest.php` |

### Angka keterlambatan di laporan

**Angka keterlambatan tambahan** ([spec.md](spec.md) §4.1). Keempat angka sudah ditulis dan hijau: dua angka waktu praktik (§1.1 "Waktu praktik") dan dua angka jadwal mundur (§1.1 "Jadwal mundur").
- Perhitungan dengan data contoh untuk keempat angka: jumlah sesi ditandai jadwal mundur; rata-rata menit jadwal mundur; rata-rata lama pemeriksaan; jumlah pemeriksaan yang dimulai setelah jam praktik selesai.
- Data contoh jadwal mundur (rentang 10–16 Nov 2036): sesi A dipasang 20, diubah 40, diubah 30; sesi B dipasang 15 lalu dihapus; sesi C dipasang 30, dihapus, dipasang 10; sesi D tidak pernah ditandai. Yang dihitung angka terbesar per sesi (A 40, B 15, C 30), jadi 3 sesi dan rata-rata (40+15+30)/3 = 28,33 yang tampil "28 menit"; bukan nilai terakhir atau rata-rata nilai.
- Pembulatan setengah ke atas (rata-rata 22,5 menjadi 23, 22,33 menjadi 22); tanpa sesi bertanda hitungan 0 dan rata-rata `null`; riwayat sesi di luar rentang tidak ikut.
- Rentang memakai tanggal sesi (awal inklusif, akhir eksklusif), bukan waktu tanda dibuat; sesi dengan lima pendaftaran dihitung sekali dan tidak membobot rata-rata; sesi bertanda yang dibatalkan tetap dihitung; tanda yang salah dan cepat dikoreksi (60 lalu 10) tetap dihitung 60; sesi yang dipindah hari mengikuti tanggal barunya.
- Filter dokter, cabang, status, dan sumber berlaku; sesi bertanda yang hanya berisi pendaftaran online tidak dihitung pada filter Walk-in; sesi tanpa pendaftaran tidak dihitung; asisten hanya melihat penugasan aktif dan pencabutan berlaku langsung; Admin cabang hanya cabangnya.
- Riwayat jadwal mundur tidak mengubah angka pendaftaran, `ever_late`, sembilan status, waktu praktik, dan tabel kunjungan; alasan, catatan, dan pelaku tanda tidak ada di hasil, props, maupun berkas ekspor.
- Lama pemeriksaan hanya dari kunjungan selesai (`finished_at` terisi); kunjungan yang belum selesai tidak ikut (ditulis).
- "Setelah jam praktik": pemeriksaan yang `started_at`-nya tepat di atas `ends_at` sesi dihitung, yang sebelum atau tepat pada `ends_at` tidak (ditulis).
- Angka mengikuti rentang dan filter yang sama dengan angka lain (cabang, dokter) dan lingkup lihat pemanggil; berkas ekspor memuat angka yang sama dengan layar.
- Kartu "Terlambat" (`ever_late`) tetap sama dengan sekarang.

### Harapan test untuk pekerjaan kode yang disetujui, belum di kode

Test ditulis lebih dulu dan merah, lalu kode mengikutinya. Harapan di bawah diambil dari keputusan, bukan dari perilaku kode. Layar dan validasi pengaturan masa simpan diuji di [11-admin-settings/tests.md](../11-admin-settings/tests.md).

**Audit aksi WhatsApp baru** ([spec.md](spec.md) §4.6)
- Setiap aksi tulis (sambung ulang, hubungkan, hapus sesi, dan membuka QR sesi yang perlu scan QR: sudah ada di `WhatsappSessionActionTest.php`; "Kirim sekarang" dan "Kirim ulang": sudah ada di `tests/Feature/Admin/WhatsappQueueSendNowTest.php` dan `WhatsappQueueResendTest.php`, dan labelnya di `WhatsappSessionActionTest.php`) menulis satu catatan di kelompok `whatsapp` dengan properti tanpa QR, nomor lengkap, isi pesan, URL, dan secret; status `connected` atau `not_configured` tidak menulis catatan.
- Pembacaan status dan antrean tidak menulis catatan.
- Test label di `AuditLogTest.php:499` memaksa label Indonesia untuk setiap aksi baru.

**Hak hanya dari role** ([spec.md](spec.md) §2)
- Akun tanpa izin `audit-log.view` mendapat 403 (tanpa izin → 403). Izin langsung per akun tidak ada, sehingga akun tanpa role tidak punya izin itu; bila izin itu tertinggal pada akun tanpa role admin, dokter, asisten, atau Superadmin, halaman audit tetap 403 dan lingkupnya kosong (D-581). Diuji di `AuditLogTest`, `AuditLogPracticeScopeTest`, `AuditLogBranchScopeTest`, `Feature/Admin/AuditLogAbilityTest` (ability `view-audit-log`, D-584), dan `Feature/Access/SuperadminRoleGateTest`.

**Angka tindakan** ([spec.md](spec.md) §4.1)
- Halaman dan ekspor memakai "dari teks bebas, belum sah" hanya pada baris "Ditulis bebas"; isi tulisan tindakan tidak ada di props, berkas, maupun log.

**Audit pembatalan sesi otomatis; riwayat jadwal mundur bukan catatan aktivitas** ([spec.md](spec.md) §4.7)
- Sudah ada (PK-26, D-687; `tests/Feature/Schedules/SchedulePatternReconciliationTest.php` dan `tests/Feature/Admin/BranchOpeningHoursSessionCancellationTest.php`): setiap sesi yang dibatalkan otomatis menulis satu catatan aktivitas dengan aktor (yang mengubah jadwal, jam buka, atau pengecualian), sesi yang dibatalkan, dan alasan; sesi yang tidak dibatalkan tidak menulis catatan.
- Riwayat jadwal mundur tidak menulis catatan aktivitas dan tidak terhapus oleh pembersihan catatan aktivitas, terjadwal maupun manual; test isi riwayat ada di [03-schedule-sessions/tests.md](../03-schedule-sessions/tests.md).

**Test keadaan kode sekarang**
- Test `ever_late` (`OperationalReportTest.php:95`), `update_late_tolerance` (`ActivityLogBranchesTest.php:125`), dan pasangan praktik cabang kosong (`ActivityLogPracticesTest.php:143`) menguji perilaku yang tetap berlaku; harapannya tidak berubah oleh aturan jadwal mundur.
