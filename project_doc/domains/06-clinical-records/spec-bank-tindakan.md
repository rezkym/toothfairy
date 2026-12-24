# Rekam medis — spesifikasi: bank tindakan

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa itu bank tindakan, siapa boleh melihat dan mengubahnya, aturan nama, data bawaan, dan catatan aktivitasnya. |
| Sumber kebenaran | `database/migrations/2026_12_24_200000_create_treatments_table.php`, `database/seeders/{TreatmentSeeder.php,data/treatments.json}`, `app/Models/Treatment.php`, `app/Policies/TreatmentPolicy.php`, `app/Actions/Admin/{CreateTreatment,UpdateTreatment,SyncBuiltInTreatments}.php`, `app/Http/Requests/Admin/{Index,Store,Update}TreatmentRequest.php`, `routes/admin.php`, `resources/js/pages/admin/treatments.tsx`, `resources/js/components/admin/treatment-{table,sheet,filters,actions-context}.tsx` |
| Diselaraskan pada | `4452528` |
| Baca bersama | [spec.md](spec.md) · [data.md §6](data.md#6-bank-tindakan) · [backend.md §9](backend.md#9-bank-tindakan) · [../02-access-organization/spec.md](../02-access-organization/spec.md) · [../10-reports-audit/spec.md](../10-reports-audit/spec.md) · [../07-odontogram/spec.md](../07-odontogram/spec.md) |

Berkas ini pecahan [spec.md](spec.md) per tema. Bank tindakan adalah daftar nama tindakan yang dikelola klinik, sehingga satu tindakan tidak tertulis dengan banyak ejaan.

## 1. Batas

- Berkas ini mengatur daftar tindakan dan pengelolaannya. Pemakaian daftar pada rekam medis, odontogram, periodontal, tindak lanjut, kalender, dan laporan tidak diatur di sini.
- Aplikasi punya rute, data, hak, catatan aktivitas, halaman, dan menu bank tindakan. Kotak pilihannya sudah ada sebagai komponen ([Kotak pilihan banyak](../../design/04-components/01-buttons-forms.md#12-kotak-pilihan-banyak-multicombobox)), dipakai tab Pemeriksaan di halaman kunjungan ([ui.md §2.1](ui.md#21-kunjungan-petugas-staffvisitsshow)) dan wizard catatan pemeriksaan di kalender asisten ([ui-panels.md §3.11](../08-assistant-calendar/ui-panels.md#311-wizard-catatan-pemeriksaan)). Simpan rekam medis menerima pilihan dari daftar ini; aturannya di [spec.md §4.3](spec.md#43-catatan-medis).

## 2. Tiga asal tindakan

| Asal | Berlaku di | Penanda pada data | Contoh |
|---|---|---|---|
| Bawaan, dari berkas JSON | Semua cabang | Punya kode, tanpa cabang | Scaling |
| Ditambahkan Superadmin | Semua cabang | Tanpa kode, tanpa cabang | "Paket keluarga" |
| Ditambahkan Admin cabang | Cabang itu saja | Punya cabang | "Paket scaling anak" di Cabang Timur |

Di Cabang Timur ketiganya berlaku. Di cabang lain "Paket scaling anak" tidak berlaku.

## 3. Siapa boleh apa

| Aksi | Superadmin | Admin cabang | Dokter dan asisten |
|---|---|---|---|
| Melihat halaman Bank tindakan | Semua cabang | Yang berlaku di cabangnya | Tidak |
| Menambah | Ya, berlaku di semua cabang | Ya, untuk cabangnya | Tidak |
| Menonaktifkan dan mengaktifkan tindakan bawaan | Ya | Tidak | Tidak |
| Mengganti nama tindakan bawaan | Tidak | Tidak | Tidak |
| Mengganti nama atau menonaktifkan tindakan tambahan Superadmin | Ya | Tidak | Tidak |
| Mengganti nama atau menonaktifkan tindakan cabang | Ya | Ya, di cabangnya | Tidak |
| Menghapus | Tidak | Tidak | Tidak |

Hak Superadmin mengubah tindakan cabang mengikuti aturan umum: Superadmin mengelola semua cabang.

Arti peran pada tabel:

- **Superadmin:** role `superadmin` dan izin `settings.manage`. Akun Superadmin yang juga Admin mengikuti kolom Superadmin.
- **Admin cabang:** role `admin`, izin `branches.manage`, dan memegang minimal satu cabang. Akun Admin yang juga dokter atau asisten tetapi tidak memegang cabang bukan Admin cabang.
- Dokter, asisten, pasien, dan Admin tanpa cabang ditolak 403.

Batas lingkup:

- Admin cabang melihat tindakan semua cabang dan tindakan setiap cabang yang ia pegang, termasuk cabang nonaktif. Ia boleh mengubah tindakan cabang yang ia pegang, aktif maupun nonaktif cabangnya.
- Menambah hanya boleh bila ia memegang minimal satu cabang aktif; tindakan baru hanya untuk cabang aktif yang ia pegang.
- Tindakan milik cabang yang tidak ia pegang dijawab 404, sama seperti tindakan yang tidak ada.
- Tindakan bawaan dan tambahan Superadmin dijawab 403 bila ia mencoba mengubahnya.

## 4. Aturan nama

1. Nama wajib dan paling panjang 100 karakter. Spasi di awal dan akhir dibuang dan spasi beruntun dijadikan satu sebelum diperiksa dan disimpan.
2. Huruf besar dan kecil dianggap sama.
3. Dalam satu cabang tidak boleh ada dua tindakan **aktif** bernama sama:
   - tindakan semua cabang berbentrok dengan setiap tindakan aktif bernama sama, di cabang mana pun;
   - tindakan cabang berbentrok dengan tindakan semua cabang yang aktif dan tindakan aktif di cabang yang sama;
   - dua cabang berbeda boleh memakai nama yang sama;
   - tindakan nonaktif boleh bernama sama.
4. Bentrok diperiksa saat menambah, mengganti nama tindakan aktif, dan mengaktifkan kembali. Penjagaan berlaku juga saat dua orang menyimpan bersamaan.
5. Pesan bentrok:
   - dengan tindakan semua cabang: "Nama ini sudah dipakai tindakan lain yang berlaku di semua cabang.";
   - dengan tindakan cabang: "Nama ini sudah dipakai tindakan di :branch." `:branch` berisi nama setiap cabang yang memakainya, dipisah koma, urut ID cabang.
6. Admin cabang hanya dapat berbentrok dengan tindakan semua cabang atau cabang tujuannya, sehingga nama cabang lain tidak pernah sampai kepadanya.

## 5. Menambah dan mengubah

- **Tidak ada penghapusan.** Tidak ada tombol, rute, atau aksi hapus. Tindakan yang tidak dipakai lagi dinonaktifkan.
- Tindakan baru selalu aktif dan diletakkan di urutan terakhir.
- Superadmin menambah tindakan untuk semua cabang dan tidak memilih cabang. Admin cabang memilih cabangnya; bila hanya memegang satu cabang aktif, cabang itu dipakai tanpa memilih.
- Nama tindakan bawaan tidak bisa diganti lewat permintaan apa pun. Cabang dan kode sebuah tindakan tidak pernah dapat diubah. Ketiganya tidak boleh dikirim pada permintaan ubah, termasuk dalam keadaan kosong.
- Menyimpan nilai yang sama dengan yang tersimpan tidak menulis apa pun.

## 6. Halaman pengelolaan

Halaman menampilkan seluruh daftar menurut urutan tampil, tanpa cari dan paginasi. Tiap baris memuat nama, asal, cabang tempatnya berlaku, status aktif, dan apakah pemakai boleh mengubah nama atau statusnya. Superadmin dapat menyaring per cabang: hasilnya tindakan semua cabang ditambah tindakan cabang itu. Bentuk props ada di [backend.md §9](backend.md#9-bank-tindakan).

## 7. Data bawaan

Berkas `database/seeders/data/treatments.json` dimuat seeder yang termasuk data inti, sehingga berlaku di semua lingkungan.

| # | Kode | Nama |
|---|---|---|
| 1 | `consultation` | Konsultasi/pemeriksaan |
| 2 | `post_treatment_checkup` | Kontrol setelah tindakan |
| 3 | `suture_removal` | Buka jahitan |
| 4 | `scaling` | Scaling |
| 5 | `fluoride_application` | Aplikasi fluor |
| 6 | `fissure_sealant` | Fissure sealant |
| 7 | `tooth_filling` | Tambal gigi |
| 8 | `temporary_filling` | Tambal sementara |
| 9 | `pulp_capping` | Pulp capping |
| 10 | `pulpotomy` | Pulpotomi |
| 11 | `root_canal_treatment` | Perawatan saluran akar |
| 12 | `inlay_onlay` | Inlay/onlay |
| 13 | `primary_tooth_extraction` | Cabut gigi susu |
| 14 | `permanent_tooth_extraction` | Cabut gigi tetap |
| 15 | `wisdom_tooth_surgery` | Operasi gigi bungsu |
| 16 | `abscess_incision` | Insisi abses |
| 17 | `curettage` | Kuretase |
| 18 | `dental_crown` | Mahkota gigi |
| 19 | `dental_bridge` | Jembatan gigi |
| 20 | `removable_denture` | Gigi tiruan lepasan |
| 21 | `dental_implant` | Implan |
| 22 | `veneer` | Veneer |
| 23 | `teeth_whitening` | Pemutihan gigi |
| 24 | `braces_installation` | Pasang behel |
| 25 | `braces_checkup` | Kontrol behel |

- Isi berkas diperiksa seluruhnya sebelum ada yang ditulis: JSON sah berbentuk daftar; tiap butir punya `code` (huruf kecil, angka, dan `_`; paling panjang 40) dan `name` (1 sampai 100 karakter, sudah rapi: tanpa spasi di awal, di akhir, atau beruntun, seperti yang disimpan dari halaman); tanpa kode ganda dan tanpa nama ganda (huruf besar dan kecil dianggap sama). Pelanggaran menghentikan seeder dengan pesan yang menyebut berkas dan butirnya.
- Aman dijalankan ulang: kode yang sudah ada tidak disentuh (nama, urutan, dan status tetap); kode baru ditambahkan di urutan terakhir.
- Tindakan bawaan baru yang namanya sudah dipakai tindakan aktif lain masuk dalam keadaan nonaktif dan dilaporkan di keluaran perintah: `Tindakan bawaan ":name" ditambahkan dalam keadaan nonaktif karena namanya sudah dipakai di :place.` (`:place` = nama cabang, atau `semua cabang`). Tindakan yang sudah ada tidak diubah.
- Data bawaan tidak menulis catatan aktivitas.

## 8. Catatan aktivitas

Kelompok `treatments` ("Bank tindakan"), subjek "Tindakan", dengan aksi `create_treatment` ("Tambah tindakan") dan `update_treatment` ("Ubah tindakan"). Properti: `code`, `branch_id`, serta `before` dan `after` yang berisi `name` dan `is_active`. Catatan ditulis di transaksi yang sama dengan perubahannya; bila pencatatan gagal, perubahan batal.

Hanya Superadmin yang melihat catatan kelompok ini. Lingkup lihat diatur [10-reports-audit](../10-reports-audit/spec.md#42-audit-log-halaman); masa simpannya diatur [04-security-privacy](../../04-security-privacy.md#kelompok-dan-masa-simpan).

## 9. Keputusan & alasan

Dasar aturan di berkas ini adalah keputusan user 23 Des 2026:

1. Bank tindakan memakai tabel baru yang terhubung ke tabel lain.
2. Pemilik sistem menyediakan tindakan bawaan dalam berkas JSON; isinya masuk otomatis saat klinik baru disiapkan, bersama data klinik.
3. Tindakan yang ditambahkan Superadmin berlaku di semua cabang.
4. Tindakan yang ditambahkan Admin cabang hanya berlaku di cabangnya.
5. Superadmin bisa melihat tindakan semua cabang, termasuk yang hanya ada di satu cabang.
6. Tindakan bawaan tidak bisa dihapus; Superadmin hanya bisa menonaktifkannya.
7. Isi 25 tindakan bawaan sudah benar.
8. Paket `cmdk` boleh ditambahkan.

Keputusan turunan:

- D-995 — Aturan bank tindakan dimiliki domain rekam medis di berkas pecahan ini, karena daftar tindakan dipakai rekam medis.
- D-996 — Hak bank tindakan memakai izin yang sudah ada dengan pola Policy Pengaturan sistem, dan tindakan cabang lain dijawab 404, sehingga tidak ada izin baru dan keberadaan data cabang lain tidak bocor.
- D-997 — Nama kembar dijaga kunci baris klinik ditambah indeks unik pada kolom virtual, karena indeks unik MySQL menganggap nilai kosong selalu berbeda dan tidak bisa membandingkan lingkup semua cabang dengan lingkup satu cabang.
- D-998 — Isi pesan bentrok mengikuti peran: nama cabang hanya sampai kepada yang memang boleh mengetahuinya.
- D-999 — Seeder hanya menambah kode yang belum ada dan memasukkan bawaan yang bentrok dalam keadaan nonaktif, sehingga pekerjaan klinik tidak tertimpa dan tidak berubah diam-diam.
- D-1000 — Tindakan bawaan punya kode tetap dan urutan tampil, sehingga seeder mengenalinya tanpa bergantung pada nama.
- D-1001 — Catatan aktivitas bank tindakan punya kelompok sendiri `treatments` dengan masa simpan yang dapat diatur, dan hanya Superadmin yang melihatnya, karena daftar kelompok bagi Admin cabang di [10-reports-audit](../10-reports-audit/spec.md#42-audit-log-halaman) tertutup, sama seperti kuota cabang dan WhatsApp; `branch_id` tetap dicatat.
- D-1002 — Nama tindakan bawaan dan cabang sebuah tindakan tidak dapat diubah lewat permintaan apa pun, sehingga arti data yang sudah dipakai tidak bergeser.
- D-1003 — Spasi berlebih pada nama dirapikan sebelum diperiksa dan disimpan, sehingga dua ejaan yang hanya berbeda spasi tidak lolos sebagai dua tindakan.
- D-1005 — Halaman pengelolaan menampilkan daftar utuh; saringan cabang menampilkan semua yang berlaku di cabang itu, baris yang tidak boleh diubah tidak punya tombol Ubah, dan status aktif hanya diatur saat mengubah, sehingga pemakai melihat persis apa yang bisa dipilih dokter dan tidak ditawari aksi yang akan ditolak.
