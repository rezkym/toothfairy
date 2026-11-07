# DESIGN.md — Pintu Masuk Desain

Ringkasan aturan tampilan aplikasi Poli Gigi. Detail lengkap ada di [`project_doc/design/`](project_doc/design/README.md). File ini **tidak** memuat nilai token. Semua nilai (warna, ukuran, radius) hanya ada di [`project_doc/design/02-design-tokens.md`](project_doc/design/02-design-tokens.md) agar tidak ada dua sumber yang bisa berbeda.

## Referensi

- **Patokan utama:** `reference/main_dashboard_ui_reference.png` — kerangka, lembar putih bersudut lebar, header, tab *pill* gelap, kartu info, kartu angka, daftar baris.
- **Patokan alur pendaftaran:** `reference/book_appointment_ui_reference.mp4` — dua panel, strip tanggal, masalah ditampilkan di tempat dengan jalan keluar, konfirmasi di sheet samping.
- **Warna brand** dari user: pink, mint, teal. Warna status: info biru, success hijau, warning amber, danger merah.
- **Kaidah layar aplikasi:** skill tasteskill (bagian *app screens*).

Analisis dan alasan adopsi: [`project_doc/design/01-reference-analysis.md`](project_doc/design/01-reference-analysis.md).

## 10 aturan emas

1. **Keterbacaan menang** atas kemiripan dengan referensi [D-16].
2. **Hanya mode terang**; latar polos mint, **tanpa gradasi, tanpa efek kaca** [D-16, D-17].
3. **Teal untuk aksi**, mint untuk latar, putih untuk lembar/kartu. **Pink hanya sebagai isian bertuliskan teks gelap**, tidak pernah sebagai warna teks [DL-47]. Satu pengecualian: titik kecil "belum dibaca"/"Hari ini", karena artinya juga disampaikan tanpa warna [D-36].
4. **Satu tombol utama per layar/panel.** Aksi lain outline atau ghost.
5. **Status = teks + warna**, tidak pernah warna saja. Label dari server [PRD §11.5].
6. **Satu font** (Plus Jakarta Sans), body 16px, tidak ada teks di bawah 12px, angka `tabular-nums` [DL-46, DL-52].
7. **Kartu tanpa bayangan**; bayangan hanya untuk yang melayang (menu, dialog, sheet, toast).
8. **Masalah ditampilkan di tempatnya beserta jalan keluar** (alert inline + pilihan). Toast hanya untuk hasil aksi [DL-48].
9. **Data ter-poll jujur:** selalu ada tanda "terakhir diperbarui"; bila basi, katakan basi. Polling tidak memindah fokus atau scroll.
10. **Ponsel adalah komposisi sendiri:**
    - pasien memakai bottom nav [DL-49];
    - tabel menjadi daftar dua baris;
    - target sentuh ≥ 44px;
    - tidak ada scroll horizontal halaman.

## Peta dokumen desain

| Butuh | Buka |
|---|---|
| Nilai warna/font/ukuran | `design/02-design-tokens.md` |
| Sidebar, top bar, bottom nav, header, tab | `design/03-layout-navigation.md` |
| Tombol, form, badge status, tabel, dialog, toast, state kosong | `design/04-components.md` |
| Alur pendaftaran pasien & walk-in | `design/05-booking-flow.md` |
| Isi tampilan tiap halaman | `design/06-screens.md` |
| Teks UI, format tanggal, aksesibilitas | `design/07-ux-writing-accessibility.md` |
