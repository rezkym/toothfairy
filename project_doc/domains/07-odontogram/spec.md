# 07-odontogram — spec

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa saja yang dicakup domain odontogram (odontogram per kunjungan, data periodontal, jenis gigi, katalog kondisi gigi), aturan bisnisnya, dan istilah serta enum miliknya. |
| Sumber kebenaran | `app/Actions/MedicalRecords/SaveOdontogram.php`, `app/Actions/Periodontal/`, `app/Actions/Admin/{Create,Update}ToothCondition.php`, `app/Policies/{VisitPolicy,ToothConditionPolicy}.php`, `app/Support/{OdontogramEntries,LatestOdontogram,ToothHistory,PeriodontalMeasurements,DentitionSuggestion,FdiTooth}.php`, `app/Enums/{ToothSurface,AdditionalToothSurface,PeriodontalSite,Dentition}.php`, `database/seeders/ToothConditionSeeder.php`, `resources/js/components/odontogram/` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [backend.md](backend.md) · [data.md](data.md) · [ui.md](ui.md) · [tests.md](tests.md) · [../06-clinical-records/spec.md](../06-clinical-records/spec.md) §4 Aturan bisnis (kunjungan, catatan medis, visibilitas, delegasi, permintaan perubahan, PDF) · [../02-access-organization/spec.md](../02-access-organization/spec.md) (role, permission, penugasan asisten) · [../../09-open-items.md](../../09-open-items.md) |

## 1. Batas domain

**Termasuk:**
- Odontogram per kunjungan: kondisi per gigi (nomor FDI) dan per permukaan, catatan singkat per entri, penggantian set lengkap, riwayat baris yang diganti.
- Kondisi terakhir pasien sebagai titik awal kunjungan berikutnya.
- Data periodontal per gigi per kunjungan (enam situs).
- Jenis gigi (Permanen, Susu, Campuran): pilihan manual per pasien dan saran dari umur.
- Katalog kondisi gigi (`tooth_conditions`) dan halaman admin `admin/tooth-conditions`.
- Komponen tampilan odontogram (grafik, layar detail gigi, panel probing, legenda, daftar entri) untuk staf dan versi hanya-baca untuk pasien: [ui.md](ui.md) §3.

**Tidak termasuk (ditautkan):**
| Hal | Pemilik |
|---|---|
| Kunjungan, catatan medis, visibilitas bagi pasien, delegasi hak edit, permintaan perubahan dan persetujuannya, diff odontogram di sheet permintaan, lampiran, PDF ringkasan kunjungan + odontogram, nomor RM, riwayat kunjungan | [06-clinical-records](../06-clinical-records/spec.md) |
| Identitas pasien (tanggal lahir untuk saran jenis gigi) | [01-auth-account](../01-auth-account/spec.md) |
| Role, permission, penugasan asisten (dokter + cabang) | [02-access-organization](../02-access-organization/spec.md) |
| Kelompok log audit, masa simpan, tampilan audit | [10-reports-audit](../10-reports-audit/spec.md) dan [04-security-privacy.md](../../04-security-privacy.md) §Audit |
| Token odontogram (warna, ukuran, kurva animasi) | [design/02-design-tokens-khusus.md](../../design/02-design-tokens-khusus.md) §13 Token odontogram |
| Item menu "Kondisi gigi" dan urutannya | [design/03-layout-navigation.md](../../design/03-layout-navigation.md) §Istilah navigasi |
| Seeder data demo (kunjungan Selesai) | [03-schedule-sessions/data.md](../03-schedule-sessions/data.md) §5 Seeder/factory terkait |

## 2. Peran yang terlibat

| Peran | Odontogram, periodontal, jenis gigi | Katalog kondisi gigi |
|---|---|---|
| Dokter pemilik kunjungan | Membaca; mengisi dan mengubah langsung (izin `medical-records.edit`). Tetap berlaku setelah kunjungan selesai atau praktik nonaktif. | Tidak. |
| Dokter lain yang pernah menangani pasien | Membaca kunjungan dan kondisi terakhir lintas dokter dan cabang (pembacaan dicatat); tidak dapat mengubah. | Tidak. |
| Asisten (pasangan dokter + cabang dari undangan) | Membaca dalam lingkupnya. Dengan delegasi berlaku yang memuat `odontogram`: menyimpan langsung (odontogram, periodontal, jenis gigi). Tanpa delegasi: mengajukan perubahan odontogram untuk disetujui dokter; periodontal dan jenis gigi tidak punya jalur pengajuan (§8). | Tidak. |
| Admin cabang | Tidak punya akses klinis (403). | Tidak (403). |
| Superadmin | Membaca semua kunjungan dan kondisi terakhir semua dokter dan cabang (pembacaan dicatat); tidak dapat mengubah. | Aturan disetujui: hanya Superadmin (§4.7). |
| Pasien | Hanya bagian yang ditandai terlihat oleh dokter, hanya-baca. | Tidak. |

Definisi peran, izin, dan lingkup asisten dimiliki [02-access-organization](../02-access-organization/spec.md); delegasi dan visibilitas dimiliki [06-clinical-records](../06-clinical-records/spec.md).

## 3. Kebutuhan

Kolom "diuji di" menaut ke [tests.md](tests.md).

