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

## Berikutnya

Yang tertulis di bahan sebagai langkah lanjutan:

- Keputusan user atas pertanyaan di [09-open-items.md](09-open-items.md#oq); sebagian wajib diputuskan sebelum data nyata dipakai.
- Pekerjaan kode di [09-open-items.md](09-open-items.md#pekerjaan-kode-terpisah), satu per satu atas perintah user.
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
- DL-01 — fitur starter kit yang tidak tercakup PRD dihapus.
