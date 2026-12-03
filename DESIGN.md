# DESIGN.md — Pintu Masuk Desain

Ringkasan aturan tampilan aplikasi Poli Gigi. Detail lengkap ada di [`project_doc/design/`](project_doc/design/README.md). File ini **tidak** memuat nilai token. Semua nilai (warna, ukuran, radius, bayangan) hanya ada di [`project_doc/design/02-design-tokens.md`](project_doc/design/02-design-tokens.md) agar tidak ada dua sumber yang bisa berbeda. Tampilan mengikuti UI hasil eksperimen yang disetujui user [D-252]; komponen memakai token dan komponen kit (`resources/js/components/ui/*`), tidak pernah hex atau ukuran mentah.

## Referensi

- **Patokan utama:** `reference/main_dashboard_ui_reference.png` — kerangka, lembar putih bersudut lebar, header, tab *pill* gelap, kartu info, kartu angka, daftar baris.
- **Patokan alur pendaftaran:** `reference/book_appointment_ui_reference.mp4` — dua panel, strip tanggal, masalah ditampilkan di tempat dengan jalan keluar, konfirmasi di sheet samping.
- **Warna brand:** aksi utama `--primary`, aksen kecil `--brand-pink` (nilai di `design/02`). Warna status: info biru, success hijau, warning amber, danger merah.
- **Tema UI [D-252]:** hasil eksperimen `experiment/ui-mirip-referensi` menggantikan aturan lama yang bertentangan. Nilainya ada di `resources/css/app.css` dan dicatat di `design/02`.
- **Kaidah layar aplikasi:** skill tasteskill (bagian *app screens*).

Analisis dan alasan adopsi: [`project_doc/design/01-reference-analysis.md`](project_doc/design/01-reference-analysis.md).

## 10 aturan emas

1. **Keterbacaan menang** atas kemiripan dengan referensi [D-16].
2. **Hanya mode terang** [D-17]. Latar aplikasi = `--app-gradient` (kelas `bg-app`, dipasang di `<html>`); lembar konten dan kartu = `--card`. Gradien dan kaca hanya untuk pemakaian yang terdaftar di `design/02` §8; di luar daftar itu permukaan polos [D-252].
3. **`--primary` untuk aksi**, putih (`--card`) untuk lembar/kartu, latar aplikasi untuk sisanya. **`--brand-pink` hanya sebagai isian bertuliskan teks gelap**, tidak pernah sebagai warna teks [DL-47]. Satu pengecualian: titik kecil "belum dibaca"/"Hari ini", karena artinya juga disampaikan tanpa warna [D-36]. Pasangan teks/latar wajib memenuhi batas kontras di `design/02`; pasangan di bawah batas ditandai di sana [D-252].
4. **Satu tombol utama per layar/panel.** Aksi lain outline atau ghost.
5. **Status = teks + warna**, tidak pernah warna saja. Label dari server [PRD §11.5].
6. **Satu font** (Plus Jakarta Sans), body 16px, tidak ada teks di bawah 12px, angka `tabular-nums` [DL-46, DL-52].
7. **Bayangan hanya dari token** (`design/02` §8): lembar konten dan permukaan yang diangkat boleh bayangan lembut; menu, dialog, sheet, dan toast memakai bayangan melayang. `Card` bawaan tanpa bayangan [D-252].
8. **Masalah ditampilkan di tempatnya beserta jalan keluar** (alert inline + pilihan). Toast hanya untuk hasil aksi [DL-48].
9. **Data ter-poll jujur:** selalu ada tanda "terakhir diperbarui"; bila basi, katakan basi. Polling tidak memindah fokus atau scroll.
10. **Ponsel adalah komposisi sendiri:**
    - pasien memakai bottom nav [DL-49];
    - tabel (termasuk Data Table; bingkai bergaris tetap membungkus daftar; kotak pilih, bila ada, di kanan) menjadi daftar dua baris;
    - target sentuh ≥ 44px;
    - tidak ada scroll horizontal halaman.

## Peta dokumen desain

| Butuh | Buka |
|---|---|
| Nilai warna/font/ukuran/radius/bayangan (juga token odontogram) | `design/02-design-tokens.md` |
| Sidebar, top bar, bottom nav, header, tab | `design/03-layout-navigation.md` |
| Tombol, form, badge status, tabel dan Data Table (semua tabel daftar, D-285, D-265; bingkai bergaris dan keadaan kosong tetap berbentuk tabel, D-273; urut kolom; pilih baris hanya di Persetujuan dan Antrean, D-271), bar atas dua baris (baris 1 filter + Reset; baris 2 "Baris per halaman" kiri dan kolom cari kanan, D-291, D-331), baris bawah paginasi (rentang, "Halaman x dari y", « ‹ › », D-304), pemilih tanggal dan pilihan cepat (D-292), dialog, toast, state kosong, odontogram, kalender sesi asisten dan panel terkait (§14–§19, D-306..D-321, D-360..D-379), tab bergaris (§7.8, D-333), panel profil pasien (§3.1, D-340..D-344) | `design/04-components.md` |
| Alur pendaftaran pasien & walk-in | `design/05-booking-flow.md` |
| Isi tampilan tiap halaman | `design/06-screens.md` |
| Teks UI, format tanggal, aksesibilitas | `design/07-ux-writing-accessibility.md` |
