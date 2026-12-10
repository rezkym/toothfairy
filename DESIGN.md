# DESIGN.md — Pintu Masuk Desain

Ringkasan aturan tampilan aplikasi Poli Gigi. Detail ada di folder [`design/`](project_doc/design/README.md). Berkas ini **tidak** memuat nilai token dan tidak mendefinisikan ulang prinsip yang sudah punya pemilik: semua nilai (warna, ukuran huruf, spasi, radius, bayangan) hanya ada di [`design/02-design-tokens.md`](project_doc/design/02-design-tokens.md), tujuan dan prinsip di [`design/01-principles-brand.md`](project_doc/design/01-principles-brand.md). Komponen memakai token dan komponen kit (`resources/js/components/ui/*`), tidak pernah hex atau ukuran mentah.

## Referensi

- **Patokan utama:** `reference/main_dashboard_ui_reference.png` — kerangka, lembar putih bersudut lebar, header, tab pil gelap, kartu info, kartu angka, daftar baris.
- **Patokan alur pendaftaran:** `reference/book_appointment_ui_reference.mp4` — dua panel, strip tanggal, masalah ditampilkan di tempat dengan jalan keluar, konfirmasi di sheet samping.
- **Warna merek:** aksi utama `--primary`, aksen kecil `--brand-pink`; warna status dan nilainya di [`design/02-design-tokens.md`](project_doc/design/02-design-tokens.md) §2 dan §5.
- **Tema UI:** hasil eksperimen tampilan yang disetujui user menggantikan aturan lama yang bertentangan. Nilainya ada di `resources/css/app.css` dan dicatat di [`design/02-design-tokens.md`](project_doc/design/02-design-tokens.md).
- Hanya dua berkas di `reference/` di atas yang boleh dibaca; analisis dan hal yang diambil atau dibuang: [`design/01-principles-brand.md`](project_doc/design/01-principles-brand.md) §Acuan desain.

## Kaidah rujukan desain dari luar

Rujukan desain dari luar proyek (skill tasteskill, bagian layar aplikasi; label `[TASTE]` di dokumen desain) adalah **bahan pertimbangan, bukan sumber nilai**.

- Nilai dan aturan tampilan hanya ditulis di dokumen pemiliknya di folder [`design/`](project_doc/design/README.md) (peta di bawah); rujukan luar tidak menggantikannya.
- Bila rujukan luar bertentangan dengan dokumen pemilik, atau dua dokumen desain bertentangan dan tidak ada keputusan yang menyelesaikannya: **berhenti dan laporkan ke user**; tidak ada urutan menang otomatis. Aturan dokumen: [`AGENTS.md`](AGENTS.md) §1 (Aturan dokumen) dan [`design/README.md`](project_doc/design/README.md) §Aturan desain.
- Label `[TASTE]` dan label desain lain dijelaskan di [`design/README.md`](project_doc/design/README.md) §Label sumber desain.

## 10 aturan emas

Tujuan tiap aturan ada di [`design/01-principles-brand.md`](project_doc/design/01-principles-brand.md) §Prinsip desain; nilai dan aturan rincinya di berkas yang ditautkan.

1. **Keterbacaan menang** atas kemiripan dengan referensi. Aturan: [`design/06-accessibility.md`](project_doc/design/06-accessibility.md).
2. **Hanya mode terang.** Latar aplikasi memakai gradien tema (kelas `bg-app`, dipasang di `<html>`); lembar konten dan kartu memakai `--card`. Gradien dan kaca hanya untuk pemakaian yang terdaftar; di luar daftar, permukaan polos. Daftar dan nilai: [`design/02-design-tokens.md`](project_doc/design/02-design-tokens.md) §1 dan §8.
3. **`--primary` untuk aksi**, putih (`--card`) untuk lembar dan kartu, latar aplikasi untuk sisanya.
   - `--brand-pink` hanya sebagai isian bertuliskan teks gelap, tidak pernah sebagai warna teks.
   - Satu pengecualian: titik kecil "belum dibaca" atau "Hari ini", karena artinya juga disampaikan tanpa warna.
   - Pasangan teks dan latar wajib memenuhi batas kontras; pasangan di bawah batas ditandai di [`design/02-design-tokens.md`](project_doc/design/02-design-tokens.md) §2 dan §3.
