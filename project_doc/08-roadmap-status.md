# 08 — Roadmap dan status

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: pekerjaan apa yang sudah selesai, apa yang sengaja ditunda, apa yang belum masuk `staging`, dan apa yang menjadi langkah berikutnya. |
| Sumber kebenaran | `project_doc/09-implementation-plan.md` lama (commit `52c8d6b`; milestone M0–M13), riwayat git (`staging`, `main`, tag `v0.0.1-alpha`, cabang eksperimen), `project_doc/10-decision-log.md` lama (commit `52c8d6b`; penundaan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md), [01-product.md](01-product.md), [09-open-items.md](09-open-items.md), [06-testing.md](06-testing.md), [07-environments.md](07-environments.md), [AGENTS.md](../AGENTS.md) |

Berkas ini hanya memuat status. Aturan produk ada di [01-product.md](01-product.md); pertanyaan yang belum diputuskan dan pekerjaan kode yang belum dikerjakan ada di [09-open-items.md](09-open-items.md). Rincian per tiket tidak dibawa: tiket dan microtask hanya ada di riwayat git.

## Status milestone

Posisi cabang saat dokumen ini diselaraskan:

| Cabang | Posisi |
|---|---|
| `staging` | `52c8d6b` (5 Desember 2026); berisi semua milestone di bawah. |
| `main` | `d7b85de`, hasil gabung `staging` lewat PR #1; isi pohonnya sama dengan `staging`. |
| Tag rilis | `v0.0.1-alpha` pada `cd7e2f0` (5 Desember 2026). |

