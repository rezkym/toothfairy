# Temuan C — 4. Odontogram

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen untuk odontogram dan katalog kondisi gigi (domain 07), untuk diputuskan user |
| Sumber kebenaran | `resources/js/components/odontogram/`, `app/` dan `database/` terkait kondisi gigi (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks temuan C](temuan-c.md) |

## 4. Odontogram

### T-C036 — Hak kelola kondisi gigi menurut role atau izin
- Dokumen lama & bagian: `project_doc/10-decision-log.md` §1 D-215, D-242 butir 4 dan D-244 P4 (baris 247, 274, 276), `project_doc/03-system-design.md` §2.2 dan §4 (baris 960–962, 1593) serta `project_doc/07-security.md` §7 (baris 213).
- Bukti kode: `app/Policies/ToothConditionPolicy.php:10–23`, `app/Http/Controllers/Admin/ToothConditionController.php:22`, `database/seeders/RoleAndPermissionSeeder.php:36` dan `tests/Feature/Admin/ToothConditionManagementTest.php:249–290`.
- Jenis: dokumen-bertentangan.
- Uraian: D-242 menyebut kelola kondisi gigi khusus Superadmin, dan ringkasan sistem mensyaratkan role itu. D-215, kontrak kondisi gigi dan Policy memeriksa `settings.manage`. D-244 P4 mempertahankan izin langsung untuk pemegang non-Admin secara umum. Test saat ini mengharapkan izin langsung pada akun non-Admin berlaku, Admin bawaan dilarang, dan Superadmin tanpa izin juga dilarang. Catatan keamanan lama menyebut Admin dengan izin eksplisit boleh, sedangkan test terkait sekarang menggunakan akun non-Admin.
- Opsi: (a) User menegaskan khusus role Superadmin sesuai D-242, dengan `settings.manage` tetap diwajibkan, lalu sesuaikan Policy, test dan dokumen dalam tiket khusus. (b) User menegaskan aturan izin D-215 dengan cakupan non-Admin D-244 P4, lalu selaraskan dokumen.
- Rekomendasi: (a), karena keputusan user D-242 menyebut kondisi gigi secara khusus dan opsi ini juga mempertahankan pemeriksaan izin. Konfirmasi cakupan P4 sebelum memperbarui test.
- Dampak bila dibiarkan: dokumentasi hak akses dan test penjaga dapat menghasilkan aturan berbeda untuk akun yang mendapat izin langsung.
- Asal & tujuan: P4a-01 → `domains/07-odontogram/spec.md`, `domains/07-odontogram/backend.md`, milik B: `domains/02-access-organization/spec.md` dan `04-security-privacy.md`.
- Status: Terjawab (6 Des 2026, jawaban user lewat sesi hak akses: (a) kelola kondisi gigi hanya Superadmin dengan izin settings.manage tetap diperiksa, izin langsung per akun dihapus dan D-244 P4 batal; Policy dan test disesuaikan di pekerjaan terpisah; D-439)

