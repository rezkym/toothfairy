# Temuan selisih kode dan dokumen — C

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen di cakupan orchestrator C, untuk diputuskan user |
| Sumber kebenaran | Kode di commit `52c8d6b` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Dokumen lama](../../project_doc/), `peta-migrasi-*.md` bila sudah tersedia |

Temuan dinomori T-C001 dan seterusnya sesuai §6 kontrak struktur. Setiap temuan berstatus **Menunggu user** sampai keputusan dicatat. Isi tiap temuan ada di berkas per topik pada tabel di bawah.

| Nomor | Judul | Berkas | Status |
|---|---|---|---|
| T-C001 | Teks paginasi lama masih tersimpan di primitif kit dan test | [temuan-c-1-desain.md](temuan-c-1-desain.md) | Terjawab |
| T-C002 | Aturan keadaan kosong bertentangan dengan animasi Data Table | [temuan-c-1-desain.md](temuan-c-1-desain.md) | Terjawab |
| T-C003 | Komponen kit memuat ukuran tetap yang ditulis langsung | [temuan-c-1-desain.md](temuan-c-1-desain.md) | Terjawab |
| T-C004 | Aturan warna dan ukuran untuk PDF belum ditentukan | [temuan-c-1-desain.md](temuan-c-1-desain.md) | Terjawab |
| T-C005 | Varian dan rel sidebar kit tanpa pemakai produksi | [temuan-c-1-desain.md](temuan-c-1-desain.md) | Terjawab |
| T-C006 | Animasi tinggi odontogram memakai durasi dan kurva lokal | [temuan-c-1-desain.md](temuan-c-1-desain.md) | Terjawab |
| T-C007 | Notasi Tailwind berbasis skala dan rumus tata letak belum tercakup | [temuan-c-1-desain.md](temuan-c-1-desain.md) | Terjawab |
| T-C008 | Standar aksesibilitas: tetap WCAG 2.1 AA atau naik ke WCAG 2.2 AA | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C009 | Ambang tata letak menu bagian pasien berbeda di glosarium | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C010 | Walk-in mempunyai dua tombol Cari dengan konteks berbeda | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C011 | Format bulan kalender kit masih dikerjakan di komponen | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C012 | Prinsip brand masih menyebut latar mint dan ukuran huruf umum | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C013 | Istilah kode verifikasi di layar pasien belum baku | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C014 | Pesan galat kalender lama masih tercantum bersama teks aktif | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C015 | Nama aksesibel strip tanggal booking belum memiliki aturan sendiri | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C016 | Teks tombol probing belum dicatat bersama kontrol odontogram | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C017 | Label Unduh untuk berkas belum tercakup di daftar kata baku | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C018 | Judul awal punya cadangan nama berbeda | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C019 | Metadata glosarium masih mengarah ke PRD v1.5 | [temuan-c-2-teks-aksesibilitas.md](temuan-c-2-teks-aksesibilitas.md) | Terjawab |
| T-C020 | Inventaris paket langsung belum mencakup komponen kit dan pin platform | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C021 | Tabel CI kurang tepat soal waktu, urutan job dan cache | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C022 | Lokasi fixture, harness dan data golden frontend belum diatur | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C023 | Pencatat kejadian pendaftaran memiliki dua metode publik | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C024 | FormRequest pengaturan akun memakai otorisasi berbasis pemilik sesi | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C025 | Format commit proyek lebih ketat dan belum mengatur perubahan tidak kompatibel | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C026 | Nama branch proyek menambah tipe, ID tiket dan aturan tanda hubung | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C027 | Dua variabel di contoh env belum tercatat di inventaris | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C028 | Chisel masih tercantum setelah skrip pemasangan kit dihapus | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C029 | Command contoh inspire masih terdaftar | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C030 | Komentar PHPStan di CI menyebut migrasi di luar lingkup analisis | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C031 | Aturan ekspor Git masih merujuk workflow lama | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C032 | Metadata scaffold masih tersisa di manifest dan lockfile | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C033 | Statistik authorize di panduan mencatat potret lama | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C034 | Inventaris test WhatsApp masih memuat hitungan lama | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C035 | Aturan data periodik belum membedakan jam lokal kalender | [temuan-c-3-engineering.md](temuan-c-3-engineering.md) | Terjawab |
| T-C036 | Hak kelola kondisi gigi menurut role atau izin | [temuan-c-4-odontogram.md](temuan-c-4-odontogram.md) | Terjawab |
| T-C037 | ODONTO-04 masih memerlukan keputusan tentang perbandingan antarkunjungan | [temuan-c-4-odontogram.md](temuan-c-4-odontogram.md) | Terjawab |
| T-C038 | ODONTO-05 belum mendefinisikan kaitan isian gigi dengan tindakan | [temuan-c-4-odontogram.md](temuan-c-4-odontogram.md) | Terjawab |
| T-C039 | Keunikan label kondisi bergantung pada collation kolom | [temuan-c-4-odontogram.md](temuan-c-4-odontogram.md) | Terjawab |
| T-C040 | Aksi hapus foreign key dan entitas kondisi gigi belum dicatat lengkap | [temuan-c-4-odontogram.md](temuan-c-4-odontogram.md) | Terjawab |
| T-C041 | Simpan jenis gigi yang sama tetap mencatat audit | [temuan-c-4-odontogram.md](temuan-c-4-odontogram.md) | Terjawab |
| T-C042 | Bayangan dan jarak grafik odonto belum memakai utilitas desain yang tercatat | [temuan-c-4-odontogram.md](temuan-c-4-odontogram.md) | Terjawab |
| T-C043 | Variabel CSS animasi garis dan skala cadangan belum dicatat | [temuan-c-4-odontogram.md](temuan-c-4-odontogram.md) | Terjawab |
| T-C044 | Konstanta ukuran piksel di geometri kalender belum tercatat sebagai pengecualian aturan | [temuan-c-5-kalender.md](temuan-c-5-kalender.md) | Terjawab |
| T-C045 | Dua dokumen berbeda soal tombol Spasi pada kotak yang tidak bisa diseret | [temuan-c-5-kalender.md](temuan-c-5-kalender.md) | Terjawab |
| T-C046 | Pintu walk-in di kalender masih ditulis satu jalur "ruang kosong blok sesi" | [temuan-c-5-kalender.md](temuan-c-5-kalender.md) | Terjawab |
| T-C047 | Penjaga token kalender tidak memindai folder `panels/` | [temuan-c-5-kalender.md](temuan-c-5-kalender.md) | Terjawab |
| T-C048 | Kelas grid arbitrer di panel walk-in kalender | [temuan-c-5-kalender.md](temuan-c-5-kalender.md) | Terjawab |
| T-C049 | Teks galat memuat kalender di dokumen teks UI tidak ada di kode | [temuan-c-5-kalender.md](temuan-c-5-kalender.md) | Terjawab |
| T-C050 | Komposisi dashboard asisten di dokumen layar masih memuat banner dan pemilih tanggal lama | [temuan-c-5-kalender.md](temuan-c-5-kalender.md) | Terjawab |
| T-C051 | Angka dan nomor baris test kalender di dokumen testing tidak cocok dengan berkas | [temuan-c-5-kalender.md](temuan-c-5-kalender.md) | Terjawab |
| T-C052 | Tujuan tautan notifikasi permintaan delegasi kini memuat parameter tab | [temuan-c-6-notifikasi.md](temuan-c-6-notifikasi.md) | Terjawab |
| T-C053 | Target performa rekap harian dan halaman tidak punya uji dan tidak punya jadwal pembuktian | [temuan-c-7-laporan-audit.md](temuan-c-7-laporan-audit.md) | Terjawab |
| T-C054 | REPORT-01 belum mencerminkan dashboard kalender asisten | [temuan-c-7-laporan-audit.md](temuan-c-7-laporan-audit.md) | Terjawab |
| T-C055 | Seed teks persetujuan versi 1 langsung aktif dan masih berisi tempat kosong, tetapi dokumen menyebutnya draf | [temuan-c-8-pengaturan-admin.md](temuan-c-8-pengaturan-admin.md) | Terjawab |
| T-C056 | Batas atas 65535 pada semua masukan kuota belum tercatat dan tidak punya keputusan | [temuan-c-8-pengaturan-admin.md](temuan-c-8-pengaturan-admin.md) | Terjawab |
| T-C057 | OPS-08 hanya dipenuhi sebelum pengiriman; kegagalan setelahnya tidak diberitahukan ke pasien | [temuan-c-9-whatsapp.md](temuan-c-9-whatsapp.md) | Terjawab |
| T-C058 | Alamat listen service WhatsApp: dokumen sistem belum mengikuti variabel HOST | [temuan-c-9-whatsapp.md](temuan-c-9-whatsapp.md) | Terjawab |
| T-C059 | Tabel status dan teks keamanan service WhatsApp belum mengikuti kontrak health dan jumlah endpoint | [temuan-c-9-whatsapp.md](temuan-c-9-whatsapp.md) | Terjawab |
| T-C060 | Negasi `not->toContain` dengan banyak nilai di test kebocoran belum punya aturan dan semantiknya belum diverifikasi | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C061 | `withoutVite()` dan `component(…, false)` masih dipakai pada halaman yang sudah ada, padahal dokumen menyebutnya sementara | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C062 | Timeout Browser pada run paralel dicatat sebagai beban dan dibuktikan hijau lewat run ulang | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C063 | Aturan TDD tidak mengatur test karakterisasi untuk refactor tanpa perubahan perilaku | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C064 | Banyak catatan bukti di dokumen testing merujuk berkas log yang tidak ikut git | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C065 | Opsi hapus dan terbit ulang sesi kosong ditunda sebagai "temuan terbuka", tetapi tidak ada entri terbukanya | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C066 | Batas jumlah id aksi massal ditulis 1..20, kode memakai 50 | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C067 | Aturan seeder uji "production dan staging nol query" sudah diganti D-394, tetapi catatan tiket masih memuatnya | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C068 | Nama dan lokasi test pembatasan menu pasien-akun di catatan tiket tidak cocok dengan kode | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C069 | Domain pemilik toleransi keterlambatan dokter belum jelas | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C070 | Penamaan berkas test Browser `*FlowTest` disebut pola, tetapi repo memakai dua pola | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C071 | Penempatan pola test "notifikasi setelah commit": domain 03, 09, atau pola umum | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C072 | Penempatan aturan seeder uji jadwal dan sesi: domain 03, 04, atau 11 | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C073 | Penempatan test job kirim OTP lupa password: domain 01 atau 12 | [temuan-c-10-testing.md](temuan-c-10-testing.md) | Terjawab |
| T-C074 | Tidak ada test yang membuktikan Spasi membuka panel pada kotak tanpa `can_drag` | [temuan-c-5-kalender.md](temuan-c-5-kalender.md) | Terjawab |
| T-C075 | Batas atas 65535 juga dipakai untuk isian menit (toleransi terlambat dan durasi sesi), belum tercatat dan belum punya keputusan | [temuan-c-8-pengaturan-admin.md](temuan-c-8-pengaturan-admin.md) | Terjawab sebagian (bagian 2 menunggu sesi keterlambatan) |