| ID | Kebutuhan dan kriteria penerimaan | Keadaan di kode | Diuji di |
|---|---|---|---|
| ODONTO-01 | Penomoran gigi FDI (ISO 3950): permanen 11–18, 21–28, 31–38, 41–48 (32 gigi) dan susu 51–55, 61–65, 71–75, 81–85 (20 gigi). Jenis gigi dipilih Permanen, Susu, atau Campuran (Campuran menampilkan gigi permanen dan susu). Saran otomatis dari umur saat kunjungan; pilihan manual dokter disimpan per pasien dan menggantikan saran. Jenis gigi adalah bagian rekam medis: hanya dokter kunjungan atau asisten berdelegasi `odontogram` yang boleh memilihnya. | Ada. Aturan di §4.1 dan §4.6. | [tests.md](tests.md) §1 |
| ODONTO-02 | Setiap gigi dapat diberi kondisi dari daftar baku yang disetujui klinik (15 kondisi, §6.7); daftar dapat diubah lewat pengaturan tanpa mengubah kode. | Ada: halaman `admin/tooth-conditions`; aturan §4.7. | [tests.md](tests.md) §1, §2 |
| ODONTO-03 | Kondisi dapat dicatat per permukaan: Mesial, Distal, Oklusal/Insisal, Bukal/Labial, Lingual/Palatal; permukaan tambahan: Akar, Servikal bukal/labial, Servikal lingual/palatal, Kelas 4 mesial, Kelas 4 distal (kelas 4 hanya gigi depan, ditolak pada gigi belakang). Satu gigi dapat berkondisi berbeda pada permukaan berbeda. | Ada. §6.3 dan §6.4. | [tests.md](tests.md) §1 |
| ODONTO-04 | Odontogram melekat pada kunjungan; kondisi gigi terakhir pasien menjadi titik awal kunjungan berikutnya. Kriteria PRD: riwayat perubahan gigi dapat dibandingkan antarkunjungan. | Titik awal: ada (§4.2). Perbandingan riwayat satu gigi: tab "Riwayat" di panel kanan layar detail gigi (§4.12). Selain itu tampil daftar "Entri kunjungan ini" dan satu kondisi terakhir per pasangan gigi dan permukaan. | [tests.md](tests.md) §1 |
| ODONTO-05 | Setiap isian gigi dapat diberi catatan singkat dan dikaitkan dengan tindakan pada kunjungan itu. Kriteria diperjelas: catatan dan tindakan tersimpan bersama kunjungan. | Ada: catatan per entri (maks 255 karakter); kaitan ke tindakan lewat kunjungan (§4.1). Tidak ada hubungan per entri gigi ke tindakan tertentu. | [tests.md](tests.md) §1 |
| ODONTO-06 | Hak edit mengikuti aturan catatan medis: dokter langsung; asisten lewat delegasi atau persetujuan dokter. Perubahan tercatat di audit dengan nilai lama dan baru. | Ada. §4.3 dan §4.8. | [tests.md](tests.md) §1, §2 |
| ODONTO-07 | Odontogram tersembunyi dari portal pasien secara bawaan; dokter dapat menampilkannya. Pasien hanya melihat odontogram yang ditandai terlihat. | Ada. §4.4. | [tests.md](tests.md) §1, §2 |
| ODONTO-08 | Tampilan dapat dipakai di desktop dan tablet; di ponsel minimal dapat dibaca. Diuji di lebar desktop, tablet, ponsel. | Ada. [ui.md](ui.md) §6 Responsif. | [tests.md](tests.md) §2 |
| ODONTO-09 | Odontogram ikut dicetak atau diekspor bersama ringkasan kunjungan untuk keperluan internal. | Ada sebagai PDF ringkasan kunjungan; **milik [06-clinical-records](../06-clinical-records/spec.md) §4 Aturan bisnis**. Odontogram di portal pasien tidak punya tombol unduh atau cetak sendiri. | Dimiliki [06-clinical-records/tests.md](../06-clinical-records/tests.md) §1 |
| ODONTO-10 | Data periodontal dicatat per gigi per kunjungan untuk enam situs probing (tiga sisi bukal, tiga sisi dalam: palatal rahang atas, lingual rahang bawah): kedalaman poket, resesi, perdarahan, plak, pus, karang gigi. Simpan baru menandai baris lama diganti, tanpa hapus permanen. Hak edit: dokter langsung; asisten hanya lewat delegasi yang memuat `odontogram`. | Ada. §4.5. Jalur pengajuan perubahan oleh asisten belum ada dan belum diputuskan (§8). | [tests.md](tests.md) §1 |

## 4. Aturan bisnis

### 4.1 Odontogram per kunjungan
1. Odontogram melekat pada kunjungan (`visit_id`) dan pasiennya. Satu kunjungan punya satu set entri aktif.
2. Satu entri = satu gigi FDI sah + satu permukaan (atau seluruh gigi) + satu kondisi aktif + catatan opsional (maks 255 karakter). Satu gigi boleh punya banyak entri; pasangan (gigi, permukaan) tidak boleh ganda dalam satu kiriman. Seluruh gigi (`surface = null`) dan permukaan tertentu adalah pasangan berbeda.
3. Simpan = mengganti **seluruh** set aktif kunjungan dengan set yang dikirim. Baris lama ditandai diganti, tidak dihapus ([data.md](data.md) §2.2). Set kosong sah (mengosongkan odontogram kunjungan). Kiriman yang sama dengan set aktif tidak menulis dan tidak mengaudit.
4. Kondisi harus aktif saat disimpan. Kondisi yang dinonaktifkan klinik setelah entri dibuat tetap tampil pada entri lama dengan penanda "Tidak tersedia" ([ui.md](ui.md) §5), dan harus diganti sebelum set disimpan lagi.
5. Simpan odontogram tidak mengubah versi catatan medis dan tidak membuat catatan medis.
6. Kaitan isian gigi dengan tindakan: lewat kunjungan yang sama. Teks `treatment` ada pada catatan medis kunjungan (milik [06-clinical-records](../06-clinical-records/data.md)); tidak ada relasi per entri gigi ke tindakan.
7. Seluruh 52 nomor FDI dan semua permukaan dapat disimpan dalam satu kiriman; tidak ada batas jumlah entri selain keunikan pasangan.

### 4.2 Kondisi terakhir (titik awal)
- Kunjungan yang belum punya entri aktif memakai kondisi terakhir pasien sebagai draf awal di layar. Menyimpan titik awal membutuhkan tindakan simpan eksplisit; membuka halaman tidak menulis apa pun.
- Pemilihan kondisi terakhir (per pasangan gigi-permukaan, dari kunjungan lebih awal, hanya entri aktif, lintas dokter bagi pembaca dokter dan Superadmin, terbatas dokter + cabang sama bagi asisten): [backend.md](backend.md) §5.4.
- Pembacaan lintas dokter dicatat dan catatan internal dokter lain disembunyikan: [06-clinical-records/spec.md](../06-clinical-records/spec.md) §4 Aturan bisnis.

### 4.3 Hak edit dan jalur asisten
- Satu Policy mengatur ketiga jalur tulis (odontogram, periodontal, jenis gigi): [backend.md](backend.md) §4.1. Dokter pemilik menyimpan langsung; asisten dengan delegasi berlaku yang memuat `odontogram` menyimpan langsung dengan audit metode delegasi.
- Delegasi memberi izin per dokter dan cabang, berlaku sampai batas akhirnya, dan dibaca ulang dengan kunci saat menyimpan. Pemilik aturan delegasi: [06-clinical-records/spec.md](../06-clinical-records/spec.md) §4 Aturan bisnis.
- Asisten tanpa delegasi odontogram mengajukan perubahan odontogram (daftar entri pengganti lengkap + alasan) untuk disetujui dokter; sebelum disetujui entri aktif tidak berubah. Persetujuan menggantikan set secara atomik, menandai konflik bila entri aktif sudah berbeda dari snapshot pengajuan, dan memvalidasi ulang bahwa kondisi masih aktif. Aturan permintaan dan persetujuan: [06-clinical-records](../06-clinical-records/spec.md); bagian odontogram: [backend.md](backend.md) §3.5.
- Saat menyimpan, Superadmin, Admin, dan pasien ditolak (403); dokter yang bukan pemilik kunjungan 404.
- Asisten hanya untuk pasangan dokter + cabang dari undangan: [02-access-organization](../02-access-organization/spec.md).

