# Design — Kebutuhan UI/UX

Folder ini adalah acuan **tampilan dan pengalaman pengguna** aplikasi Poli Gigi. Semua pekerjaan frontend wajib mengikuti dokumen di sini. Ringkasan aturan emas ada di [`/DESIGN.md`](../../DESIGN.md).

## Isi

| No | File | Isi | Dibaca saat |
|---|---|---|---|
| 01 | [`01-reference-analysis.md`](01-reference-analysis.md) | Uraian PNG & MP4 referensi, apa yang diadopsi / diadaptasi / dibuang dan alasannya | Ingin tahu asal sebuah pola |
| 02 | [`02-design-tokens.md`](02-design-tokens.md) | **Satu-satunya sumber nilai**: warna (dengan angka kontras), font, ukuran, spasi, radius, bayangan, gradien dan kaca [D-252], ikon, breakpoint, gerak [D-240, D-261], token odontogram `--odo-*` | Menulis CSS/kelas Tailwind apa pun |
| 03 | [`03-layout-navigation.md`](03-layout-navigation.md) | Kerangka aplikasi, sidebar, top bar, bottom nav pasien, header halaman, tab, `staff/patients/show` dua kolom (§7a; D-340), tabel di ponsel | Membuat layout/halaman baru |
| 04 | [`04-components.md`](04-components.md) | Tombol, form, kartu, alert, badge status, indikator kesegaran, tabel (`ui/table`, bingkai dan keadaan kosong D-273), Data Table untuk semua tabel daftar (D-265, D-271, D-285), bar atas (cari otomatis, filter berlabel, Reset; D-287, D-291), baris bawah paginasi (D-286, D-290, D-304), pemilih tanggal (D-292, D-293), "Tampilkan selengkapnya" [D-255], dialog, sheet, **toast**, state memuat/kosong/galat, odontogram (grafik, layar detail gigi, panel probing; D-253, D-261, D-263), tab bergaris (§7.8; D-333), panel profil pasien (§3.1; D-340..D-344), kalender sesi asisten, stepper wizard, panel bertumpuk, dan panel detail/riwayat/walk-in (§14–§19; D-306..D-321, D-360..D-379), pengecualian Select membungkus (§2.1; D-334, D-387) | Membuat/memakai komponen |
| 05 | [`05-booking-flow.md`](05-booking-flow.md) | Alur pendaftaran pasien & walk-in petugas (dari MP4), semua state dan masalah | Tiket M4 (booking, walk-in, reschedule) |
| 06 | [`06-screens.md`](06-screens.md) | Kebutuhan tampilan **setiap halaman** | Setiap tiket yang membuat halaman |
| 07 | [`07-ux-writing-accessibility.md`](07-ux-writing-accessibility.md) | Gaya teks UI, kata baku tombol (termasuk Reset, ~~Sebelumnya, Berikutnya, Ke halaman N~~ **[diganti D-304: Ke halaman pertama/sebelumnya/berikutnya/terakhir, Halaman x dari y]**; tombol "Cari" daftar dihapus D-287), teks kolom cari, bar atas, paginasi, pemilih tanggal, dan kalimat kosong per halaman, format tanggal/angka, pola pesan, checklist WCAG 2.1 AA (termasuk ukuran target D-263 dan gerak odontogram D-261), privasi di layar | Menulis teks UI; review |

## Aturan

1. **Token hanya dari `02`.** Komponen tidak boleh berisi nilai hex, ukuran piksel acak, atau bayangan sendiri.
2. **Urutan prioritas bila bertentangan:**
   1. PRD + decision log;
   2. dokumen di folder ini;
   3. referensi PNG;
   4. referensi MP4;
   5. skill tasteskill.

   Keterbacaan selalu menang atas kemiripan dengan referensi [D-16].
3. **Hanya mode terang** [D-17].
4. Pola baru yang belum tertulis di sini → usulkan dulu lewat decision log (DL baru, status Diusulkan), jangan dibuat diam-diam.
5. Folder `reference/`: hanya `main_dashboard_ui_reference.png` dan `book_appointment_ui_reference.mp4` yang sudah dianalisis. File lain di folder itu **belum boleh dibaca** tanpa izin user.

## Label sumber khusus folder ini

| Label | Arti |
|---|---|
| `[BRAND]` | Warna brand: `--brand-pink` dan aksi utama `--primary` (nilai di `02`; `--brand-mint` dan `--brand-teal` sudah dihapus [D-252]) |
| `[PNG]` / `[PNG P1]` | `reference/main_dashboard_ui_reference.png`, nomor elemen di `01-reference-analysis.md` §1.1 |
| `[MP4]` | `reference/book_appointment_ui_reference.mp4`, langkah di `01-reference-analysis.md` §2.1 |
| `[TASTE]` / `[TASTE §x]` | Skill tasteskill v2, berkas `references/app-screens.md` bagian x (aturan layar aplikasi) |

Label lain (`[PRD]`, `[D-xx]`, `[DL-xx]`, `[KIT]`, `[VERIFIKASI]`, `[TERBUKA]`) sama dengan [`../README.md`](../README.md).

## Status

