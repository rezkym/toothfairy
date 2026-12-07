# Design — indeks dokumen tampilan dan pengalaman pengguna

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: dokumen desain mana yang dibaca untuk pekerjaan tampilan apa, bagaimana token dipakai, dan di mana layar tiap domain ditulis. |
| Sumber kebenaran | `resources/css/app.css`, `resources/css/odontogram.css`, `resources/js/components/ui/`, `resources/js/layouts/`, `components.json` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [../README.md](../README.md) · [../_root/DESIGN.md](../_root/DESIGN.md) (ringkasan aturan emas) · [../05-code-style.md](../05-code-style.md) · [../06-testing.md](../06-testing.md) |

Folder ini adalah acuan **tampilan dan pengalaman pengguna** aplikasi Poli Gigi. Pekerjaan frontend mengikuti dokumen di sini. Ringkasan aturan emas ada di [../_root/DESIGN.md](../_root/DESIGN.md). Layar per halaman **tidak** ada di folder ini: tiap domain menulis layarnya di `domains/<domain>/ui.md` (lihat Layar per domain).

## Panduan baca

Untuk pekerjaan tampilan, baca berurutan:

1. [01-principles-brand.md](01-principles-brand.md) — tujuan, prinsip, acuan visual dan merek.
2. [02-design-tokens.md](02-design-tokens.md) — sebelum menulis kelas Tailwind atau CSS apa pun.
3. [03-layout-navigation.md](03-layout-navigation.md) — sebelum membuat halaman atau kerangka baru.
4. [04-components/README.md](04-components/README.md) — sebelum membuat atau mengubah komponen.
5. `ui.md` domain yang dikerjakan.
6. [05-ux-writing.md](05-ux-writing.md) dan [06-accessibility.md](06-accessibility.md) — sebelum menulis teks UI dan sebelum memeriksa aksesibilitas.

## Peta dokumen

| Berkas | Isi singkat | Dibaca saat |
|---|---|---|
| [01-principles-brand.md](01-principles-brand.md) | Prinsip desain, sifat produk pada tampilan, apa yang diambil dan dibuang dari dua gambar acuan, merek dan porsi aksen | Ingin tahu asal atau alasan sebuah pola |
| [02-design-tokens.md](02-design-tokens.md) | **Pemilik nilai token:** warna dan kontras, status, tipografi, border, bayangan, gradien dan kaca, ikon, gerak, breakpoint, pemetaan ke CSS tema | Menulis CSS atau kelas Tailwind |
| [02-design-tokens-ukuran.md](02-design-tokens-ukuran.md) | Spasi, tinggi kontrol, radius, token dan skala kalender sesi asisten, gerak panel dan stepper (§7) | Menentukan ukuran, jarak, radius |
| [02-design-tokens-khusus.md](02-design-tokens-khusus.md) | Token odontogram `--odo-*`, nilai di kode yang bukan token resmi (cadangan, jeda animasi, ukuran arbitrer), kontrak cetak PDF (§13 sampai §15) | Mengerjakan odontogram, merapikan ukuran arbitrer, mengubah PDF |
| [03-layout-navigation.md](03-layout-navigation.md) | Istilah navigasi, kerangka (aplikasi, pasien ponsel, auth, publik), top bar, header halaman, tabel di layar kecil, breakpoint dan lebar uji, keadaan halaman global | Membuat layout atau halaman baru |
| [03-layout-navigation-sidebar.md](03-layout-navigation-sidebar.md) | Sidebar: ukuran, item, grup, menu bersarang, badge, pohon menu per peran, katalog item, komponen (§2.1) | Mengubah menu atau sidebar |
| [03-layout-navigation-tab.md](03-layout-navigation-tab.md) | Tab pil, tab bergaris, tab ber-URL, `staff/patients/show` dua kolom (§7, §7a) | Membuat halaman bertab |
| [04-components/README.md](04-components/README.md) | Indeks komponen dan pemilihnya; komponen yang tidak masuk lima berkas di bawah | Memilih komponen |
| [04-components/01-buttons-forms.md](04-components/01-buttons-forms.md) | Tombol, form dan isian | Membuat form atau aksi |
| [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md) | Kartu, alert, badge status | Menampilkan info dan status |
| [04-components/03-tables-lists.md](04-components/03-tables-lists.md) | Tabel (`ui/table`) dan daftar baris | Menampilkan daftar |
| [04-components/04-data-table.md](04-components/04-data-table.md) | Data Table: bar atas, paginasi, pilih baris, tata letak container | Membuat daftar berpaginasi |
| [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) | Dialog, sheet, toast, keadaan memuat, kosong dan galat | Menampilkan umpan balik |
| [05-ux-writing.md](05-ux-writing.md) | Gaya teks UI, kata baku, format tanggal dan angka, pola pesan | Menulis teks UI |
| [06-accessibility.md](06-accessibility.md) | Aksesibilitas WCAG 2.1 AA: kontras, fokus, target sentuh, semantik, gerak | Review aksesibilitas |

