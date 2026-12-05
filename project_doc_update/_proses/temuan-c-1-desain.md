# Temuan C — 1. Desain dasar

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen untuk desain dasar (token, komponen kit, Data Table), untuk diputuskan user |
| Sumber kebenaran | `resources/js/components/ui/`, `resources/js/components/data-table/`, `resources/css/app.css` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks temuan C](temuan-c.md) |

## 1. Desain dasar

### T-C001 — Teks paginasi lama masih tersimpan di primitif kit dan test
- Dokumen lama & bagian: `project_doc/design/04-components.md` §7.4 (baris 298–312), `project_doc/design/07-ux-writing-accessibility.md` §2b (baris 118–123) dan `project_doc/10-decision-log.md` §1 D-304 (baris 336).
- Bukti kode: `resources/js/components/ui/pagination.tsx:74–104`, `resources/js/components/ui/pagination.test.tsx:101–112`, `resources/js/components/data-table/data-table-pagination.tsx:18,86` dan `resources/js/components/data-table/data-table-pagination.test.tsx:238–248`.
- Jenis: kode-melanggar-dokumen.
- Uraian: D-304 menghapus teks tampak “Sebelumnya” dan “Berikutnya” dari paginasi Data Table. `PaginationPrevious` dan `PaginationNext` masih merendernya mulai 640px dan test kit mengharuskannya. Data Table memakai pembungkus `Pagination` dan memiliki tombol ikon sendiri. Test Data Table memastikan teks tampak itu absen, sehingga kedua test menguji komponen yang berbeda.
- Opsi: (a) Hapus primitif tanpa pemakai beserta test khususnya dalam tiket terpisah, dengan cakupan penghapusan diverifikasi. (b) Pindahkan primitif dan test terkait ke arsip bila ada kebutuhan yang disepakati. (c) Biarkan.
- Rekomendasi: (a), agar kode dan test produksi memandu pembaca ke pola D-304 yang memang dipakai.
- Dampak bila dibiarkan: pemakaian kembali primitif tersebut dapat membawa teks lama ke tabel baru.
- Asal & tujuan: P1-02 + P2-01 → `design/04-components/04-data-table.md` dan `design/05-ux-writing.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a); D-420)

### T-C002 — Aturan keadaan kosong bertentangan dengan animasi Data Table
- Dokumen lama & bagian: `project_doc/design/04-components.md` §7.1, §7.1a dan §10 (baris 226–231, 514–520), serta `project_doc/10-decision-log.md` §1 D-305 (baris 337).
- Bukti kode: `resources/js/components/data-table/data-table.tsx:53–55,270–277` dan `resources/js/components/data-table/data-table-empty-animation.tsx:5–17`.
- Jenis: dokumen-bertentangan.
- Uraian: §10 menyatakan keadaan kosong tanpa ilustrasi. §7 dan D-305 mewajibkan animasi dekoratif di atas pesan Data Table kosong. Kode merender animasi itu di dalam baris kosong dan menyembunyikannya dari pembaca layar.
- Opsi: (a) Catat aturan umum dan tautkan ketentuan Data Table yang sudah disetujui D-305. (b) Ubah D-305 dan hilangkan animasi dalam tiket terpisah.
- Rekomendasi: (a), karena keputusan D-305 dan implementasi sudah sejalan.
- Dampak bila dibiarkan: pengembang dapat menghapus animasi tabel atau memasangnya pada semua keadaan kosong.
- Asal & tujuan: P1-07 → `design/04-components/05-overlays-feedback.md` dan `design/04-components/04-data-table.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a); D-421)