| Milestone | Isi | Status |
|---|---|---|
| M0 | Scaffold dan fondasi | Selesai |
| M1 | Akun, registrasi, login, persetujuan | Selesai |
| M2 | Organisasi, dokter, asisten, akses | Selesai |
| M3 | Jadwal dan sesi | Selesai |
| M4 | Pendaftaran | Selesai |
| M5 | Antrean dan polling | Selesai |
| M6 | Klinis | Selesai |
| M7 | OTP WhatsApp | Selesai |
| M8 | Laporan, admin, audit | Selesai |
| M9 | QA, UAT, serah terima | Sebagian: hanya tahap pertama test otomatis yang selesai; sisanya ada di [Yang ditunda](#yang-ditunda) |
| M10 | Fase 2: Admin per cabang dan akun | Selesai |
| M11 | Fase 2: perbaikan lanjutan | Selesai |
| M12 | Fase 3: eksperimen masuk `staging`, tabel dan paginasi, UI kit, menu | Selesai |
| M13 | Fase 4: Data Table TanStack untuk delapan daftar, walk-in dicabut dari dokter | Selesai |

Pekerjaan sesudah M13 yang sudah masuk `staging`:

| Pekerjaan | Isi | Status |
|---|---|---|
| Integrasi Data Table dan penyelarasan dokumen | Data Table untuk semua daftar, pengaturan bar, tanggal, paginasi, tab dan filter laporan di ponsel | Masuk `staging` (30 November 2026) |
| Integrasi `pre-staging` | Tiga fitur: Data Table, profil pasien dua kolom, kalender asisten versi 2 | Masuk `staging` (4 Desember 2026) atas izin user |
| Docker staging | Grup `toothfairy_staging` di port 8080; layanan WhatsApp memakai Baileys 7.0.1 | Selesai; langkah menjalankan ada di [07-environments.md](07-environments.md#docker-staging) |
| Rilis `v0.0.1-alpha` dan CI GitHub | PR ke `staging`, CI sebelum merge, `staging` digabung ke `main` oleh user | Selesai; cara kerja CI ada di [06-testing.md](06-testing.md#ci) |

## Di luar staging

Cabang berikut berisi pekerjaan yang belum masuk `staging`. Tidak ada yang digabung tanpa izin user.

| Cabang | Posisi terhadap `staging` | Isi dan status |
|---|---|---|
| `experimental/google-analytics-cabang` | 21 commit di depan (kepala `41f600b`, 6 Desember 2026) | Google Analytics 4 per cabang; siap digabung; push dan merge dilakukan user. |
| `experimental/odontogram-interaktif` | 45 commit di depan | Eksperimen odontogram lama; isinya sudah dibawa ulang secara bersih ke `staging` di M12, jadi cabang ini tidak digabung. |
| `experimental/odontogram-legenda-detail` | 43 commit di depan | Sama seperti di atas. |
| `experiment/ui-mirip-referensi` | 9 commit di depan | Sama seperti di atas. |

`main` hanya diubah atas izin user; gabung `staging` ke `main` selalu lewat PR yang digabung user.

## Yang ditunda

Butir berikut sengaja belum dikerjakan. Tidak ada yang dimulai tanpa perintah user.

| Butir | Keadaan |
|---|---|
| Uji beban k6 (tiket T9.2) | Belum dibuat; folder `tests/Load` belum ada; k6 belum terpasang dan cara memasangnya masih [VERIFIKASI]. Target performa belum terbukti: [OQ-112](09-open-items.md#oq-112). Sebaiknya dikerjakan sebelum data nyata. |
| Uji keamanan resmi (tiket T9.3) | Belum dikerjakan. Hal yang dicek langsung oleh user (T9.3a) tidak termasuk di sini. Sebaiknya dikerjakan sebelum data nyata. |
| UAT bersama klinik (tiket T9.4) | Belum dimulai; dikerjakan setelah semua pekerjaan lain selesai. Mencakup template UAT (`project_doc/uat/`), laporan QA, dan panduan pengguna per peran. |
| README developer dan manual pengguna (tiket T9.5) | Belum dibuat; tempat penyimpanan hasil ditentukan saat pekerjaan dimulai. Mencakup prosedur re-pair WhatsApp. |
| Uji di perangkat nyata | Pairing WhatsApp, unggah banyak berkas, salin ke clipboard, dan pembaca layar (VoiceOver/NVDA, [OQ-64](09-open-items.md#oq-64)) belum diuji. |
| Rombak penuh odontogram | Ditunda; rancangan ulang belum menjadi tiket: [OQ-26](09-open-items.md#oq-26). |
| Prosedur cadangan produksi | Cadangan di luar MVP; prosedur cadangan untuk produksi belum ada: [OQ-139](09-open-items.md#oq-139). |
| Fitur starter kit yang dihapus | Autentikasi dua langkah, passkey, verifikasi email, reset lewat email, dan hapus akun sendiri tidak ada dan tidak akan dibuat. |
| Usulan penyempurnaan UX berikutnya | Belum menjadi tiket; menunggu pembahasan dengan user. |
| Bukti merah lama untuk enam test fondasi | Ditunda. |

## Pelacakan pekerjaan kode terpisah

Berkas ini memiliki **status** tiap pekerjaan; **isi** tiap butir (apa yang dikerjakan, berkas, keputusan terkait) hanya ditulis di [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah) dan tidak disalin ke sini. Cara kerja per paket dan gelombang: [AGENTS.md](../AGENTS.md) §7 dan [05-code-style.md](05-code-style.md#75-branch-dan-alur-menuju-staging).

- **No:** nomor tetap butir di 09. Butir yang dipecah memakai huruf (`PK-17a`), bagian paket WhatsApp memakai `PK-44.N`, dan butir yang satu pekerjaan dengan butir lain ditulis di kolom Pekerjaan sebagai "digabung dengan" atau "sama dengan"; keduanya punya gelombang dan paket yang sama.
- **Gelombang:** urutan besar pengerjaan: G1 sampai G7, lalu butir terakhir. Tanda "—" berarti gelombangnya belum ditetapkan. Satu nomor satu gelombang. Gelombang dimulai bila prasyarat keras dari gelombang sebelumnya sudah di `staging`. Butir yang prasyaratnya ada di gelombang yang sama baru dimulai setelah paket prasyarat itu masuk `pre-staging` ([05-code-style.md](05-code-style.md#75-branch-dan-alur-menuju-staging)).
- **Paket:** satu paket = satu mandor = satu branch. Paket gelombang 1 sampai 7 sudah ditetapkan; untuk butir terakhir kolom ini diisi "ditetapkan sebelum gelombang dimulai". Orchestrator utama memutuskan pembagian paketnya dari kode terbaru dan melaporkannya ke user; PR status gelombang sebelumnya menuliskannya di kolom ini.
- **Prasyarat keras:** nomor yang harus sudah selesai sebelum butir ini boleh dimulai; keterangan dalam kurung berarti hanya bagian itu yang menunggu. Tanda "—" berarti tidak ada. Hubungan yang hanya "sebaiknya lebih dulu" (berkas yang sama) tidak dicatat di sini dan dipakai saat menetapkan paket.
- **Status:** `belum`, `di pre-staging`, atau `di staging`. Awalnya semua `belum`. PR paket mengubah barisnya menjadi `di pre-staging` (benar saat PR itu digabung). Sebelum PR `pre-staging` ke `staging` di akhir gelombang, satu PR kecil ke `pre-staging` oleh worker dokumen mengubah baris gelombang itu menjadi `di staging`, memperbarui "Nomor berikutnya" di [09-open-items.md](09-open-items.md) dan kolom Paket gelombang berikutnya. Keadaan sedang dikerjakan atau menunggu user hanya dilaporkan orchestrator utama ke user dan tidak ditulis di sini.

Urutan jalan gelombang 1 (paling banyak dua mandor bersamaan): paket `G1-hak-akses` bersama `G1-keamanan`, lalu `G1-rekam-medis` bersama `G1-cabang`. Urutan dalam paket: `G1-hak-akses` PK-07 lalu PK-11; `G1-rekam-medis` PK-12, PK-13, lalu PK-16 (PK-16 memakai hasil PK-07 dan PK-12, jadi dimulai setelah `G1-hak-akses` masuk `pre-staging`); `G1-keamanan` PK-01 dan PK-03, PK-02 lalu PK-05, PK-04; `G1-cabang` PK-09 lalu PK-14.

Urutan jalan gelombang 2 (paling banyak dua mandor bersamaan): paket `G2-cabang` bersama `G2-antrean`, lalu `G2-sesi` setelah keduanya masuk `pre-staging`, karena PK-22, PK-27, dan PK-31 sama-sama menyentuh `SaveSession.php`, PK-23 dan PK-24 berbagi lima FormRequest dengan PK-29, dan batas sesi manual PK-23 memakai jam buka PK-15. Urutan dalam paket: `G2-cabang` PK-15, PK-06, PK-29, lalu PK-59; `G2-antrean` PK-31, PK-32, PK-33 (termasuk PK-37 bagian d), PK-34, PK-35, lalu PK-36; `G2-sesi` PK-22, PK-25, PK-27 (dengan PK-28a dan PK-28b), PK-23 (dengan PK-24), lalu PK-10.

Urutan jalan gelombang 3 (paling banyak dua mandor bersamaan): paket `G3-pasien` bersama `G3-jadwal`, karena tidak ada berkas yang sama. Urutan dalam paket: `G3-pasien` PK-17a (dengan PK-44.1), PK-18 (dengan PK-19), PK-20, lalu PK-21 (PK-20 dan PK-21 sama-sama mengubah `AddFamilyMember.php`); `G3-jadwal` PK-58, PK-26, lalu PK-38 (PK-26 memerlukan syarat jam buka dari PK-58, dan PK-26 bersama PK-38 mengisi satu kartu "perlu ditangani" yang sama).

Urutan jalan gelombang 4 (paling banyak tiga mandor bersamaan): paket `G4-mundur`, `G4-whatsapp`, dan `G4-laporan` dimulai bersama karena berkasnya terpisah (antrean, jadwal, dan kalender; layanan WhatsApp dan integrasinya; laporan, Pengaturan sistem, dan formulir tanggal). `G4-terlambat` dimulai setelah `G4-mundur` masuk `pre-staging`, karena rumus Terlambat memakai menit jadwal mundur dan keduanya menyentuh halaman antrean dan kalender asisten. Urutan dalam paket: `G4-laporan` PK-61, PK-65, lalu PK-39; dua angka PK-39 yang memakai riwayat jadwal mundur dikerjakan setelah `G4-mundur` masuk `pre-staging`, sedangkan dua angka lain, PK-61, dan PK-65 tidak menunggu. `G4-whatsapp` PK-44.2, PK-44.14, PK-44.3, PK-44.4, lalu PK-44.5, semuanya berurutan karena berkasnya sama dan tiap bagian memakai hasil bagian sebelumnya.

Urutan jalan gelombang 5 (paling banyak tiga mandor bersamaan; gelombang ini seluruhnya soal WhatsApp): tahap 1 `G5-otp` bersama `G5-masa-simpan`, karena `G5-otp` memasang tanda tangan baru, klien layanan, dan alur OTP lewat antrean layanan, sedangkan `G5-masa-simpan` hanya menyentuh Pengaturan sistem dan jadwal pembersihan. Tahap 2 `G5-pemberitahuan` bersama `G5-nomor`, setelah `G5-otp` masuk `pre-staging`. Tahap 3 `G5-antrean` bersama `G5-peringatan`, setelah `G5-pemberitahuan` dan `G5-nomor` masuk `pre-staging`. Tahap 4 `G5-jadwal-mundur` (PK-45), setelah `G5-antrean` masuk `pre-staging`. Terakhir `G5-periksa-kirim` (PK-69), ditambahkan atas persetujuan user 22 Des 2026 dan selesai sebelum gelombang ini naik ke `staging`, karena pemeriksaan "masih berlaku" tepat sebelum kirim berlaku untuk semua jenis pemberitahuan. Urutan dalam paket: `G5-otp` PK-44.6 (dengan PK-17b) dan PK-68; `G5-pemberitahuan` PK-44.8, PK-44.9, PK-44.P, lalu PK-28W; `G5-nomor` PK-44.10 (dengan PK-08). Dua perbaikan sampingan ikut digabung: tampilan tombol "Tampilkan selengkapnya" (`ExpandableText`) dan pemilih tanggal di test Browser.

Urutan jalan gelombang 6 (paling banyak tiga mandor bersamaan): paket `G6-simpanan` bersama `G6-bank-tindakan`, karena berkas kodenya terpisah. `G6-akses-superadmin` dimulai setelah `G6-simpanan` masuk `pre-staging`, karena keduanya mengubah test dan kode kalender yang sama. Lalu `G6-pakai-tindakan` dan `G6-riwayat-gigi` setelah ketiganya, bersamaan bila berkasnya tidak bertabrakan.

Urutan jalan gelombang 7 (paling banyak dua mandor bersamaan): paket `G7-simpan-bersamaan` bersama `G7-komponen-dasar`, karena berkasnya terpisah. Lalu `G7-gigi-kalender` bersama `G7-aksesibilitas`; `G7-gigi-kalender` menunggu `G7-komponen-dasar` masuk `pre-staging` karena keduanya mengubah `app.css` dan dokumen token. `G7-bersih-bersih` dikerjakan terakhir dan sendirian, karena memindahkan berkas pendukung yang dipakai puluhan test.

| No | Pekerjaan | Kelompok | Gelombang | Paket | Prasyarat keras | Status |
|---|---|---|---|---|---|---|
| PK-01 | Cookie sesi aman di contoh konfigurasi (digabung dengan PK-03) | Keamanan dan konfigurasi | G1 | G1-keamanan | — | di staging |
| PK-02 | Header keamanan global di aplikasi | Keamanan dan konfigurasi | G1 | G1-keamanan | — | di staging |
| PK-03 | Level log per lingkungan (digabung dengan PK-01) | Keamanan dan konfigurasi | G1 | G1-keamanan | — | di staging |
| PK-04 | Pembatas laju verifikasi OTP dan reset sandi | Keamanan dan konfigurasi | G1 | G1-keamanan | — | di staging |
| PK-05 | Alamat asli pengunjung lewat proxy tepercaya | Keamanan dan konfigurasi | G1 | G1-keamanan | — | di staging |
| PK-06 | Perluasan hak Admin cabang | Akses dan organisasi | G2 | G2-cabang | PK-09 (bagian zona waktu) | di staging |
| PK-07 | Hapus izin langsung per akun | Akses dan organisasi | G1 | G1-hak-akses | — | di staging |
| PK-08 | Kebijakan WhatsApp per cabang untuk Admin cabang (digabung dengan PK-44.10) | Akses dan organisasi | G5 | G5-nomor | PK-44.3, PK-07 | di staging |
| PK-09 | Zona waktu cabang hanya WIB, WITA, WIT | Akses dan organisasi | G1 | G1-cabang | — | di staging |
| PK-10 | Peringatan asisten bentrok lintas cabang | Akses dan organisasi | G2 | G2-sesi | — | di staging |
| PK-11 | Dokter nonaktif menutup praktik | Akses dan organisasi | G1 | G1-hak-akses | — | di staging |
| PK-12 | Izin edit rekam medis paling lama 30 hari | Akses dan organisasi | G1 | G1-rekam-medis | — | di staging |
| PK-13 | Dokter dan asisten menyunting lewat izin edit | Akses dan organisasi | G1 | G1-rekam-medis | — | di staging |
| PK-14 | Kontak bantuan dan nomor kontak cabang (digabung dengan PK-44.7) | Akses dan organisasi | G1 | G1-cabang | — | di staging |
| PK-15 | Jam buka cabang | Akses dan organisasi | G2 | G2-cabang | — | di staging |
| PK-16 | Hak ubah rekam medis dan masa simpan audit | Akses dan organisasi | G1 | G1-rekam-medis | — | di staging |
| PK-17a | Jeda kirim ulang OTP dan teks gagal (sama dengan PK-44.1) | Auth dan akun | G3 | G3-pasien | PK-14 (bagian teks gagal dengan nomor) | di staging |
| PK-17b | Coba ulang OTP di layanan dan hasil kirim (sama dengan PK-44.6) | WhatsApp dan notifikasi | G5 | G5-otp | PK-44.2, PK-44.4, PK-44.5 | di staging |
| PK-18 | Nama pasien ikut nama Profil (digabung dengan PK-19) | Auth dan akun | G3 | G3-pasien | — | di staging |
| PK-19 | Uji Profil tidak mengubah pendaftaran (digabung dengan PK-18) | Auth dan akun | G3 | G3-pasien | — | di staging |
| PK-20 | Peringatan pasien mirip dan NIK unik | Auth dan akun | G3 | G3-pasien | — | di staging |
| PK-21 | Nomor HP opsional anggota keluarga | Auth dan akun | G3 | G3-pasien | — | di staging |
| PK-22 | Sesi satu dokter tidak boleh bentrok | Jadwal, sesi, dan pendaftaran | G2 | G2-sesi | — | di staging |
| PK-23 | Lama sesi tidak melebihi jam praktik (digabung dengan PK-24) | Jadwal, sesi, dan pendaftaran | G2 | G2-sesi | — | di staging |
| PK-24 | Aturan toleransi pasien terlambat (digabung dengan PK-23) | Jadwal, sesi, dan pendaftaran | G2 | G2-sesi | — | di staging |
| PK-25 | Slot terbit dan generator hanya sesi mendatang | Jadwal, sesi, dan pendaftaran | G2 | G2-sesi | — | di staging |
| PK-26 | Ubah jadwal membatalkan sesi kosong | Jadwal, sesi, dan pendaftaran | G3 | G3-jadwal | PK-22, PK-25, PK-15 (bagian pembatalan saat jam buka menyempit), PK-58 (bagian syarat di dalam jam buka) | di staging |
| PK-27 | Sesi tidak batal bila ada pasien diperiksa (digabung dengan PK-28a dan PK-28b) | Jadwal, sesi, dan pendaftaran | G2 | G2-sesi | — | di staging |
| PK-28a | Sesi batal membatalkan pendaftaran otomatis (digabung dengan PK-27) | Jadwal, sesi, dan pendaftaran | G2 | G2-sesi | — | di staging |
| PK-28b | Notifikasi website dan daftar terdampak sesi batal (digabung dengan PK-27) | Jadwal, sesi, dan pendaftaran | G2 | G2-sesi | — | di staging |
| PK-28W | Pesan WhatsApp karena sesi dibatalkan | WhatsApp dan notifikasi | G5 | G5-pemberitahuan | PK-44.8, PK-44.9, PK-44.P | di staging |
| PK-29 | Kuota awal dan batas per cabang | Jadwal, sesi, dan pendaftaran | G2 | G2-cabang | — | di staging |
| PK-30 | Jadwal mundur dan tampilannya | Jadwal, sesi, dan pendaftaran | G4 | G4-mundur | PK-15 (bagian batas menit sesi manual) | di staging |
| PK-31 | Tidak ada pendaftaran aktif beririsan | Jadwal, sesi, dan pendaftaran | G2 | G2-antrean | — | di staging |
| PK-32 | Alasan wajib saat pindah jadwal | Jadwal, sesi, dan pendaftaran | G2 | G2-antrean | — | di staging |
| PK-33 | Aksi antrean hanya pada hari sesi (termasuk PK-37 bagian d) | Jadwal, sesi, dan pendaftaran | G2 | G2-antrean | — | di staging |
| PK-34 | Satu pasien per dokter, tolak Panggil | Jadwal, sesi, dan pendaftaran | G2 | G2-antrean | — | di staging |
| PK-35 | Tidak Hadir mengembalikan kuota seketika | Jadwal, sesi, dan pendaftaran | G2 | G2-antrean | — | di staging |
| PK-36 | Ringkasan antrean publik hanya-baca | Jadwal, sesi, dan pendaftaran | G2 | G2-antrean | — | di staging |
| PK-37 | Rumus Terlambat dan lewat jam praktik (bagian d ke PK-33, bagian e ke PK-38) | Jadwal, sesi, dan pendaftaran | G4 | G4-terlambat | PK-30 (bagian rumus Terlambat dan tampilan jadwal mundur), PK-33 (bagian tanda Melewati jam praktik) | di staging |
| PK-38 | Pasien tersisa setelah sesi lewat (termasuk PK-37 bagian e) | Jadwal, sesi, dan pendaftaran | G3 | G3-jadwal | PK-33 | di staging |
| PK-39 | Laporan empat angka keterlambatan | Jadwal, sesi, dan pendaftaran | G4 | G4-laporan | PK-30 (bagian dua angka jadwal mundur) | di staging |
| PK-40 | Penguncian optimistis simpanan klinis | Klinis dan odontogram | G6 | G6-simpanan | — | di staging |
| PK-41 | Test Browser tombol Spasi kalender | Klinis dan odontogram | G6 | G6-simpanan | — | di staging |
| PK-42 | Perbandingan riwayat satu gigi | Klinis dan odontogram | G6 | G6-riwayat-gigi | PK-40, PK-71 | di staging |
| PK-43 | Tanda angka tindakan teks bebas (digabung dengan PK-73) | Klinis dan odontogram | G6 | G6-pakai-tindakan | PK-40, PK-71, PK-72 | di staging |
| PK-44.1 | Test balapan OTP (sama dengan PK-17a) | WhatsApp dan notifikasi | G3 | G3-pasien | PK-14 (bagian teks gagal dengan nomor) | di staging |
| PK-44.2 | Database dan antrean service | WhatsApp dan notifikasi | G4 | G4-whatsapp | — | di staging |
| PK-44.3 | Multi-sesi service | WhatsApp dan notifikasi | G4 | G4-whatsapp | PK-44.2 | di staging |
| PK-44.4 | Kontrak endpoint dan callback HMAC | WhatsApp dan notifikasi | G4 | G4-whatsapp | PK-44.2 | di staging |
| PK-44.5 | Catatan pengiriman di Laravel | WhatsApp dan notifikasi | G4 | G4-whatsapp | PK-44.4 | di staging |
| PK-44.6 | Alur OTP baru (sama dengan PK-17b) | WhatsApp dan notifikasi | G5 | G5-otp | PK-44.2, PK-44.4, PK-44.5 | di staging |
| PK-44.7 | Kontak bantuan dan nomor kontak cabang (sama dengan PK-14) | WhatsApp dan notifikasi | G1 | G1-cabang | — | di staging |
| PK-44.8 | Pengirim per cabang dan penerima | WhatsApp dan notifikasi | G5 | G5-pemberitahuan | PK-44.3, PK-44.4, PK-21 (bagian penerima anggota ber-HP) | di staging |
| PK-44.P | Pemicu dan pop-up Kirim WhatsApp | WhatsApp dan notifikasi | G5 | G5-pemberitahuan | PK-44.8 | di staging |
| PK-44.9 | Teks pesan dan petunjuk Alasan (teks JADWAL MUNDUR ikut di PK-45) | WhatsApp dan notifikasi | G5 | G5-pemberitahuan | PK-44.8, PK-14 | di staging |
| PK-44.10 | Tabel WhatsApp dan hak Admin cabang (sama dengan PK-08) | WhatsApp dan notifikasi | G5 | G5-nomor | PK-44.3, PK-07 | di staging |
| PK-44.11 | Halaman Antrean pesan | WhatsApp dan notifikasi | G5 | G5-antrean | PK-44.4, PK-44.5, PK-44.10 | di staging |
| PK-44.12 | Peringatan sambungan lebih dari 3 menit | WhatsApp dan notifikasi | G5 | G5-peringatan | PK-44.3, PK-44.4 (hanya bila deteksi memakai laporan status dari layanan) | di staging |
| PK-44.13 | Masa simpan Pengiriman WhatsApp | WhatsApp dan notifikasi | G5 | G5-masa-simpan | PK-44.5 | di staging |
| PK-44.14 | Dokumen setup, env, dan compose | WhatsApp dan notifikasi | G4 | G4-whatsapp | PK-44.2 | di staging |
| PK-45 | Pemberitahuan WhatsApp jadwal mundur (teks pesan satu pola dengan PK-44.9) | WhatsApp dan notifikasi | G5 | G5-jadwal-mundur | PK-30, PK-44.8, PK-44.4 (PK-44.2 ikut), PK-44.9, PK-44.11, PK-14 | di staging |
| PK-46 | Hapus primitif paginasi tak terpakai (digabung dengan PK-47) | Desain dan engineering | G7 | G7-komponen-dasar | — | di staging |
| PK-47 | Hapus varian Badge dan SidebarRail (digabung dengan PK-46) | Desain dan engineering | G7 | G7-komponen-dasar | — | di staging |
| PK-48 | Ukuran arbitrer kit diganti token | Desain dan engineering | G7 | G7-komponen-dasar | — | di staging |
| PK-49 | Nama transisi tinggi odontogram (digabung dengan PK-52) | Desain dan engineering | G7 | G7-gigi-kalender | — | di staging |
| PK-50a | Grid arbitrer di kit alert dan table | Desain dan engineering | G7 | G7-komponen-dasar | — | di staging |
| PK-50b | Grid arbitrer di odontogram | Desain dan engineering | G7 | G7-gigi-kalender | — | di staging |
| PK-50c | Grid panel walk-in dan penjaga token panels | Desain dan engineering | G7 | G7-gigi-kalender | — | di staging |
| PK-51 | Hapus cadangan nama Laravel ganda | Desain dan engineering | G7 | G7-komponen-dasar | — | di staging |
| PK-52 | Bayangan dan jarak gigi memakai token (digabung dengan PK-49) | Desain dan engineering | G7 | G7-gigi-kalender | — | di staging |
| PK-53 | Konstanta piksel kalender | Desain dan engineering | G7 | `G7-gigi-kalender`, lalu `ukuran-kalender` | — | di staging |
| PK-54 | Format bulan pendek ke format-date | Desain dan engineering | G7 | G7-komponen-dasar | — | di staging |
| PK-55 | Bersih-bersih T-C | Desain dan engineering | G7 | G7-bersih-bersih | — | di staging |
| PK-56 | Pecah test kebocoran, lepas component | Desain dan engineering | G7 | G7-bersih-bersih | — | di staging |
| PK-57 | Seeder patuh aturan. Pengisian ulang database development, testing, dan staging belum dilakukan dan menunggu izin user. | Desain dan engineering | Terakhir | data-contoh | PK-15, PK-58, PK-22, PK-24, PK-31 | di staging |
| PK-58 | Sesi wajib di dalam jam buka cabang | Jadwal, sesi, dan pendaftaran | G3 | G3-jadwal | PK-15 | di staging |
| PK-59 | Urutan aria-describedby galat lalu bantuan di form delegasi dan isian kuota | Desain dan engineering | G2 | G2-cabang | — | di staging |
| PK-60 | Policy persetujuan perubahan rekam medis memakai titik keputusan peran VisitPolicy | Desain dan engineering | G7 | G7-simpan-bersamaan | — | di staging |
| PK-61 | Keterangan "Terakhir diubah" tabel kuota cabang pindah ke bawah nama cabang | Desain dan engineering | G4 | G4-laporan | — | di staging |
| PK-62 | Urutan kunci basis data onboarding asisten disamakan dengan ubah toleransi dan ubah cabang dokter | Jadwal, sesi, dan pendaftaran | G7 | G7-simpan-bersamaan | — | di staging |
| PK-63 | Hubungan galat dan bantuan untuk pembaca layar di unggah berkas kunjungan dan form akses pengguna | Desain dan engineering | G7 | G7-aksesibilitas | — | di staging |
| PK-64 | Periksa daftar lain berteks "Tampilkan selengkapnya" terhadap lebar kolom yang berubah | Desain dan engineering | G7 | G7-aksesibilitas | — | di staging |
| PK-65 | Isian tanggal di formulir memakai pemilih tanggal kit | Desain dan engineering | G4 | G4-laporan | — | di staging |
| PK-66 | Urutan kunci basis data ganti nama Profil, ubah nomor HP, dan simpan jenis gigi disamakan | Jadwal, sesi, dan pendaftaran | G7 | G7-simpan-bersamaan | — | di staging |
| PK-67 | Fungsi bantu `quotaOf()` kembar di dua berkas test digabung atau diberi nama berbeda | Desain dan engineering | G7 | G7-bersih-bersih | — | di staging |
| PK-68 | Celah `ws` di layanan WhatsApp (lewat Baileys) diperbaiki | Keamanan dan konfigurasi | G5 | G5-otp | — | di staging |
| PK-69 | Pemeriksaan "masih berlaku" tepat sebelum kirim pemberitahuan WhatsApp | WhatsApp dan notifikasi | G5 | G5-periksa-kirim | PK-45, PK-44.8 | di staging |
| PK-70 | Lonceng saat layanan WhatsApp tidak menjawab | WhatsApp dan notifikasi | — | lonceng-layanan-wa | — | di staging |
| PK-71 | Superadmin membaca semua data medis | Akses dan organisasi | G6 | G6-akses-superadmin | PK-40 | di staging |
| PK-72 | Bank tindakan dan halaman pengelolaannya | Klinis dan odontogram | G6 | G6-bank-tindakan | — | di staging |
| PK-73 | Bank tindakan dipakai di rekam medis dan laporan (digabung dengan PK-43) | Klinis dan odontogram | G6 | G6-pakai-tindakan | PK-40, PK-71, PK-72 | di staging |
| PK-74 | Temuan dari tinjauan gelombang 6 yang ditunda sampai semua gelombang selesai | Desain dan engineering | — | — | — | belum |

### Catatan butir

- **Satu pekerjaan, dua nomor:** PK-17a = PK-44.1, PK-17b = PK-44.6, PK-14 = PK-44.7, PK-08 = PK-44.10; masing-masing dikerjakan sekali.
- **PK-28:** dipecah tiga di 09: PK-28a (pembatalan otomatis pendaftaran), PK-28b (notifikasi website dan daftar terdampak), dan PK-28W (pesan WhatsApp, dikerjakan di gelombang WhatsApp).
- **PK-37:** baris ini hanya untuk rumus Terlambat, tanda lewat jam praktik, dan tampilan per peran; bagian sesi lintas tengah malam dikerjakan di PK-33 dan bagian kartunya di PK-38.
- **PK-69:** ditambahkan ke gelombang 5 atas persetujuan user 22 Des 2026.
- **PK-44.12:** deteksi sambungan membaca status sesi tiap menit tanpa laporan status dari layanan ([12-whatsapp-service/spec.md](domains/12-whatsapp-service/spec.md) §4.15), sehingga PK-44.4 tidak menjadi prasyarat.
- **Keputusan kecil tampilan** (token baru bila kelas standar tidak setara; [design/README.md](design/README.md#aturan-desain)): PK-48 (kotak centang 4 px), PK-49 dan PK-52, PK-50a sampai PK-50c.
- **PK-57:** Paket `data-contoh` menyesuaikan dan menguji kode seeder. Pengisian ulang database development, testing, dan staging belum dilakukan dan menunggu izin user ([Lingkungan](07-environments.md#seeder-per-lingkungan)).
- **Wajib diputuskan sebelum data nyata (tidak menahan kode):** [OQ-10](09-open-items.md#oq-10) (PK-16, PK-30, PK-44.13), [OQ-161](09-open-items.md#oq-161) (PK-28W, PK-44.9, PK-45), [OQ-14](09-open-items.md#oq-14) (PK-01, PK-02, PK-05), dan [OQ-139](09-open-items.md#oq-139).

## Berikutnya

Yang tertulis di bahan sebagai langkah lanjutan:

- Keputusan user atas pertanyaan di [09-open-items.md](09-open-items.md#oq); sebagian wajib diputuskan sebelum data nyata dipakai.
- Pekerjaan kode di [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah), per gelombang menurut [tabel pelacakan](#pelacakan-pekerjaan-kode-terpisah) atas perintah user. Untuk PK-57, pengisian ulang database development, testing, dan staging belum dilakukan dan menunggu izin user. PK-74 belum punya gelombang.
- Penggabungan `experimental/google-analytics-cabang` oleh user.
- Butir di [Yang ditunda](#yang-ditunda).

Milestone baru dibuat hanya atas perintah langsung user. Urutan pengerjaan butir di atas ditentukan user; bahan tidak menyebutnya.

## Keputusan & alasan

- D-13 — pelaksanaan uji beban dijadwalkan pada tiket T9.2 dan kemudian ditunda; alasan penjadwalan tidak tertulis.
- D-26 — cadangan ditunda di luar MVP; alasan tidak tertulis.
- D-28 — k6 dipasang pada tiket uji beban dan hanya setelah izin user.
- D-38 — UAT bersama klinik dikerjakan setelah semua pekerjaan lain selesai.
- D-241 — rombak lengkap odontogram, uji beban, uji keamanan resmi, UAT, dan manual pengguna ditunda; alasan tidak tertulis.
- D-252 — eksperimen odontogram dan tampilan dibawa ulang bersih ke `staging`, sehingga cabang eksperimen lama tidak digabung.
- D-401 — suite test penuh hanya dijalankan di GitHub Actions dan test lokal dibatasi, supaya laptop pengembang tidak terbebani.
- D-463 — target performa PRD dicatat belum terbukti selama uji beban belum ada.
- D-473 — uji beban dan uji keamanan resmi hanya ditunda, dan sebaiknya selesai sebelum data nyata.
- D-573 — status pekerjaan kode terpisah dilacak per nomor PK di satu tabel di berkas ini (gelombang, paket, prasyarat keras, status), sedangkan isi butir tetap di 09-open-items, agar rencana tidak berubah-ubah dan tiap pekerjaan dapat dilacak; alasan: keputusan user 13 Des 2026.
- D-702 — gelombang 3 ditutup dengan isi yang sudah selesai, dan PK-30 serta PK-61 dikerjakan di gelombang 4 (paket `G4-mundur` dan `G4-laporan`); alasan: keputusan user 17 Des 2026.
- D-950 — gelombang 5 ditutup dengan seluruh barisnya `di staging`, termasuk PK-69 yang ditambahkan atas persetujuan user 22 Des 2026 dan selesai sebelum gelombang naik ke `staging`; PK-70 dicatat belum bergelombang; alasan: persetujuan user 22 Des 2026 untuk PK-69 dan aturan status di bagian Pelacakan (baris gelombang menjadi `di staging` di PR penutup).
- D-1055 — gelombang 6 ditutup dengan seluruh barisnya `di staging`; alasan: aturan status di bagian Pelacakan (baris gelombang menjadi `di staging` di PR penutup).
- D-1056 — temuan di luar rancangan paket dicatat dan dikerjakan setelah semua gelombang selesai, kecuali yang mendesak, yang ditanyakan dulu ke user; alasan: keputusan user 24 Des 2026, supaya pekerjaan yang sedang berjalan selesai lebih dulu.
- D-1130 — gelombang 7 ditutup dengan seluruh barisnya `di staging`; PK-53 selesai untuk tahap 1, dan tahap 2 selesai kemudian lewat paket `ukuran-kalender` (D-1160 sampai D-1164); alasan: aturan status di bagian Pelacakan (baris gelombang menjadi `di staging` di PR penutup).
- D-1170 — PK-53 tahap 2, PK-57 bagian kode, dan PK-70 ditutup `di staging` sesudah gelombang 7, dikerjakan sebagai tiga paket terpisah; pengisian ulang database tetap menunggu izin user; alasan: persetujuan user 26 Des 2026 dan aturan status di bagian Pelacakan.
- DL-01 — fitur starter kit yang tidak tercakup PRD dihapus.