Komponen milik satu domain (mis. odontogram, kalender asisten, panel profil pasien) ditulis di `ui.md` domainnya; indeksnya ada di [04-components/README.md](04-components/README.md).

## Layar per domain

Layar tidak lagi ditulis di folder ini. Tiap halaman (route → berkas page), susunan, teks dan keadaan ada di `ui.md` domain pemilik:

| Domain | Layar | Berkas |
|---|---|---|
| 01 auth dan akun | Login, daftar akun, lupa password, persetujuan data, pengaturan akun, akun keluarga, daftar dan profil pasien petugas | [../domains/01-auth-account/ui.md](../domains/01-auth-account/ui.md) |
| 02 akses dan organisasi | Pengguna, cabang, dokter, asisten dan undangan, onboarding | [../domains/02-access-organization/ui.md](../domains/02-access-organization/ui.md) |
| 03 jadwal dan sesi | Jadwal praktik, pengecualian, sesi, jadwal publik | [../domains/03-schedule-sessions/ui.md](../domains/03-schedule-sessions/ui.md) |
| 04 pendaftaran | Alur pendaftaran pasien dan walk-in, persetujuan, detail pendaftaran, beranda pasien, dashboard petugas | [../domains/04-booking/ui.md](../domains/04-booking/ui.md) |
| 05 antrean | Antrean petugas, ringkasan sesi publik | [../domains/05-queue/ui.md](../domains/05-queue/ui.md) |
| 06 rekam medis | Kunjungan, riwayat, kontrol, permintaan perubahan, delegasi | [../domains/06-clinical-records/ui.md](../domains/06-clinical-records/ui.md) |
| 07 odontogram | Odontogram, layar detail gigi, kondisi gigi | [../domains/07-odontogram/ui.md](../domains/07-odontogram/ui.md) |
| 08 kalender asisten | Dashboard kalender asisten, panel bertumpuk, wizard pemeriksaan | [../domains/08-assistant-calendar/ui.md](../domains/08-assistant-calendar/ui.md), [ui-calendar-grid.md](../domains/08-assistant-calendar/ui-calendar-grid.md), [ui-panels.md](../domains/08-assistant-calendar/ui-panels.md) |
| 09 notifikasi | Lonceng dan panel notifikasi | [../domains/09-notifications/ui.md](../domains/09-notifications/ui.md) |
| 10 laporan dan audit | Laporan operasional, ekspor, audit log | [../domains/10-reports-audit/ui.md](../domains/10-reports-audit/ui.md) |
| 11 pengaturan admin | Pengaturan sistem, teks persetujuan, WhatsApp admin | [../domains/11-admin-settings/ui.md](../domains/11-admin-settings/ui.md) |
| 12 service WhatsApp | Tidak punya halaman sendiri; layar yang menampilkan hal dari service dimiliki domain 11 | [../domains/12-whatsapp-service/ui.md](../domains/12-whatsapp-service/ui.md) |

### Cara membaca kebutuhan layar

- Kebutuhan fungsional (ID PRD seperti `BOOK-03`) ditulis di `spec.md` §3 domain, dengan kolom "diuji di" yang menaut ke `tests.md`. `ui.md` hanya menetapkan **komposisi tampilan** memakai pola di [03-layout-navigation.md](03-layout-navigation.md) dan komponen di [04-components/README.md](04-components/README.md).
- Isi `ui.md`, urutan tetap: 1 Halaman (route → berkas page, tujuan memakai ID PRD) · 2 Susunan (blok dari atas ke bawah dan aksi utama) · 3 Komponen domain · 4 Teks UI khusus domain · 5 Keadaan (memuat, kosong, galat) · 6 Responsif (390, 768, 1440 px).
- Aturan yang berlaku untuk setiap halaman dan tidak diulang di `ui.md`:
  - satu `h1` berupa kata benda dan satu tombol utama: [03-layout-navigation.md](03-layout-navigation.md) §5;
  - keadaan memuat, kosong dan galat: [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md);
  - status berupa badge berteks: [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md);
  - tanggal dan jam dalam zona cabang: [05-ux-writing.md](05-ux-writing.md);
  - ponsel tanpa gulir horizontal halaman: [03-layout-navigation.md](03-layout-navigation.md) §3, §6.