### T-C003 — Komponen kit memuat ukuran tetap yang ditulis langsung
- Dokumen lama & bagian: `project_doc/06-code-style.md` §C6 (baris 458–464) dan `project_doc/design/README.md` §Aturan (baris 17–19).
- Bukti kode: `resources/js/components/ui/tooltip.tsx:49`, `resources/js/components/ui/checkbox.tsx:15`, `resources/js/components/ui/select.tsx:68`, `resources/js/components/ui/dropdown-menu.tsx:43,231` dan `resources/js/components/ui/sidebar.tsx:329`.
- Jenis: kode-melanggar-dokumen.
- Uraian: radius dan pergeseran panah tooltip memuat 2px, kotak centang memuat radius 4px, serta Select dan menu menetapkan lebar minimal 8rem lewat nilai arbitrer. Rel sidebar tanpa pemakai juga menyimpan lebar garis 2px. Aturan ukuran mentah berlaku pada komponen kit.
- Opsi: (a) Ganti ukuran yang ekuivalen dengan skala yang ada dan hapus ukuran pada rel jika rel disetujui untuk dihapus. (b) Ajukan token bernama untuk ukuran yang belum dapat dinyatakan dengan skala proyek.
- Rekomendasi: (a), lalu (b) jika hasil cek visual menunjukkan ukuran tertentu memang harus dipertahankan.
- Dampak bila dibiarkan: ukuran sumber ganda dapat berbeda ketika skala desain berubah.
- Asal & tujuan: P1-05 → `design/02-design-tokens.md`, `design/03-layout-navigation.md`, `design/04-components/01-buttons-forms.md`, `design/04-components/05-overlays-feedback.md` dan `05-code-style.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a), lalu (b) bila cek visual menuntut; D-423)

### T-C004 — Aturan warna dan ukuran untuk PDF belum ditentukan
- Dokumen lama & bagian: `project_doc/design/README.md` §Aturan (baris 17–19), `project_doc/design/06-screens.md` §5 (baris 85) dan `project_doc/design/07-ux-writing-accessibility.md` §2 (baris 48).
- Bukti kode: `resources/views/pdf/visit-summary.blade.php:8–21` dan `resources/views/pdf/operational-report.blade.php:8–17`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: kedua PDF menetapkan warna hitam/abu-abu, ukuran teks dan margin cetak langsung di CSS Blade. Aturan desain menjelaskan token komponen layar dan menyebut aksi cetak atau ekspor, tanpa menetapkan palet atau skala cetak.
- Opsi: (a) Tetapkan kontrak cetak netral bersama sesuai kedua PDF. (b) Tetapkan token cetak terpisah dan seragamkan template dalam tiket tersendiri. (c) Catat gaya cetak sebagai kontrak masing-masing domain.
- Rekomendasi: (a), agar kedua ekspor memakai acuan cetak yang dapat diperiksa pengguna.
- Dampak bila dibiarkan: template PDF berikutnya dapat memakai ukuran atau warna yang berbeda tanpa keputusan desain.
- Asal & tujuan: P1-03 → `design/02-design-tokens.md`, `domains/10-reports-audit/ui.md` dan milik B: `domains/06-clinical-records/ui.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a); D-424)