### 4.4 Visibilitas bagi pasien
- Odontogram tersembunyi dari portal pasien secara bawaan. Dokter, atau asisten dengan delegasi tetap (yang dapat diminta tanpa field edit), dapat menampilkannya; hak ubah visibilitas dan field `odontogram` pada pengaturan visibilitas dimiliki [06-clinical-records](../06-clinical-records/spec.md).
- Portal hanya menerima entri aktif kunjungan itu (tanpa riwayat diganti, tanpa kondisi terakhir, tanpa ID internal), dengan kode, simbol, dan warna kondisi untuk singkatan grafik yang sama dengan staf ([backend.md](backend.md) §5.2). Tampilan hanya-baca.
- Data periodontal dan jenis gigi di portal mewarisi visibilitas odontogram.
- Daftar riwayat kunjungan pasien tidak pernah memuat odontogram.

### 4.5 Data periodontal
- Dicatat per gigi per kunjungan untuk enam situs (§6.5). Per situs: kedalaman poket (0–12 mm; 13 = ">12 mm"; kosong = belum diukur), resesi (−5 sampai 12 mm; kosong = belum diukur), dan penanda ya/tidak Perdarahan, Plak, Pus, Karang gigi.
- Simpan = mengganti seluruh ukuran aktif **satu gigi**; ukuran lama ditandai diganti, tidak dihapus. Set kosong mengakhiri ukuran aktif gigi itu. Kiriman sama dengan yang aktif tidak menulis dan tidak mengaudit.
- Antarmuka menyimpan otomatis per gigi ([ui.md](ui.md) §3.4). Hak edit sama dengan odontogram (§4.3), tanpa jalur permintaan perubahan.
- Definisi klinis "resesi": belum diputuskan (§8). Kode memakai arti teknis: `recession_mm` bertanda, batas −5..12 mm per situs.

### 4.6 Jenis gigi
- Pilihan manual disimpan per pasien dan berlaku di semua kunjungan pasien itu; `null` berarti otomatis. Hanya dokter kunjungan atau asisten berdelegasi `odontogram` yang boleh menyimpan (bagian rekam medis); pengguna lain hanya mengubah tampilan di layar tanpa menyimpan.
- Saran otomatis: umur kalender pada tanggal kunjungan di zona waktu cabang; di bawah 6 tahun Susu, 6 sampai di bawah 13 tahun Campuran, 13 tahun ke atas Permanen; tanpa tanggal lahir tidak ada saran ([backend.md](backend.md) §5.5).
- Jenis gigi yang ditampilkan: (1) pilihan manual tersimpan; (2) bila tidak ada, gabungan saran umur dan gigi yang sudah tercatat, sehingga tidak ada gigi tercatat yang tersembunyi; (3) tanpa keduanya Permanen ([ui.md](ui.md) §3.1).
- Setiap simpan jenis gigi dicatat di audit dan memperbarui penyetel terakhir, termasuk bila nilainya sama dengan yang tersimpan ([data.md](data.md) §2.5).

### 4.7 Katalog kondisi gigi
1. Daftar baku 15 kondisi (§6.7) disemai sekali; kondisi yang sudah ada tidak ditimpa. Klinik dapat menambah dan mengubah kondisi tanpa mengubah kode.
2. **Tidak pernah dihapus.** Tidak ada route hapus; kondisi yang dipakai entri tidak dapat dihapus. Pengganti hapus = nonaktif.
3. `code` dibuat otomatis dari label saat tambah (huruf kecil ASCII, pemisah `_`, maks 40 karakter, akhiran `_2`, `_3` bila bentrok) dan tidak pernah berubah; `sort_order` diisi server (maks + 1) dan tidak berubah dari antarmuka.
4. `label` wajib, maks 100 karakter, unik tanpa membedakan huruf besar/kecil (bergantung collation, [data.md](data.md) §2.4). `symbol` opsional, maks 4 karakter, disarankan 3. `color` opsional, hanya `#RRGGBB`, disimpan huruf besar. Nilai yang sama dengan yang tersimpan tidak menulis dan tidak mengaudit.
5. Label dan simbol berlaku surut: perubahan juga tampil pada catatan odontogram lama. Antarmuka mengingatkan hal ini saat mengubah.
6. Nonaktif menutup pilihan baru tetapi entri lama tetap tampil dengan label sekarang.
7. Tambah dan ubah diaudit di log `tooth-conditions`; audit gagal membatalkan perubahan.
8. **Hak kelola — aturan yang disetujui:** hanya Superadmin (peran `superadmin` dan izin `settings.manage` tetap diperiksa); izin langsung per akun dihapus. **Keadaan kode:** `ToothConditionPolicy` memeriksa role `superadmin` dan izin `settings.manage`; izin langsung per akun tidak ada, sehingga akun non-Superadmin ditolak 403 ([backend.md](backend.md) §4.2).
9. Layar: [ui.md](ui.md) §1 dan §2; item menu admin: [design/03-layout-navigation-sidebar.md](../../design/03-layout-navigation-sidebar.md) §2.1 Sidebar (Katalog item).

### 4.8 Audit
| Aksi | Log | Isi | Masa simpan |
|---|---|---|---|
| `save_odontogram` | `medical-records` | `old`, `new`, metode (`direct`, `delegation`, `approval`) | Selamanya (tidak dibersihkan) |
| `save_periodontal` | `medical-records` | `tooth_number`, `old`, `new`, metode | Selamanya |
| `update_patient_dentition` | `medical-records` (jejak lama dipindah dari `patients`, D-601) | `old`, `new`, `visit_id`; isi tersembunyi penuh di halaman Audit log | Selamanya (tidak dibersihkan) |
| `create_tooth_condition`, `update_tooth_condition` | `tooth-conditions` | `code`, `before`, `after` | Mengikuti pembersihan umum |

**Aturan jenis gigi (berlaku):** riwayat perubahan jenis gigi disimpan di `medical-records`, kelompok jejak medis yang tidak dibersihkan, termasuk jejak lama yang dulu di `patients` (dipindah satu kali, hanya nama kelompok). Hak lihat tidak berubah: Admin, dokter, dan asisten tidak melihatnya. Kelompok log dan masa simpan: [10-reports-audit](../10-reports-audit/spec.md) §4.4, [04-security-privacy.md](../../04-security-privacy.md) §Audit.