### T-C037 — ODONTO-04 masih memerlukan keputusan tentang perbandingan antarkunjungan
- Dokumen lama & bagian: `project_doc/01-prd.md` §6.6A (baris 507), `project_doc/03-system-design.md` §2.2 (baris 284–286), `project_doc/05-backend-schema.md` §4.8.7 (baris 475–482) dan `project_doc/design/04-components.md` §12.5 (baris 581–588).
- Bukti kode: `app/Http/Resources/StaffOdontogramResource.php:29–48`, `app/Support/LatestOdontogram.php:25–41` dan `routes/staff.php:42–44`.
- Jenis: kode-melanggar-dokumen.
- Uraian: PRD meminta riwayat perubahan gigi yang dapat dibandingkan antarkunjungan. Tampilan menyediakan entri kunjungan dan satu kondisi terakhir per pasangan gigi dan permukaan. Dokumen teknis dan desain menyebut perbandingan riwayat penuh sebagai sisa D-180. Entri lama disimpan, tetapi props odontogram tidak menyediakan rangkaian riwayat per gigi.
- Opsi: (a) Buat tiket perbandingan riwayat sesuai kriteria PRD setelah bentuk perilaku disetujui. (b) User menetapkan kriteria cukup dengan tampilan per kunjungan dan kondisi terakhir. (c) Tandai sebagai kebutuhan tertunda dengan keputusan ruang lingkup yang eksplisit.
- Rekomendasi: (a), karena memenuhi kriteria yang masih tertulis. Pakai (c) bila user ingin menjadwalkannya kemudian.
- Dampak bila dibiarkan: tim dapat menutup ODONTO-04 sementara kemampuan membandingkan riwayat per gigi masih belum disepakati.
- Asal & tujuan: P4a-02 → `domains/07-odontogram/spec.md` dan `domains/07-odontogram/backend.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) fitur perbandingan riwayat satu gigi antarkunjungan akan dibuat; rancangan perilaku disetujui user dulu (hal terbuka di 09-open-items), lalu pekerjaan kode terpisah; D-445)

### T-C038 — ODONTO-05 belum mendefinisikan kaitan isian gigi dengan tindakan
- Dokumen lama & bagian: `project_doc/01-prd.md` §6.6A (baris 508) dan `project_doc/05-backend-schema.md` §4.8.7 (baris 460–473).
- Bukti kode: `database/migrations/2026_11_12_013014_create_odontogram_entries_table.php:13–19`, `database/migrations/2026_11_12_013010_create_medical_records_table.php:13–17`, `app/Support/OdontogramEntries.php:29–37` dan `tests/Feature/Odontogram/SaveOdontogramTest.php:47–68`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: isian gigi menyimpan catatan dan merujuk kunjungan. Catatan medis menyimpan teks `treatment` untuk kunjungan yang sama. Tidak ada hubungan per entri gigi ke tindakan tertentu. PRD menyebut kaitan tindakan, sedangkan kriteria penerimaannya menyebut penyimpanan bersama kunjungan.
- Opsi: (a) User menegaskan kaitannya melalui kunjungan dan memperjelas kriteria. (b) User menetapkan kaitan per gigi dan menentukan model tindakan sebelum tiket terpisah dibuat. (c) Tunda penetapan bentuk kaitan dan catat kebutuhan terbuka.
- Rekomendasi: (a) jika user mengonfirmasi maksud “tersimpan bersama kunjungan” sudah mencukupi, karena kriteria itu dapat ditelusuri ke model dan test saat ini.
- Dampak bila dibiarkan: tim bisa mengira hubungan per tindakan sudah ada atau menambahkannya tanpa definisi kebutuhan klinik.
- Asal & tujuan: P4a-03 → `domains/07-odontogram/spec.md`, `domains/07-odontogram/data.md` dan milik B: `domains/06-clinical-records/data.md` (referensi `treatment`).
- Status: Terjawab (6 Des 2026, jawaban user: (a) kaitan isian gigi dengan tindakan lewat kunjungan dianggap cukup, kriteria PRD dijernihkan; D-446)

### T-C039 — Keunikan label kondisi bergantung pada collation kolom
- Dokumen lama & bagian: `project_doc/05-backend-schema.md` §4.8.6 (baris 447–455) dan `project_doc/03-system-design.md` §2.2 (baris 962).
- Bukti kode: `app/Http/Requests/Admin/StoreToothConditionRequest.php:20`, `app/Http/Requests/Admin/UpdateToothConditionRequest.php:24`, `database/migrations/2026_11_12_013013_create_tooth_conditions_table.php:13–14`, `config/database.php:57,77` dan `tests/Feature/Admin/ToothConditionManagementTest.php:218–229`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: aplikasi menjalankan `Rule::unique` untuk label, dan database menentukan cara membandingkan huruf. Kolom `label` tidak mendeklarasikan collation atau indeks unik sendiri. Konfigurasi MySQL memiliki collation bawaan tanpa membedakan huruf besar/kecil dan dapat diberi pengaturan lain. Mekanisme validasi aplikasi di dokumen benar, tetapi ketergantungannya pada collation kolom belum dinyatakan.
- Opsi: (a) Dokumentasikan collation yang diperlukan dan verifikasi schema lingkungan. (b) Tetapkan collation pada kolom agar aturan tidak bergantung pada default lingkungan, lewat migrasi yang disetujui. (c) Buat perbandingan eksplisit di aplikasi dengan aturan yang disepakati.
- Rekomendasi: (a), karena kontrak dapat dijelaskan sambil menjaga skema saat ini. Pertimbangkan (b) jika lingkungan harus mendukung collation yang berbeda.
- Dampak bila dibiarkan: skema baru dengan collation peka huruf dapat menerima pasangan label yang ditolak pada skema bawaan.
- Asal & tujuan: P4a-04 → `domains/07-odontogram/data.md` dan `domains/07-odontogram/backend.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) collation yang dibutuhkan untuk keunikan nama kondisi gigi dicatat, dengan pemeriksaan database tiap lingkungan (07-environments); D-447)