## Cara memakai token

- **Satu pemilik nilai:** warna, ukuran huruf, spasi, tinggi kontrol, radius, bayangan, gerak, breakpoint dan token odontogram hanya ditulis di [02-design-tokens.md](02-design-tokens.md) dan dua pecahannya, serta di dua berkas CSS tema (`resources/css/app.css`, `resources/css/odontogram.css`). Dokumen lain dan `domains/*/ui.md` menautkan, tidak menyalin nilai.
- **Di kode:** komponen memakai kelas Tailwind (`bg-primary`, `text-muted-foreground`, `rounded-sheet`) atau variabel CSS (`var(--odo-*)`), tidak pernah hex atau ukuran piksel mentah, dan tidak ada kelas `dark:`. Aturan atribut `style`: [../05-code-style.md](../05-code-style.md) §Atribut style.
- **Notasi:** nilai ditulis berbasis skala atau rumus (`--spacing(N)`, kelas skala Tailwind); bila ada kelas standar yang setara, pakai kelas standar; token bernama hanya bila tidak ada kelas skala yang setara. Keadaan kode yang belum mengikuti aturan ini dicatat di [02-design-tokens-khusus.md](02-design-tokens-khusus.md) §14.
- **Token baru:** tidak ditambah tanpa persetujuan; usulkan lewat [../09-open-items.md](../09-open-items.md).
- **Penjaga otomatis:** `resources/js/lib/design-tokens.test.tsx` dan `tests/Browser/DesignTokenTest.php`; cara kerjanya di [../06-testing.md](../06-testing.md) §Konvensi.

## Aturan desain

1. **Satu pemilik per topik.** Nilai di berkas token, kerangka dan navigasi di berkas tata letak, komponen di berkas komponen, teks di berkas teks, aksesibilitas di berkas aksesibilitas, layar di `ui.md` domain. Bila dua dokumen bertentangan dan tidak ada keputusan yang menyelesaikannya, berhenti di butir itu dan laporkan; tidak ada urutan menang otomatis.
2. **Keterbacaan menang** atas kemiripan dengan gambar acuan: [01-principles-brand.md](01-principles-brand.md).
3. **Hanya mode terang:** [02-design-tokens.md](02-design-tokens.md) §1.
4. **Pola baru** yang belum tertulis di folder ini tidak dibuat diam-diam; usulkan lewat [../09-open-items.md](../09-open-items.md).
5. **Folder `reference/`:** hanya `main_dashboard_ui_reference.png` dan `book_appointment_ui_reference.mp4` yang sudah dianalisis; berkas lain tidak dibaca tanpa izin user.
6. **Pemeriksaan tampilan:** halaman diperiksa di lebar 390, 768 dan 1440 px ([03-layout-navigation.md](03-layout-navigation.md) §4), dengan kontras dan fokus keyboard ([06-accessibility.md](06-accessibility.md)).

## Label sumber desain

| Label | Arti |
|---|---|
| `[BRAND]` | Warna merek: `--brand-pink` dan aksi utama `--primary` (nilai di [02-design-tokens.md](02-design-tokens.md)) |
| `[PNG]` | `reference/main_dashboard_ui_reference.png`: patokan kerangka dan tampilan |
| `[MP4]` | `reference/book_appointment_ui_reference.mp4`: patokan alur pendaftaran |
| `[TASTE]` | Skill tasteskill, berkas `references/app-screens.md` (aturan layar aplikasi) |

Label lain (`[PRD …]`, `[VERIFIKASI]`, `[TERBUKA OQ-nn]` dan seterusnya) sama dengan [../README.md](../README.md).

## Hal terbuka

Tidak ada di berkas ini. Hal terbuka tiap topik desain ditulis di bagian "Hal terbuka" berkas pemiliknya dan di [../09-open-items.md](../09-open-items.md).

## Keputusan & alasan

- D-16 — keterbacaan menang atas kemiripan dengan gambar acuan; alasan: pengguna termasuk lansia.
- D-17 — hanya mode terang; alasan tidak tertulis.
- D-252 — nilai tema ada di `resources/css/app.css` dan dicatat di berkas token; alasan: satu sumber nilai agar dokumen ringkasan tidak punya nilai kedua.
- D-468 — prinsip brand ditulis sebagai tujuan dan rujukan token, dan sumber ditautkan per topik dengan titik acuan terbaru; alasan: nilai desain punya satu sumber.
- D-474 — satu pemilik per topik; bila dokumen bertentangan, berhenti dan lapor, tidak ada urutan menang otomatis.
