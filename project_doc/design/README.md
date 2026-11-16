# Design — Kebutuhan UI/UX

Folder ini adalah acuan **tampilan dan pengalaman pengguna** aplikasi Poli Gigi. Semua pekerjaan frontend wajib mengikuti dokumen di sini. Ringkasan aturan emas ada di [`/DESIGN.md`](../../DESIGN.md).

## Isi

| No | File | Isi | Dibaca saat |
|---|---|---|---|
| 01 | [`01-reference-analysis.md`](01-reference-analysis.md) | Uraian PNG & MP4 referensi, apa yang diadopsi / diadaptasi / dibuang dan alasannya | Ingin tahu asal sebuah pola |
| 02 | [`02-design-tokens.md`](02-design-tokens.md) | **Satu-satunya sumber nilai**: warna (dengan angka kontras), font, ukuran, spasi, radius, bayangan, ikon, breakpoint; keputusan gerak [D-240] | Menulis CSS/kelas Tailwind apa pun |
| 03 | [`03-layout-navigation.md`](03-layout-navigation.md) | Kerangka aplikasi, sidebar, top bar, bottom nav pasien, header halaman, tab, tabel di ponsel | Membuat layout/halaman baru |
| 04 | [`04-components.md`](04-components.md) | Tombol, form, kartu, alert, badge status, indikator kesegaran, tabel, dialog, sheet, **toast**, state memuat/kosong/galat, odontogram | Membuat/memakai komponen |
| 05 | [`05-booking-flow.md`](05-booking-flow.md) | Alur pendaftaran pasien & walk-in petugas (dari MP4), semua state dan masalah | Tiket M4 (booking, walk-in, reschedule) |
| 06 | [`06-screens.md`](06-screens.md) | Kebutuhan tampilan **setiap halaman** | Setiap tiket yang membuat halaman |
| 07 | [`07-ux-writing-accessibility.md`](07-ux-writing-accessibility.md) | Gaya teks UI, kata baku tombol, format tanggal/angka, pola pesan, checklist WCAG 2.1 AA, privasi di layar | Menulis teks UI; review |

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
| `[BRAND]` | Warna brand dari user: `--brand-pink`, `--brand-mint`, `--brand-teal` (nilai di `02`) |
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