### T-C005 — Varian dan rel sidebar kit tanpa pemakai produksi
- Dokumen lama & bagian: `SOUL.md` §A1 (baris 25), `project_doc/design/04-components.md` §1 dan §5 (baris 17–25, 118–136), `project_doc/design/07-ux-writing-accessibility.md` §2 (baris 50) dan `project_doc/06-code-style.md` §C6 (baris 464).
- Bukti kode: `resources/js/components/ui/button.tsx:10–21`, `resources/js/components/ui/badge.tsx:10–34,50–61`, `resources/js/components/ui/sidebar.tsx:317–330,742–764` dan `resources/js/components/assistant-calendar/appointment-card.tsx:155–158`.
- Jenis: kode-melanggar-dokumen.
- Uraian: pencarian kode produksi tidak menemukan pemakai `Button` varian `secondary`, `Badge` varian `secondary`, `destructive` dan `outline`, atau `SidebarRail`. Rel menyimpan nama aksesibel dan judul “Toggle sidebar”. `Badge` dengan varian bawaan tetap dipakai secara implisit oleh penanda baru di kotak kalender.
- Opsi: (a) Hapus ekspor dan varian yang terbukti tak terpakai, beserta cakupan test yang khusus menguncinya. (b) Pindahkan bagian kit tersebut ke arsip jika perlu dirujuk lagi. (c) Biarkan dan catat statusnya.
- Rekomendasi: (a), dengan menjaga varian bawaan Badge dan penanda jenis yang masih dipakai.
- Dampak bila dibiarkan: kode baru dapat memakai kembali nama aksesibel Inggris atau varian yang belum punya ketentuan tampilan proyek.
- Asal & tujuan: P1-10 + P2-07 → `design/03-layout-navigation.md`, `design/04-components/01-buttons-forms.md`, `design/04-components/02-cards-alerts-badges.md` dan `design/05-ux-writing.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a); D-422)

### T-C006 — Animasi tinggi odontogram memakai durasi dan kurva lokal
- Dokumen lama & bagian: `project_doc/design/02-design-tokens.md` §10 dan §13 (baris 273–278, 332–334) dan `project_doc/06-code-style.md` §C2 (baris 420–422).
- Bukti kode: `resources/js/components/odontogram/animated-height.tsx:5,29–33`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: perubahan tinggi memakai kelas `duration-300 ease-out` dan dimatikan saat preferensi kurangi gerak aktif. Keduanya belum dicatat bersama durasi dan kurva odontogram. Tinggi terukur dan konstanta `EDGE_PAD_PX` sudah diizinkan §C2.
- Opsi: (a) Pakai durasi dan kurva odontogram bernama setelah kesesuaian visual diperiksa. (b) Ajukan token gerak khusus bila transisi tinggi membutuhkan perilaku tersendiri. (c) Catat kelas yang dipakai sebagai keadaan saat ini.
- Rekomendasi: (a), agar transisi tinggi memiliki rujukan gerak yang sama dengan komponen odontogram lain.
- Dampak bila dibiarkan: penyesuaian kurva atau durasi odontogram dapat melewatkan transisi tinggi.
- Asal & tujuan: P1-11 → `design/02-design-tokens.md` dan `domains/07-odontogram/ui.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a); D-425)

### T-C007 — Notasi Tailwind berbasis skala dan rumus tata letak belum tercakup
- Dokumen lama & bagian: `project_doc/design/02-design-tokens.md` §6.2 dan §7 (baris 118–132, 167–183), `project_doc/06-code-style.md` §C6 (baris 458–462).
- Bukti kode: `resources/js/components/appointments/queue-today-card.tsx:27`, `resources/js/components/odontogram/tooth-inspector-levels.tsx:227` dan `resources/js/components/odontogram/tooth-detail-line-guide.tsx:172`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: ukuran angka kartu memanggil skala `--spacing(8)` lewat kelas `text-[length:…]`. Di beberapa susunan kolom, kelas `grid-cols-[…]` menyatakan rasio atau rumus ukuran, seperti `1fr 2fr`. Dokumen melarang ukuran mentah dan memberi contoh pemakaian token, tetapi belum menjelaskan bentuk berbasis skala dan rumus ini.
- Opsi: (a) Tetapkan notasi token dan nama kelas tata letak yang dibutuhkan, lalu pakai konsisten. (b) Pertahankan rumus dan catat kapan memakai kelas skala atau token. (c) Pakai kelas grid standar di tempat yang tidak membutuhkan rasio khusus.
- Rekomendasi: (a), agar pola berulang punya rujukan yang jelas, dengan (c) bila kelas standar memberi tata letak yang setara.
- Dampak bila dibiarkan: peninjau dapat menganggap semua tanda kurung siku melanggar aturan atau menerima ukuran tetap yang ditulis langsung.
- Asal & tujuan: P1-12 → `design/02-design-tokens.md` dan `05-code-style.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a), dengan (c) bila kelas standar setara; D-426)