### 4.9 Singkatan dan warna kondisi di grafik
Definisi tunggal singkatan, simbol, dan warna ada di §6.7 dan §6.9; [ui.md](ui.md) §3.2 hanya menaut. Aturan singkatan: simbol klinik menang; tanpa simbol dipakai singkatan bawaan per `code`; kode lain memakai tiga huruf awal label. Teks lengkap kondisi dan permukaan tampil saat hover atau fokus keyboard.

### 4.10 Cetak
Cetak PDF ringkasan kunjungan + odontogram dimiliki [06-clinical-records](../06-clinical-records/spec.md) §4 Aturan bisnis. Bagian odontogram PDF memuat entri aktif kunjungan itu.

### 4.11 Simpanan yang tertimpa (penguncian versi)
Simpanan odontogram dan periodontal memeriksa versi yang dibuka pengguna, agar simpanan dari layar lama tidak menimpa perubahan orang lain. Prinsip, urutan pemeriksaan, dan galatnya dimiliki [06-clinical-records §4.18](../06-clinical-records/spec.md#418-cek-versi-pada-simpanan-klinis).
- Versi odontogram dipegang per kunjungan, karena sekali simpan mengganti seluruh set aktif kunjungan. Versi naik satu tiap set entri aktif berubah, termasuk lewat persetujuan permintaan perubahan.
- Versi periodontal dipegang per gigi, karena sekali simpan hanya satu gigi, sehingga dua orang yang mengisi gigi berbeda tidak saling menolak. Versi naik satu tiap ukuran aktif gigi itu berubah, termasuk saat dikosongkan.
- Versi 0 berarti belum ada perubahan yang tercatat penanda versi; isian yang sudah ada sebelum penanda ini juga mulai dari 0.
- Jalur permintaan perubahan asisten tetap memakai snapshot entri pengajuan (§4.3) sebagai dasar konflik; versi di atas dipakai untuk simpanan langsung. Jenis gigi tidak memakai versi.
- Panel odontogram mengirim satu permintaan simpan pada satu waktu: simpan otomatis periodontal, simpan odontogram, dan simpan jenis gigi berada dalam satu antrean. Isi dan versi dibaca saat permintaan berangkat; beberapa simpanan yang menunggu untuk gigi yang sama berangkat sekali dengan nilai terbaru. Antrean tetap berjalan sesudah kegagalan jaringan dan sesudah panel ditutup, dan simpanan periodontal yang masih menunggu jeda langsung masuk antrean saat panel dilepas.
- Gigi yang simpanannya ditolak atau belum pasti berhenti disimpan otomatis sampai halaman dimuat ulang; angkanya tetap di layar dan gigi lain tetap tersimpan. "Muat ulang" mengirim lebih dulu simpanan gigi lain yang tertunda. Aturan layar lainnya di [06-clinical-records §4.18](../06-clinical-records/spec.md#418-cek-versi-pada-simpanan-klinis).
- Gigi yang kirimannya gagal (jaringan terputus, galat lain selain penolakan versi, atau jawaban yang bukan halaman aplikasi) diingat sampai tersimpan. Selama masih ada, status simpan tetap gagal walau gigi lain berhasil, dan "Coba lagi" mengirim semuanya lewat antrean dengan isi terbaru. Gigi keluar dari daftar saat tersimpan, atau saat ditolak atau belum pasti (pesan giginya yang mengambil alih).
- "Muat ulang" mengirim ulang gigi yang gagal lebih dulu, lalu yang tertunda. Bila ada yang gagal, muat ulang dibatalkan sekali; klik berikutnya memuat ulang tanpa mengirim ulang, agar pengguna tidak tertahan saat jaringan mati.
- Batasan:
  - Penolakan yang datang sesudah pengguna meninggalkan halaman tidak ditampilkan, dan angka gigi itu yang masih mengantre tidak dikirim. Pindah tab bolak-balik selagi permintaan masih berjalan dapat membuat simpanan pengguna sendiri ditolak.
  - Angka yang diketik selagi pemuatan sesudah "Muat ulang" masih berjalan tetap terkirim, tetapi simpanan berikutnya untuk gigi itu dapat ditolak.
  - Bila simpanan sebenarnya sudah masuk tetapi jawabannya hilang di jaringan, kiriman berikutnya untuk gigi itu (termasuk "Coba lagi") ditolak sebagai sudah diubah orang lain; datanya aman.
  - Status gagal dan "Coba lagi" hanya terlihat selama panel probing terbuka pada gigi yang tidak ditolak atau belum pasti.
  - Angka yang gagal terkirim hilang bila halaman ditinggalkan, atau bila "Muat ulang" diklik lagi sesudah pernah dibatalkan.

### 4.12 Riwayat satu gigi
Kondisi satu gigi pasien dari kunjungan ke kunjungan, hanya-baca (ODONTO-04). Bentuk layarnya tab "Riwayat" di panel kanan layar detail gigi ([ui.md](ui.md) §3.3) dengan data dari jalur baca tersendiri ([backend.md](backend.md) §5.6); tidak ada di portal pasien.

Akun harus boleh membuka kunjungan yang sedang dibuka (Policy `view`, [06](../06-clinical-records/spec.md) §4.2): Admin cabang dan pasien 403; dokter yang tidak pernah menangani pasien itu dan asisten di luar praktik 404. Peran dinilai sekali pada kunjungan itu:

| Pembaca | Kunjungan pasien itu yang tampil |
|---|---|
| Superadmin | Semua. |
| Bertindak sebagai dokter (pemilik, atau pernah menangani) | Semua dokter dan cabang. |
| Asisten | Di praktik yang sedang ia bantu (bisa lebih dari satu dokter). |
| Akun dokter sekaligus asisten, saat membuka kunjungan dokter yang ia bantu | Miliknya sendiri dan di praktik yang ia bantu. |

Isi daftar:
1. Hanya kunjungan yang odontogramnya tersimpan, yaitu punya paling sedikit satu entri aktif (gigi mana pun). Kunjungan yang belum punya entri aktif, termasuk yang sedang dibuka, yang odontogramnya pernah disimpan lalu dikosongkan seluruhnya, dan yang hanya punya data periodontal tidak tampil.
2. Titik awal = kunjungan pertama **yang boleh dibaca akun itu** dan mencatat gigi itu, menurut `started_at` lalu `id`. Kunjungan sebelumnya tidak tampil.
3. Sesudah titik awal, setiap kunjungan tersimpan tampil, juga bila gigi itu tidak dicatat di sana (dikosongkan). Kunjungan sesudah kunjungan yang dibuka ikut tampil, dan kunjungan yang dibuka ditandai.
4. Terbaru di atas (`started_at`, lalu `id`), 10 kunjungan per bagian.
5. "Tidak berubah" = permukaan, kondisi, dan catatan gigi itu sama dengan kunjungan sebelumnya **di daftar ini**; isinya tidak dikirim. Kunjungan tertua di daftar tidak pernah "Tidak berubah". Dari dua kunjungan berurutan tanpa entri gigi itu, yang lebih baru "Tidak berubah".
6. Tiap kunjungan memuat tanggal, dokter, dan per entri permukaan, kondisi, dan catatan. Hanya entri aktif; kondisi yang dinonaktifkan tetap tampil dengan labelnya.

Catatan pembacaan (ACCESS-12) ditulis sebelum jawaban dikirim; gagal menulis berarti permintaan gagal tanpa data. Satu permintaan (satu gigi, satu bagian) menulis paling banyak satu baris:
- Superadmin: `view_medical_records` bersumber `tooth_history` berisi kunjungan yang dikirim, juga bila daftarnya kosong.
- Dokter: `view_cross_doctor_history` bersumber `tooth_history` bila kunjungan yang dikirim memuat kunjungan dokter lain, termasuk yang "Tidak berubah" atau tanpa entri gigi itu. Daftar kosong atau hanya berisi kunjungannya sendiri tidak dicatat.
- Asisten tidak dicatat.

## 5. Status & transisi

Domain ini tidak punya mesin status berjenjang. Keadaan yang berlaku:

| Objek | Keadaan | Transisi |
|---|---|---|
| Entri odontogram, ukuran periodontal | **aktif** (`superseded_at` kosong) → **diganti** (terisi) | Satu arah, oleh simpan set berikutnya (atau set kosong). Baris diganti tidak kembali aktif dan tidak dihapus. |
| Kondisi gigi | **aktif** ↔ **nonaktif** | Dua arah, oleh pengelola katalog lewat ubah (aturan disetujui: hanya Superadmin, §4.7). Tidak ada keadaan terhapus. |
| Pilihan jenis gigi pasien | **otomatis** (`dentition` null) ↔ **manual** (`permanent`, `primary`, `mixed`) | Dua arah, oleh dokter atau asisten berdelegasi. |

## 6. Istilah & enum

Definisi milik domain ini. README §Indeks istilah hanya menaut ke sini.

### 6.1 Istilah umum
| Istilah | Arti |
|---|---|
| Odontogram | Kondisi gigi per kunjungan, dengan penomoran FDI. |
| Kondisi gigi | Daftar baku yang dapat diatur klinik (§6.7). |
| Entri | Satu baris odontogram: gigi + permukaan (atau seluruh gigi) + kondisi + catatan. |
| Riwayat (baris diganti) | `superseded_at` kosong = aktif; terisi = baris sudah diganti simpan berikutnya, tetap tersimpan sebagai riwayat dan tidak dihapus. |
| Kondisi terakhir | Entri aktif terbaru per pasangan gigi-permukaan dari kunjungan lebih awal; titik awal kunjungan berikutnya ([backend.md](backend.md) §5.4). |
| Jenis gigi (pilihan) | Pilihan untuk pasien: Permanen, Susu, atau Campuran; bagian rekam medis; hanya dokter kunjungan atau asisten berdelegasi `odontogram` yang boleh memilihnya (§4.6). |
| Ukuran periodontal | Hasil pemeriksaan periodontal satu situs probing pada satu gigi di satu kunjungan: kedalaman poket, resesi, dan penanda perdarahan/plak/pus/karang gigi (§6.8). |

### 6.2 Nomor gigi FDI
- Permanen 32: kuadran 1 (11–18), 2 (21–28), 3 (31–38), 4 (41–48). Susu 20: kuadran 5 (51–55), 6 (61–65), 7 (71–75), 8 (81–85). Nomor sah hanya yang berasal dari `FdiTooth` (`app/Support/FdiTooth.php:11–23`).
- Gigi depan: digit satuan 1–3 pada nomor sah (`FdiTooth::isAnterior`, `FdiTooth.php:52–55`). Dipakai untuk aturan permukaan kelas 4 dan nama tampak ([ui.md](ui.md) §3.3).

### 6.3 Permukaan gigi — `ToothSurface` (`app/Enums/ToothSurface.php`)
Nilai tersimpan di `odontogram_entries.surface` (`null` = seluruh gigi, label "Seluruh gigi").

| Nilai | Label |
|---|---|
| `mesial` | Mesial |
| `distal` | Distal |
| `occlusal` | Oklusal/Insisal |
| `buccal` | Bukal/Labial |
| `lingual` | Lingual/Palatal |

### 6.4 Permukaan tambahan — `AdditionalToothSurface` (`app/Enums/AdditionalToothSurface.php`)
Kolom `surface` yang sama (cast `ToothSurfaceCast`); diterima pada simpan dan pengajuan perubahan.

| Nilai | Label | Berlaku |
|---|---|---|
| `root` | Akar | semua gigi |
| `cervical_buccal` | Servikal bukal/labial | semua gigi |
| `cervical_lingual` | Servikal lingual/palatal | semua gigi |
| `class_four_mesial` | Kelas 4 mesial | gigi depan saja |
| `class_four_distal` | Kelas 4 distal | gigi depan saja |

Kelas 4 pada gigi belakang ditolak 422 ([backend.md](backend.md) §7.2); props permukaan tambahan membawa penanda `anterior_only`.

### 6.5 Situs periodontal — `PeriodontalSite` (`app/Enums/PeriodontalSite.php`)
Enam situs; sisi dalam gigi berlabel "palatal" pada rahang atas dan "lingual" pada rahang bawah.

| Nilai | Label rahang atas | Label rahang bawah |
|---|---|---|
| `disto_buccal` | Distobukal | Distobukal |
| `mid_buccal` | Bukal | Bukal |
| `mesio_buccal` | Mesiobukal | Mesiobukal |
| `disto_lingual` | Distopalatal | Distolingual |
| `mid_lingual` | Palatal | Lingual |
| `mesio_lingual` | Mesiopalatal | Mesiolingual |

Situs (probing) = posisi distal, tengah, atau mesial di sisi bukal atau sisi dalam gigi.

### 6.6 Jenis gigi — `Dentition` (`app/Enums/Dentition.php`)
| Nilai | Label | Saran umur (`DentitionSuggestion`) |
|---|---|---|
| `primary` | Susu | di bawah 6 tahun |
| `mixed` | Campuran | 6 sampai di bawah 13 tahun (lihat catatan) |
| `permanent` | Permanen | 13 tahun ke atas |

Catatan: kode memakai `umur < 13` (`app/Support/DentitionSuggestion.php:13,30–32`). Preferensi manual disimpan per pasien dan menggantikan saran; kembali ke otomatis menyimpan `dentition = null`. Saran dan gigi tercatat menjadi dasar tampilan ketika tidak ada pilihan manual ([ui.md](ui.md) §3.1).

### 6.7 Kondisi gigi bawaan (seed `tooth_conditions`)
15 kondisi disemai (`database/seeders/ToothConditionSeeder.php:12–28`), urutan `sort_order` 0–14, `symbol` dan `color` kosong. Kolom singkatan = singkatan grafik bawaan per `code` (`resources/js/components/odontogram/odontogram-options.ts:76–92`).

| `sort_order` | `code` | Label | Singkatan grafik |
|---|---|---|---|
| 0 | `healthy` | Sehat/normal | SOU |
| 1 | `caries` | Karies (berlubang) | CAR |
| 2 | `filling` | Tambalan | TMB |
| 3 | `temporary_filling` | Tambalan sementara | TMS |
| 4 | `root_remnant` | Sisa akar | RRX |
| 5 | `missing` | Gigi hilang | MIS |
| 6 | `extracted` | Dicabut (pada kunjungan ini) | CBT |
| 7 | `crown` | Mahkota/crown | MKT |
| 8 | `bridge` | Jembatan/bridge | JBT |
| 9 | `root_canal_treatment` | Perawatan saluran akar | PSA |
| 10 | `denture` | Gigi tiruan | GTR |
| 11 | `implant` | Implan | IMP |
| 12 | `unerupted_impacted` | Belum erupsi/impaksi | UNE |
| 13 | `mobile` | Goyang | GYG |
| 14 | `fracture` | Fraktur | FRK |

Aturan singkatan di grafik (`conditionAbbreviation`, `odontogram-options.ts:94–110`): (1) `symbol` klinik bila terisi; (2) singkatan bawaan per `code` di atas; (3) tiga huruf awal label dalam huruf besar (untuk kondisi baru atau entri nonaktif tanpa kode). Klinik mengisi `symbol` (maks 4 karakter) dan `color` (`#RRGGBB`) di halaman admin. Kode dan label hanya kondisi bawaan; kondisi tambahan klinik punya kode otomatis.

### 6.8 Istilah periodontal
| Istilah | Arti |
|---|---|
| Kedalaman poket | Ukuran sonde per situs dalam mm, 0–12; nilai tersimpan 13 berarti pilihan ">12 mm" (`PeriodontalMeasurements::PROBING_DEPTH_OVER`); `null` = belum diukur. |
| Resesi (`recession_mm`) | Ukuran bertanda −5 sampai 12 mm per situs; `null` = belum diukur. **Definisi klinis belum ditinjau dokter klinik (§8).** |
| Perdarahan, Plak, Pus, Karang gigi | Penanda ya/tidak per situs; label UI "Perdarahan", "Plak", "Pus", "Karang gigi" (`periodontal-data.ts:72–75`). |
| Batas gusi (garis merah) | Tepi gusi pada layar detail gigi; bergeser bila ada resesi. |
| Dasar poket (garis biru), area biru "Kedalaman poket" | Batas gusi ditambah kedalaman poket; baru tampil setelah gigi punya data periodontal. |
| Ukuran aktif | Baris dengan `superseded_at` kosong; hanya ini yang dibaca dan dikirim ke UI. |

### 6.9 Istilah tampilan odontogram
| Istilah | Arti |
|---|---|
| Tampak bukal / oklusal / lingual | Tiga sudut pandang gigi pada layar detail. Nama mengikuti jenis gigi: gigi depan "Labial" dan "Insisal"; gigi belakang "Bukal" dan "Oklusal"; sisi dalam "Palatal" (rahang atas) atau "Lingual" (rahang bawah) (`viewCaption`, `tooth-detail-views.ts:13–25`). |
| Layar detail gigi | Layar yang terbuka saat gigi dipilih di grafik: tiga tampak, skala mm, panel kanan bertingkat (kategori → kondisi → permukaan → Terapkan), dan legenda garis. |
| Panel probing / Pemeriksaan periodontal | Panel pengisian enam situs: tab "Kedalaman poket" dan "Resesi", grid angka, penanda Perdarahan/Plak/Pus/Karang gigi, tombol gigi sebelumnya/berikutnya. |
| Grafik rahang | Susunan gigi per rahang. Kolom gigi = satu gigi beserta bantalannya; slot chip = ruang chip singkatan kondisi di sisi akar (`CHIP_SLOT_PX` = 18, `arch-layout.ts:25`); baris titik = tiga baris titik Plak, Perdarahan, Pus × [distal, tengah, mesial] di bawah gigi. |
| Chip singkatan | Kotak kecil di grafik berisi singkatan kondisi gigi. |
| Penanda warna kondisi | Titik warna di dalam chip singkatan, dari `color` kondisi. |

## 7. Keputusan & alasan

Format: `D-xx — alasan satu kalimat`. Alasan yang tidak tertulis di sumber dinyatakan demikian.

**Katalog dan tampilan kondisi**
- D-12 — Simbol dan warna kondisi diisi klinik; nilai kosong memakai label teks; user menyetujui pendekatan sementara dari glosarium.
- D-164 — Seeder kondisi gigi membuat katalog awal tanpa menimpa konfigurasi klinik, dan model, cast, serta factory odontogram ditetapkan bersama skema; alasan tidak tertulis di sumber.
- D-215 — Katalog kondisi gigi diatur lewat halaman, izin, validasi, kode otomatis stabil, dan tanpa route hapus; alasan tidak tertulis di sumber.
- D-220 (6), D-227, DL-59 (f–g) — Simbol dibatasi 4 karakter dan 3 dianjurkan karena simbol panjang terpotong pada tombol gigi.
- D-220 (7), D-228 — Warna kondisi yang diatur klinik ditampilkan di odontogram karena pengaturan warna sebelumnya tidak dipakai.
- D-230 (2), D-231 (e), DL-59 (i) — Kolom singkatan legenda 48 px agar simbol empat karakter tidak menempel ke label.
- D-231 (f) — Perubahan status dan cabang dokter serta pemisahan legenda dicakup Vitest dan Browser; alasan tidak tertulis di sumber.
- D-180 (b) — Grafik memakai singkatan katalog, simbol klinik sebagai prioritas, dan teks lengkap saat hover atau fokus (keputusan user); alasan tidak tertulis di sumber.
- D-447 — Collation yang dibutuhkan untuk keunikan label dicatat dan database tiap lingkungan diperiksa, karena kontrak dapat dijelaskan tanpa mengubah skema.

**Kontrak simpan, riwayat, dan titik awal**
- D-178 — Kontrak simpan odontogram per kunjungan (route PUT set lengkap, Policy `updateOdontogram`, jalur permintaan perubahan asisten, simpan tanpa menaikkan versi catatan, kondisi terakhir, toast); alasan tidak tertulis di sumber.
- D-179 — Riwayat odontogram harus tetap utuh sesuai larangan hapus permanen data medis, sehingga entri lama ditandai `superseded_at` dan tidak dihapus.
- DL-24 — Riwayat versi medis dan odontogram memakai activitylog dan odontogram tersimpan per kunjungan dengan ganti set, untuk menghindari tabel revisi tambahan.
- D-180 — Grafik tiga jenis gigi, titik awal dari kondisi terakhir, daftar "Entri kunjungan ini", kondisi nonaktif bertanda, dan tombol Simpan/Ajukan ditetapkan beserta teks baru; alasan tidak tertulis di sumber.
- D-191 — Dokter yang pernah menangani pasien boleh membaca detail dan kondisi terakhir dari dokter lain dengan pembacaan dicatat; alasan tidak tertulis di sumber.
- D-445 — Fitur perbandingan riwayat satu gigi antarkunjungan akan dibuat karena memenuhi kriteria PRD ODONTO-04 yang masih tertulis; perilakunya disetujui user lebih dulu (perilaku: D-572).
- D-572 — Perbandingan riwayat satu gigi berbentuk panel samping "Riwayat gigi NN" di layar odontogram kunjungan staf, hanya-baca, terlihat oleh yang boleh melihat odontogram staf dan tidak ada di portal pasien; alasan: keputusan user 13 Des 2026 (dokter membandingkan gigi tanpa meninggalkan layar pemeriksaan, dan pasien tidak perlu melihat riwayat klinis rinci per gigi). Bentuk panel samping digantikan tab oleh D-1045; sisanya tetap berlaku.
- D-1045 — Riwayat satu gigi berbentuk tab "Riwayat" di panel kanan layar detail gigi, menggantikan panel samping (§4.12); alasan: gambar gigi dan riwayatnya terlihat bersamaan, dan membandingkan gigi tidak perlu buka-tutup panel.
- D-1046 — Daftar riwayat memuat setiap kunjungan tersimpan sejak catatan pertama gigi itu yang boleh dibaca akun itu, dan "Tidak berubah" berarti sama dengan kunjungan sebelumnya di daftar (§4.12); alasan: menyimpan odontogram mengganti seluruh set, sehingga gigi yang hilang dari set memang dikosongkan dan kunjungan itu tidak boleh dilewati, sedangkan titik awal dari kunjungan tersembunyi membocorkan adanya kunjungan itu.
- D-1047 — Lingkup riwayat satu gigi mengikuti peran pada kunjungan yang dibuka, dan akun dokter sekaligus asisten di praktik yang ia bantu hanya melihat miliknya dan praktik itu, lebih sempit daripada Policy `view` (§4.12); alasan: pembacaan sebagai asisten sengaja tidak dicatat sebagai pembacaan lintas dokter, sehingga kunjungan dokter ketiga yang ikut tampil akan terbaca tanpa jejak.
- D-1048 — Tiap permintaan riwayat (satu gigi, satu bagian) adalah satu pembukaan dengan paling banyak satu catatan, dan dokter yang dicatat mencakup kunjungan "Tidak berubah" dan tanpa entri (§4.12); alasan: kunjungan seperti itu tetap membuka tanggal dan dokternya.
- D-1049 — Tab panel layar detail gigi tidak punya URL sendiri, dan riwayat diambil ulang setiap tabnya dibuka serta sesudah simpan (§4.12, [ui.md](ui.md) §3.3); alasan: layar detail gigi juga tidak punya URL, dan data yang dibandingkan harus yang tersimpan saat itu.
- D-1050 — Di bawah 768 px kotak permukaan baru mengambil tempat setelah cakupannya "Per permukaan" ([ui.md](ui.md) §3.3), tanpa gulir otomatis; alasan: tempat yang disediakan sejak gigi dibuka membuat dokter menggulir layar kosong sebelum mencapai panel, sedangkan panel yang tetap diam saat kelompok kondisi ditekan lebih penting daripada saat kondisi dipilih, karena memilih permukaan memang langkah berikutnya; perbaikannya disetujui user 24 Des 2026, bentuknya dipilih orchestrator.
- D-446 — Kaitan isian gigi dengan tindakan lewat kunjungan dianggap cukup karena kriteria dapat ditelusuri ke model dan test saat ini.
- D-443 — Aksi hapus kunci asing ditulis di tiap blok tabel odontogram karena setiap FK menjaga baris klinis dan migrasi berikutnya tidak boleh menyalin aksi berbeda.

**Hak akses dan privasi**
- D-36 (1) — Odontogram tersembunyi dari pasien secara bawaan dan dapat ditampilkan dokter atau asisten berdelegasi tetap; alasan tidak tertulis di sumber.
- D-37 (1) — Izin asisten menampilkan catatan medis atau odontogram adalah delegasi tetap per dokter dan cabang; alasan tidak tertulis di sumber.
- D-181 (e), D-192 (d2) — Props portal pasien hanya memuat field dan odontogram yang terlihat, dengan kode dan simbol kondisi (tanpa ID internal) agar singkatan portal sama dengan staf.
- D-258 — Jenis gigi adalah bagian rekam medis, sehingga hanya dokter kunjungan atau asisten berdelegasi `odontogram` yang boleh mengubahnya.
- D-253 — Backend odontogram diperluas dengan enam situs periodontal, preferensi jenis gigi, dan permukaan tambahan, semuanya dengan riwayat tanpa hapus permanen; keputusan user.
- D-439 — Kelola kondisi gigi hanya Superadmin karena model hak akses disepakati: hak hanya dari role (izin langsung per akun dihapus).
- D-441 — Riwayat jenis gigi masuk jejak medis permanen karena jenis gigi adalah bagian rekam medis sedangkan kelompok `patients` ikut pembersihan.
- D-442 — Setiap simpan jenis gigi dicatat termasuk nilai yang sama dan memperbarui penyetel terakhir karena aksi saat ini juga merekam aktor penyetel.
- D-444 — Tanpa izin atau peran 403, di luar lingkup 404, mengikuti pola Policy aplikasi dan praktik OWASP.
- D-393 (3) — Kunjungan demo selesai memuat catatan medis lengkap dan odontogram yang disimpan lewat Action biasa; alasan tidak tertulis di sumber.

**Penguncian versi simpanan**
- D-495 — Simpanan klinis, termasuk odontogram dan periodontal, memakai penguncian optimistis karena simpanan dari layar lama dapat menimpa perubahan orang lain tanpa terdeteksi (§4.11).
- D-554 — Versi odontogram dipegang per kunjungan dan versi periodontal per gigi, melengkapi D-495 dan mempersempit dasar "tanpa versi" pada D-178 (keputusan user, 13 Des 2026); alasan: sekali simpan odontogram mengganti seluruh set aktif kunjungan, sedangkan periodontal hanya satu gigi. Aturan: [§4.11](#411-simpanan-yang-tertimpa-penguncian-versi).
- D-984 — Panel odontogram memakai satu antrean simpan untuk periodontal, odontogram, dan jenis gigi (§4.11); alasan: flash `saved_version` dititipkan di satu sesi, sehingga dua permintaan yang berjalan bersamaan dapat saling mengambil jawaban dan membuat pengguna menolak simpanannya sendiri.
- D-987 — Gigi periodontal yang gagal terkirim diingat sampai tersimpan, "Coba lagi" mengirim semuanya, dan "Muat ulang" mengirim ulang hanya selama masih bisa dibatalkan (§4.11); alasan: status "Tersimpan." atas gigi lain membuat angka yang belum masuk tampak tersimpan, sedangkan klik kedua harus tetap memuat halaman agar pengguna tidak tertahan saat jaringan mati.
- Letak penanda versi, kunci `base_version`, flash `saved_version`, dan teks galatnya diputuskan di [06-clinical-records/spec.md §7](../06-clinical-records/spec.md#7-keputusan--alasan).
- Simpan pertama serentak di dua kunjungan tanpa deadlock diputuskan lewat D-986 di [06-clinical-records/spec.md §7](../06-clinical-records/spec.md#7-keputusan--alasan).

**Berkas pendukung test**
- D-470 — Berkas pendukung test yang masih dipakai (fixture, harness, data golden) dipindah ke folder fixture khusus test dan tetap di git, supaya batas berkas pendukung test jelas dan data golden yang masih dipakai tetap dipertahankan; pemindahan adalah pekerjaan kode terpisah ([tests.md](tests.md) §3.6).

**Tampilan, gerak, dan kode antarmuka**
- D-261 — Odontogram mendapat pengecualian terbatas: preferensi gerak berkurang, style hasil hitung, komponen khusus, kontrol native, dan test kesetaraan geometri; pengecualian ini khusus odontogram, bukan aturan umum.
- D-278 (4) — Pengecualian SVG dan input native diperluas agar mencerminkan kontrol dan properti yang dipakai.
- D-263 — Tombol grafik selebar gambar gigi karena grafik harus muat pada lebar sempit.
- D-425 — Transisi tinggi odontogram memakai durasi dan kurva odontogram bernama setelah cek visual, agar punya rujukan gerak yang sama dengan komponen odontogram lain.
- D-426 — Notasi token dan kelas tata letak berbasis skala atau rumus dipakai konsisten, dengan kelas grid standar bila setara, agar pola berulang punya rujukan jelas.
- D-448 — Label tombol panel probing ("Sebelumnya", "Gigi NN") dan konteksnya dicatat di dokumen odontogram, dan larangan "Sebelumnya" untuk paginasi tabel tidak berlaku di panel ini, agar label aksi khusus odontogram dekat dengan aturan komponennya.
- D-449 — Bayangan 1 px dan rumus jarak grafik gigi dirapikan memakai token desain resmi dalam pekerjaan kode terpisah, sedangkan ambang lebar panel tetap keputusan tersendiri.
- D-450 — Nilai cadangan 5 px, konteks jeda animasi 420/480/600 ms, dan rumus turunan dicatat sesuai kode karena pembaca perlu tahu konteks tiap nilai sebelum menyatukan animasi.
- D-473 (12.20) — Ambang lebar container inspektur 17,5 rem dan tinggi pil 32 px pada layar lebar belum diputuskan, sehingga dicatat sebagai hal terbuka.
- D-473 (12.21) — Pengajuan perubahan periodontal oleh asisten dan definisi klinis "resesi" belum diputuskan (hal terbuka, definisi memerlukan dokter klinik); riwayat antarkunjungan diputuskan lewat D-445.

## 8. Hal terbuka

Tautan: [09-open-items.md](../../09-open-items.md) §OQ.

| Hal | Keadaan sekarang | Rujukan |
|---|---|---|
| Pengajuan perubahan data periodontal oleh asisten tanpa delegasi | Belum dibuat dan belum diputuskan. Asisten tanpa delegasi `odontogram` tidak dapat menyimpan periodontal maupun jenis gigi; panel probing hanya-baca. Odontogram tetap punya jalur "Ajukan perubahan". Bagian kedua [OQ-45](../../09-open-items.md#oq-45) "langkah klinis dari video (Endo, C1–C4, pasak)" juga belum dibuat dan belum diputuskan. | [OQ-45](../../09-open-items.md#oq-45) |
| Definisi klinis "resesi" | Kode memakai arti teknis (§6.8); tinjauan definisi klinis meminta dokter klinik. | [OQ-119](../../09-open-items.md#oq-119) |
| Ambang lebar container panel inspektur 17,5 rem | Dipakai kode ([ui.md](ui.md) §3.3); belum diputuskan. | [OQ-120](../../09-open-items.md#oq-120) |
| Tinggi pil odontogram 32 px di layar ≥1024 px | Dipakai kode ([ui.md](ui.md) §2.2); belum dibakukan terhadap tinggi kontrol 40 px. | [OQ-121](../../09-open-items.md#oq-121) |
| Luapan detail gigi pada 1024×768 dan tanggal legenda | Belum diputuskan; tampilan ada di [ui.md](ui.md). | [OQ-46](../../09-open-items.md#oq-46) |

Pekerjaan kode terpisah yang terkait domain ini (bukan hal terbuka; dicatat di 09-open-items.md): penerapan hak kelola kondisi gigi hanya Superadmin (§4.7); transisi tinggi dan token bayangan/jarak grafik ([ui.md](ui.md) §3); notasi kelas tata letak ([ui.md](ui.md) §3.10); pemindahan berkas pendukung test ke folder fixture khusus test ([tests.md](tests.md) §3.6); pemeriksaan collation per lingkungan ([07-environments.md](../../07-environments.md)).