4. **Satu tombol utama per layar atau panel.** Aksi lain outline atau ghost. Aturan: [`design/04-components/01-buttons-forms.md`](project_doc/design/04-components/01-buttons-forms.md).
5. **Status = teks + warna**, tidak pernah warna saja. Label dari server. Aturan: [`design/04-components/02-cards-alerts-badges.md`](project_doc/design/04-components/02-cards-alerts-badges.md), [`design/06-accessibility.md`](project_doc/design/06-accessibility.md).
6. **Satu keluarga huruf, angka sejajar (`tabular-nums`), dan tidak ada teks di bawah batas terkecil.** Skala dan batasnya: [`design/02-design-tokens.md`](project_doc/design/02-design-tokens.md) §6.
7. **Bayangan hanya dari token.** Lembar dan permukaan yang diangkat memakai bayangan lembut; menu, dialog, sheet, dan toast memakai bayangan melayang. Nilai: [`design/02-design-tokens.md`](project_doc/design/02-design-tokens.md) §8.
8. **Masalah ditampilkan di tempatnya beserta jalan keluar** (alert inline + pilihan). Toast hanya untuk hasil aksi. Aturan: [`design/04-components/05-overlays-feedback.md`](project_doc/design/04-components/05-overlays-feedback.md).
9. **Data ter-poll jujur:** selalu ada tanda "terakhir diperbarui"; bila basi, katakan basi. Polling tidak memindah fokus atau scroll. Aturan polling: [`02-architecture.md`](project_doc/02-architecture.md#polling).
10. **Ponsel adalah komposisi sendiri:** pasien memakai bottom nav; tabel (termasuk Data Table) menjadi daftar dua baris; target sentuh sesuai batas aksesibilitas; tidak ada scroll horizontal halaman. Aturan: [`design/03-layout-navigation.md`](project_doc/design/03-layout-navigation.md), [`design/06-accessibility.md`](project_doc/design/06-accessibility.md), [`design/04-components/04-data-table.md`](project_doc/design/04-components/04-data-table.md).

## Peta dokumen desain

| Butuh | Buka |
|---|---|
| Tujuan, prinsip, acuan visual, merek dan porsi aksen | [`design/01-principles-brand.md`](project_doc/design/01-principles-brand.md) |
| Nilai warna, huruf, spasi, radius, bayangan, gerak, breakpoint | [`design/02-design-tokens.md`](project_doc/design/02-design-tokens.md) (ukuran dan kalender: [`02-design-tokens-ukuran.md`](project_doc/design/02-design-tokens-ukuran.md); odontogram dan PDF: [`02-design-tokens-khusus.md`](project_doc/design/02-design-tokens-khusus.md)) |
| Sidebar, top bar, bottom nav, header, tab, kerangka halaman | [`design/03-layout-navigation.md`](project_doc/design/03-layout-navigation.md) (sidebar: [`-sidebar.md`](project_doc/design/03-layout-navigation-sidebar.md); tab: [`-tab.md`](project_doc/design/03-layout-navigation-tab.md)) |
| Memilih atau membuat komponen | [`design/04-components/README.md`](project_doc/design/04-components/README.md) |
| Tombol dan form | [`design/04-components/01-buttons-forms.md`](project_doc/design/04-components/01-buttons-forms.md) |
| Kartu, alert, badge status | [`design/04-components/02-cards-alerts-badges.md`](project_doc/design/04-components/02-cards-alerts-badges.md) |
| Tabel dan daftar baris | [`design/04-components/03-tables-lists.md`](project_doc/design/04-components/03-tables-lists.md) |
| Data Table: bar atas, paginasi, pilih baris | [`design/04-components/04-data-table.md`](project_doc/design/04-components/04-data-table.md) |
| Dialog, sheet, toast, keadaan memuat, kosong, galat | [`design/04-components/05-overlays-feedback.md`](project_doc/design/04-components/05-overlays-feedback.md) |
| Teks UI, format tanggal dan angka, pola pesan | [`design/05-ux-writing.md`](project_doc/design/05-ux-writing.md) |
| Aksesibilitas (kontras, fokus, target sentuh) | [`design/06-accessibility.md`](project_doc/design/06-accessibility.md) |
| Isi tampilan tiap halaman | `ui.md` di tiap domain; daftarnya di [`design/README.md`](project_doc/design/README.md) §Layar per domain (contoh: alur pendaftaran di [`domains/04-booking/ui.md`](project_doc/domains/04-booking/ui.md)) |

Pekerjaan tampilan: baca [`design/README.md`](project_doc/design/README.md) §Panduan baca, lalu periksa halaman di lebar 390, 768, dan 1440 px dengan kontras dan fokus keyboard ([`AGENTS.md`](AGENTS.md) §3).

## Keputusan & alasan

Rujukan D-xx dan DL-xx hanya di bagian ini.

- D-16 — keterbacaan menang atas kemiripan dengan gambar acuan; alasan: pengguna termasuk lansia.
- D-17 — hanya mode terang; alasan tidak tertulis di sumber.
- D-252 — tema hasil eksperimen yang disetujui user adalah acuan tampilan, dan nilainya ada di berkas token; alasan: satu sumber nilai agar dokumen ringkasan tidak punya nilai kedua.
- D-468 — aturan emas ditulis sebagai tujuan dengan rujukan ke token, bukan nilai mandiri; alasan: angka mandiri di sini akan menjadi sumber kedua.
- D-474 — satu pemilik per topik; bila dokumen bertentangan, berhenti dan lapor, tanpa urutan menang otomatis (dasar kaidah rujukan desain dari luar); alasan: user menilai dokumen yang tidak sinkron sebagai masalah serius.
- DL-46 — satu keluarga huruf dengan angka sejajar; alasan tidak tertulis di sumber.
- DL-47 — warna lewat token dengan status dibedakan dari aksi dan kontras dijaga; alasan: warna harus membedakan informasi dari aksi utama dan mematuhi kontras.
- DL-48 — masalah ditampilkan di tempatnya dan toast hanya untuk hasil aksi; alasan: permintaan user agar toast lebih mantap tanpa menambah paket.
- DL-49 — pasien di ponsel memakai bottom nav; alasan tidak tertulis di sumber.
- DL-52 — keterbacaan untuk segala usia dan target sentuh ponsel dijaga; alasan: pengguna termasuk lansia.