### T-C040 — Aksi hapus foreign key dan entitas kondisi gigi belum dicatat lengkap
- Dokumen lama & bagian: `project_doc/05-backend-schema.md` §4.8.7 (baris 460–475) dan `project_doc/04-erd.md` diagram klinis (baris 204–211, 234–241).
- Bukti kode: `database/migrations/2026_11_12_013014_create_odontogram_entries_table.php:11–24`, `database/migrations/2026_11_12_013013_create_tooth_conditions_table.php:11–20` dan `tests/Feature/Database/OdontogramEntriesSchemaTest.php:33–38`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: empat FK odontogram memakai `restrictOnDelete` di migrasi dan rincian tabel lama tidak menyebut aksi hapusnya. Diagram lama merujuk `TOOTH_CONDITIONS` tanpa blok entitas dan meringkas kolom pada `ODONTOGRAM_ENTRIES`.
- Opsi: (a) Catat kolom dan aksi FK lengkap di data domain, dengan ERD lintas domain mengikuti format U-B2. (b) Tautkan migrasi sebagai satu-satunya rincian kolom dan aksi hapus.
- Rekomendasi: (a), karena tiap FK penting untuk menjaga baris klinis dan U-B2 sudah menetapkan lokasi definisi lengkap.
- Dampak bila dibiarkan: migrasi berikutnya dapat menyalin FK dengan aksi hapus yang berbeda.
- Asal & tujuan: P4a-08 → `domains/07-odontogram/data.md` dan milik B: `03-data-model.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) kolom dan aksi hapus lengkap tabel odontogram ditulis di domains/07-odontogram/data.md, perilaku tetap; bersama T-B020; D-443)

### T-C041 — Simpan jenis gigi yang sama tetap mencatat audit
- Dokumen lama & bagian: `project_doc/03-system-design.md` §2.2 (baris 288–297) dan `project_doc/05-backend-schema.md` §4.8.7a–§4.8.7b (baris 507–524).
- Bukti kode: `app/Actions/Periodontal/SetPatientDentition.php:29–35` dan `app/Actions/Periodontal/SavePeriodontalTooth.php:28–30`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: Action jenis gigi menjalankan simpan preferensi dan menulis audit walaupun nilai lama dan baru sama. Simpan periodontal punya pemeriksaan kesamaan sebelum tulis dan audit. Dokumen dentition mencatat adanya audit, tanpa menjelaskan simpan ulang nilai yang sama atau efeknya pada `set_by_user_id`.
- Opsi: (a) Tegaskan bahwa setiap simpan preferensi diaudit dan pihak penyetel terakhir dicatat. (b) Lewati simpan dan audit jika keadaan bisnis identik. Tentukan lebih dulu arti perubahan aktor dan pembuatan preferensi kosong pertama kali.
- Rekomendasi: (a) sampai user menetapkan bahwa audit hanya bermakna saat nilai jenis gigi berubah, karena aksi saat ini juga merekam aktor penyetel.
- Dampak bila dibiarkan: pembaca audit dapat menafsirkan tiap peristiwa sebagai perubahan jenis gigi.
- Asal & tujuan: P4a-07 → `domains/07-odontogram/backend.md` dan `domains/07-odontogram/data.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) setiap simpan jenis gigi dicatat termasuk nilai yang sama dan memperbarui penyetel terakhir; D-442)