| Tanggal | Perubahan |
|---|---|
| 2026-11-06 | Baseline v1.0: file 01–07 dibuat (keputusan D-14..D-17, usulan DL-46..DL-52) |
| 2026-11-06 | Panel notifikasi di tempat (D-19, DL-53 Diusulkan); label status WhatsApp (D-20) |
| 2026-11-06 | D-23 (masa berlaku undangan di `staff/assistants/index`), D-24 (Reset password di `staff/patients/show` & `admin/users`), D-25 (tab Visibilitas + centang delegasi), D-28 (`staff/appointments/show`, `staff/patients/*`, dashboard petugas), D-31 (DL-53 disetujui, kerapian panel), D-32 (permintaan delegasi di `staff/delegations/index`) |
| 2026-11-07 | D-35 (tombol "Ubah jadwal" di `staff/appointments/show`); D-36: odontogram bisa ditampilkan ke pasien + "Minta izin ke dokter", halaman `auth/reset-code` + dialog kode reset, tombol "Cetak PDF", alert MED-12, tone `DelegationRequestStatus` & `WhatsappConnectionState`, pengecualian kontras titik pink, Beranda pasien tanpa "Lihat semua", rujukan § diperbaiki |
| 2026-11-08 | D-81 (`admin/users` versi awal T2.2: teks, tanpa state kosong, grup Administrasi per izin, urutan Pengguna → Cabang → Dokter) |
| 2026-11-08 | D-84 (`staff/assistants/index` T2.4: teks halaman/dialog/state kosong/galat, tenggat dengan singkatan zona, grup menu Dokter → Asisten) |
| 2026-11-22 | T12.8a: dokumen diselaraskan dengan hasil M12 (D-252..D-263): tema baru (token, radius, bayangan, gradien, kaca), `ui/table`, `Pagination`, `SearchField`, `ExpandableText` (D-255), odontogram baru dan token `--odo-*` (D-253, D-261, D-263), teks kolom cari per halaman. `03-layout-navigation.md` belum disesuaikan (menunggu jalur menu D-259, D-262) |
| 2026-11-24 | Seluruh dokumen desain dan `DESIGN.md` diselaraskan dengan kode `staging` `d37ed82` pasca-M13 [D-276]: kode menjadi patokan deskripsi teknis (token dari `app.css`, komponen `ui/*` dan `data-table/*`, navigasi, isi layar, teks UI) |
| 2026-11-30 | Kalender dashboard asisten [D-306..D-312; putaran 2 tinjauan R0: label stepper kapital, delegasi sebagian, tombol Selesai dan hijau, warna kartu/blok/avatar]: `02` (token `--now-line`, `--unavailable-pattern`, geometri, gerak panel), `04` §14–§19 (kalender, stepper, panel bertumpuk, detail/riwayat/walk-in), `06` (varian `staff/assistant-dashboard`), `07` §2d dan §5, tanda "Diganti sebagian oleh D-306" di `01` §2.3 dan `05` §3.3 |
| 2026-11-30 | Integrasi Data Table: `04` §1, §7.1–§7.7 (semua tabel daftar Data Table, bar atas, baris bawah paginasi, cari otomatis, filter berlabel, pemilih tanggal, `TableEmpty` rata tengah di ponsel), `02` (tinggi baris tabel, sel kalender, penanda hari ini), `06` (halaman daftar), `07` §2/§2a/§2b/§5 (teks bar atas, paginasi, pemilih tanggal; teks jumlah dan tombol "Cari" dihapus) diselaraskan dengan keputusan D-285..D-299; `03` §6 satu kalimat |
| 2026-12-01 | Kalender asisten v2 [D-313..D-321]: `02` (skala tetap 80px, geometri pita/kotak, gerak stepper, pola "Tidak tersedia" lembut, celah panel), `04` §14 ditulis ulang (pita sesi, kotak satu baris, kotak menunggu, drag, panel daftar sesi, dialog Pindahkan) + §6 varian `inline`, §15.2, §16.2, §17, §18; `06` varian `staff/assistant-dashboard`; `07` §2d teks v2 dan §5a aksesibilitas drag |
| 2026-12-02 | `staff/patients/show` dua kolom [D-340..D-342]: `03` §7a (panel profil + menu tegak), `04` §3.1 (panel profil, daftar label–nilai, kartu Ringkasan; tab pil dan kartu info identitas tidak dipakai di halaman ini), `06` (baris `staff/patients/show`), `07` §2 (teks Ringkasan), `02` (`--input` untuk garis kiri) |
| 2026-12-03 | Integrasi `pre-staging` dari tiga jalur (Data Table, profil pasien dua kolom, kalender asisten v2) [D-380] dan perbaikan dokumen [D-389]: `02` §7.2 baris ukuran dipecah (tombol paginasi 32px mulai 768px [D-304 (4)], pemilih "Baris per halaman" tetap 40px); `04` pemilih dokter kalender "elipsis" tanpa `title` [D-327, D-334], pengecualian Select membungkus punya tiga pemakai dengan konstanta `SELECT_TRIGGER_WRAP` [D-387], rujukan `path:baris` kalender yang pindah sesudah komponen dipecah [D-383], baris Status; indeks 03 dan 04 melengkapi isi dari ketiga jalur |
| 2026-12-04 | Enam saran tampilan cek visual [D-392, OQ-110 S1–S6]: `03` §7a (nama pasien juga di kotak profil di bawah 1024px, kalimat kosong berakhir nama, urutan judul → cari → tabel di tab riwayat), `04` §3.1, §7.1a, §7.4, §7.5 ("Baris per halaman" di ponsel selalu di kanan), §14.9 (segmen Hari/Minggu `px-3`, baris kecil toolbar ponsel boleh dua baris), `07` §2a (kalimat kosong berakhir nama, titik tidak ganda), baris Status |