### T-C042 — Bayangan dan jarak grafik odonto belum memakai utilitas desain yang tercatat
- Dokumen lama & bagian: `project_doc/06-code-style.md` §C6 (baris 458–462), `project_doc/design/02-design-tokens.md` §8 dan §13 (baris 242–259, 330–336).
- Bukti kode: `resources/js/components/odontogram/arch-flags.tsx:55`, `resources/js/components/odontogram/arch-tooth.tsx:167` dan `resources/js/components/odontogram/tooth-inspector-style.ts:5–6`.
- Jenis: kode-melanggar-dokumen.
- Uraian: `arch-flags` menyusun bayangan inset sendiri dengan 1px. Jarak `arch-tooth` memakai kelas arbitrer yang menghitung jarak dari dua token yang sudah ada. Ambang 17,5rem inspector sudah berstatus terbuka pada §13 dan tetap menjadi keputusan tersendiri.
- Opsi: (a) Pakai ring atau outline token untuk batas inset dan pindahkan rumus jarak ke utilitas odontogram bernama. (b) Ajukan token bayangan khusus bila bentuk batas saat ini perlu dipertahankan. (c) Biarkan sampai aturan ambang inspector diputuskan.
- Rekomendasi: (a), karena batas inset dan penamaan jarak dapat dirapikan tanpa ikut memilih ambang inspector.
- Dampak bila dibiarkan: pola bayangan mentah dapat disalin dan rumus jarak dapat dibuat ulang di komponen lain.
- Asal & tujuan: P1-04 + P4a-05 (sebagian) → `domains/07-odontogram/ui.md`, `design/02-design-tokens.md` dan `05-code-style.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) bayangan dan jarak grafik gigi dirapikan memakai token resmi di pekerjaan kode terpisah, ambang lebar panel tetap keputusan tersendiri; D-449)

### T-C043 — Variabel CSS animasi garis dan skala cadangan belum dicatat
- Dokumen lama & bagian: `project_doc/design/02-design-tokens.md` §13 (baris 318–336).
- Bukti kode: `resources/css/odontogram.css:74–76,111–115,730–740,1391–1399`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: `--odo-mm` memiliki cadangan 5px di `.odo-arch-inner`. `--odo-line-delay` diatur 480ms pada garis tulang, 420ms pada garis gusi detail dan 600ms pada garis tulang/pita detail. `--odo-line-dash` adalah hasil hitung dari skala garis. §13 belum mencatat nilai cadangan dan cakupan lokal variabel tersebut, serta menggambarkan semua nilai berada di `:root`.
- Opsi: (a) Catat nilai cadangan, konteks jeda dan rumus turunan sesuai CSS saat ini. (b) Ajukan token durasi bersama jika peninjauan visual menunjukkan ketiga jeda dapat disatukan.
- Rekomendasi: (a), karena pembaca perlu tahu konteks setiap nilai sebelum menyatukan animasi.
- Dampak bila dibiarkan: perubahan durasi atau skala dapat melewatkan pemakaian yang ditetapkan pada selector lokal.
- Asal & tujuan: P4a-09 → `design/02-design-tokens.md` dan `domains/07-odontogram/ui.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) nilai cadangan, konteks jeda 420/480/600 ms dan rumus turunan dicatat di dokumen token; D-450)
