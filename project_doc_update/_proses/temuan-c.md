# Temuan selisih kode dan dokumen — C

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen di cakupan orchestrator C, untuk diputuskan user |
| Sumber kebenaran | Kode di commit `52c8d6b` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Dokumen lama](../../project_doc/), `peta-migrasi-*.md` bila sudah tersedia |

Temuan dinomori T-C001 dan seterusnya sesuai §6 kontrak struktur. Setiap temuan berstatus **Menunggu user** sampai keputusan dicatat.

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
- Status: Menunggu user

### T-C002 — Aturan keadaan kosong bertentangan dengan animasi Data Table
- Dokumen lama & bagian: `project_doc/design/04-components.md` §7.1, §7.1a dan §10 (baris 226–231, 514–520), serta `project_doc/10-decision-log.md` §1 D-305 (baris 337).
- Bukti kode: `resources/js/components/data-table/data-table.tsx:53–55,270–277` dan `resources/js/components/data-table/data-table-empty-animation.tsx:5–17`.
- Jenis: dokumen-bertentangan.
- Uraian: §10 menyatakan keadaan kosong tanpa ilustrasi. §7 dan D-305 mewajibkan animasi dekoratif di atas pesan Data Table kosong. Kode merender animasi itu di dalam baris kosong dan menyembunyikannya dari pembaca layar.
- Opsi: (a) Catat aturan umum dan tautkan ketentuan Data Table yang sudah disetujui D-305. (b) Ubah D-305 dan hilangkan animasi dalam tiket terpisah.
- Rekomendasi: (a), karena keputusan D-305 dan implementasi sudah sejalan.
- Dampak bila dibiarkan: pengembang dapat menghapus animasi tabel atau memasangnya pada semua keadaan kosong.
- Asal & tujuan: P1-07 → `design/04-components/05-overlays-feedback.md` dan `design/04-components/04-data-table.md`.
- Status: Menunggu user

### T-C003 — Komponen kit memuat ukuran tetap yang ditulis langsung
- Dokumen lama & bagian: `project_doc/06-code-style.md` §C6 (baris 458–464) dan `project_doc/design/README.md` §Aturan (baris 17–19).
- Bukti kode: `resources/js/components/ui/tooltip.tsx:49`, `resources/js/components/ui/checkbox.tsx:15`, `resources/js/components/ui/select.tsx:68`, `resources/js/components/ui/dropdown-menu.tsx:43,231` dan `resources/js/components/ui/sidebar.tsx:329`.
- Jenis: kode-melanggar-dokumen.
- Uraian: radius dan pergeseran panah tooltip memuat 2px, kotak centang memuat radius 4px, serta Select dan menu menetapkan lebar minimal 8rem lewat nilai arbitrer. Rel sidebar tanpa pemakai juga menyimpan lebar garis 2px. Aturan ukuran mentah berlaku pada komponen kit.
- Opsi: (a) Ganti ukuran yang ekuivalen dengan skala yang ada dan hapus ukuran pada rel jika rel disetujui untuk dihapus. (b) Ajukan token bernama untuk ukuran yang belum dapat dinyatakan dengan skala proyek.
- Rekomendasi: (a), lalu (b) jika hasil cek visual menunjukkan ukuran tertentu memang harus dipertahankan.
- Dampak bila dibiarkan: ukuran sumber ganda dapat berbeda ketika skala desain berubah.
- Asal & tujuan: P1-05 → `design/02-design-tokens.md`, `design/03-layout-navigation.md`, `design/04-components/01-buttons-forms.md`, `design/04-components/05-overlays-feedback.md` dan `05-code-style.md`.
- Status: Menunggu user

### T-C004 — Aturan warna dan ukuran untuk PDF belum ditentukan
- Dokumen lama & bagian: `project_doc/design/README.md` §Aturan (baris 17–19), `project_doc/design/06-screens.md` §5 (baris 85) dan `project_doc/design/07-ux-writing-accessibility.md` §2 (baris 48).
- Bukti kode: `resources/views/pdf/visit-summary.blade.php:8–21` dan `resources/views/pdf/operational-report.blade.php:8–17`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: kedua PDF menetapkan warna hitam/abu-abu, ukuran teks dan margin cetak langsung di CSS Blade. Aturan desain menjelaskan token komponen layar dan menyebut aksi cetak atau ekspor, tanpa menetapkan palet atau skala cetak.
- Opsi: (a) Tetapkan kontrak cetak netral bersama sesuai kedua PDF. (b) Tetapkan token cetak terpisah dan seragamkan template dalam tiket tersendiri. (c) Catat gaya cetak sebagai kontrak masing-masing domain.
- Rekomendasi: (a), agar kedua ekspor memakai acuan cetak yang dapat diperiksa pengguna.
- Dampak bila dibiarkan: template PDF berikutnya dapat memakai ukuran atau warna yang berbeda tanpa keputusan desain.
- Asal & tujuan: P1-03 → `design/02-design-tokens.md`, `domains/10-reports-audit/ui.md` dan milik B: `domains/06-clinical-records/ui.md`.
- Status: Menunggu user

### T-C005 — Varian dan rel sidebar kit tanpa pemakai produksi
- Dokumen lama & bagian: `SOUL.md` §A1 (baris 25), `project_doc/design/04-components.md` §1 dan §5 (baris 17–25, 118–136), `project_doc/design/07-ux-writing-accessibility.md` §2 (baris 50) dan `project_doc/06-code-style.md` §C6 (baris 464).
- Bukti kode: `resources/js/components/ui/button.tsx:10–21`, `resources/js/components/ui/badge.tsx:10–34,50–61`, `resources/js/components/ui/sidebar.tsx:317–330,742–764` dan `resources/js/components/assistant-calendar/appointment-card.tsx:155–158`.
- Jenis: kode-melanggar-dokumen.
- Uraian: pencarian kode produksi tidak menemukan pemakai `Button` varian `secondary`, `Badge` varian `secondary`, `destructive` dan `outline`, atau `SidebarRail`. Rel menyimpan nama aksesibel dan judul “Toggle sidebar”. `Badge` dengan varian bawaan tetap dipakai secara implisit oleh penanda baru di kotak kalender.
- Opsi: (a) Hapus ekspor dan varian yang terbukti tak terpakai, beserta cakupan test yang khusus menguncinya. (b) Pindahkan bagian kit tersebut ke arsip jika perlu dirujuk lagi. (c) Biarkan dan catat statusnya.
- Rekomendasi: (a), dengan menjaga varian bawaan Badge dan penanda jenis yang masih dipakai.
- Dampak bila dibiarkan: kode baru dapat memakai kembali nama aksesibel Inggris atau varian yang belum punya ketentuan tampilan proyek.
- Asal & tujuan: P1-10 + P2-07 → `design/03-layout-navigation.md`, `design/04-components/01-buttons-forms.md`, `design/04-components/02-cards-alerts-badges.md` dan `design/05-ux-writing.md`.
- Status: Menunggu user

### T-C006 — Animasi tinggi odontogram memakai durasi dan kurva lokal
- Dokumen lama & bagian: `project_doc/design/02-design-tokens.md` §10 dan §13 (baris 273–278, 332–334) dan `project_doc/06-code-style.md` §C2 (baris 420–422).
- Bukti kode: `resources/js/components/odontogram/animated-height.tsx:5,29–33`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: perubahan tinggi memakai kelas `duration-300 ease-out` dan dimatikan saat preferensi kurangi gerak aktif. Keduanya belum dicatat bersama durasi dan kurva odontogram. Tinggi terukur dan konstanta `EDGE_PAD_PX` sudah diizinkan §C2.
- Opsi: (a) Pakai durasi dan kurva odontogram bernama setelah kesesuaian visual diperiksa. (b) Ajukan token gerak khusus bila transisi tinggi membutuhkan perilaku tersendiri. (c) Catat kelas yang dipakai sebagai keadaan saat ini.
- Rekomendasi: (a), agar transisi tinggi memiliki rujukan gerak yang sama dengan komponen odontogram lain.
- Dampak bila dibiarkan: penyesuaian kurva atau durasi odontogram dapat melewatkan transisi tinggi.
- Asal & tujuan: P1-11 → `design/02-design-tokens.md` dan `domains/07-odontogram/ui.md`.
- Status: Menunggu user

### T-C007 — Notasi Tailwind berbasis skala dan rumus tata letak belum tercakup
- Dokumen lama & bagian: `project_doc/design/02-design-tokens.md` §6.2 dan §7 (baris 118–132, 167–183), `project_doc/06-code-style.md` §C6 (baris 458–462).
- Bukti kode: `resources/js/components/appointments/queue-today-card.tsx:27`, `resources/js/components/odontogram/tooth-inspector-levels.tsx:227` dan `resources/js/components/odontogram/tooth-detail-line-guide.tsx:172`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: ukuran angka kartu memanggil skala `--spacing(8)` lewat kelas `text-[length:…]`. Di beberapa susunan kolom, kelas `grid-cols-[…]` menyatakan rasio atau rumus ukuran, seperti `1fr 2fr`. Dokumen melarang ukuran mentah dan memberi contoh pemakaian token, tetapi belum menjelaskan bentuk berbasis skala dan rumus ini.
- Opsi: (a) Tetapkan notasi token dan nama kelas tata letak yang dibutuhkan, lalu pakai konsisten. (b) Pertahankan rumus dan catat kapan memakai kelas skala atau token. (c) Pakai kelas grid standar di tempat yang tidak membutuhkan rasio khusus.
- Rekomendasi: (a), agar pola berulang punya rujukan yang jelas, dengan (c) bila kelas standar memberi tata letak yang setara.
- Dampak bila dibiarkan: peninjau dapat menganggap semua tanda kurung siku melanggar aturan atau menerima ukuran tetap yang ditulis langsung.
- Asal & tujuan: P1-12 → `design/02-design-tokens.md` dan `05-code-style.md`.
- Status: Menunggu user

## 2. Teks & aksesibilitas

### T-C008 — Standar aksesibilitas: tetap WCAG 2.1 AA atau naik ke WCAG 2.2 AA
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §5 (baris 333–374) dan `DESIGN.md` aturan 10 (baris 26–30).
- Bukti kode: 2.4.11 — `resources/js/components/app-top-bar.tsx:32` memasang bar menempel di atas, `resources/js/layouts/patient/patient-bottom-nav.tsx:49` memasang navigasi tetap di bawah, dan `resources/js/layouts/patient/patient-mobile-layout.tsx:21` menyisakan ruang untuk navigasi. Belum dicek apakah fokus pernah tertutup seluruhnya saat menggulir. 2.5.7 — `resources/js/pages/staff/assistant-dashboard.tsx:134,166–174` menghubungkan drag dan tombol “Pindahkan…” ke `MoveAppointmentDialog`, yang menyediakan pilihan tujuan dan urutan (`resources/js/components/assistant-calendar/panels/move-appointment-dialog.tsx:28–35`). Cakupan seluruh aksi drag belum dicek. 2.5.8 — `resources/js/components/ui/button.tsx:23–27` memberi tombol ikon standar 44×44px di ponsel dan 40×40px mulai `md`. Sasaran lain dan jarak antarsasaran belum diukur. 3.3.8 — `resources/js/pages/auth/verify-otp.tsx:125–143` merender satu input teks dengan `autocomplete="one-time-code"` dan tanpa penangan tempel di input. `resources/js/pages/auth/login.tsx:104–110` memakai `autocomplete="current-password"`. Tempel kode dan pengisian sandi lewat pengelola sandi belum diuji di browser.
- Jenis: lain (keputusan standar, U-C6).
- Uraian: standar proyek saat ini WCAG 2.1 AA. Rekomendasi WCAG 2.2 terbit pertama kali 5 Oktober 2023 dan menambah empat kriteria tingkat AA: 2.4.11 Focus Not Obscured (Minimum), 2.5.7 Dragging Movements, 2.5.8 Target Size (Minimum) 24×24 CSS px dengan kondisi pengecualian, dan 3.3.8 Accessible Authentication (Minimum). [W3C — kriteria baru](https://www.w3.org/WAI/standards-guidelines/wcag/new-in-22/) · [W3C — terbitan 5 Oktober 2023](https://www.w3.org/TR/2023/REC-WCAG22-20231005/).
- Opsi: (a) Tetap WCAG 2.1 AA. (b) Naik ke WCAG 2.2 AA dan buka pekerjaan terpisah untuk memeriksa serta memperbaiki selisih keempat kriteria. (c) Tetap WCAG 2.1 AA dan catat empat kriteria di `09-open-items.md` sebagai usulan.
- Rekomendasi: (c), karena U-C6 mempertahankan standar saat ini dan bukti kode memberi titik awal untuk pemeriksaan per kriteria sebelum memilih target baru.
- Dampak bila dibiarkan: fokus, cara pindah tanpa seret, ukuran sasaran dan bantuan autentikasi belum memiliki pemeriksaan lengkap terhadap kriteria baru.
- Asal & tujuan: U-C6 → `design/06-accessibility.md` dan `09-open-items.md` (milik A bila opsi (c) disetujui).
- Status: Menunggu user

### T-C009 — Ambang tata letak menu bagian pasien berbeda di glosarium
- Dokumen lama & bagian: `project_doc/11-glossary.md` §11 (baris 407–414), `project_doc/design/03-layout-navigation.md` §7a (baris 304–308) dan `project_doc/design/04-components.md` §3.1 (baris 90–94).
- Bukti kode: `resources/js/components/patients/patient-tabs.tsx:78,92–96,114`.
- Jenis: dokumen-bertentangan.
- Uraian: glosarium menyebut pita gulir di bawah 1024px. Desain dan kode memakai pita gulir sampai 1279px dan daftar tegak mulai 1280px (`xl`), sesuai D-343.
- Opsi: (a) Tulis ambang 1280px di rujukan komponen dan tautkan dari uraian layar. (b) Ajukan perubahan breakpoint, beserta cek ulang ruang tabel setelah panel profil berdampingan.
- Rekomendasi: (a), mengikuti breakpoint yang disetujui untuk panel dan tabel.
- Dampak bila dibiarkan: implementasi baru dapat membuat tabel terlalu sempit pada rentang 1024–1279px.
- Asal & tujuan: P2-13 → `design/03-layout-navigation.md` (pola menu panel).
- Status: Menunggu user

### T-C010 — Walk-in mempunyai dua tombol Cari dengan konteks berbeda
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2 (baris 39) dan `project_doc/design/06-screens.md` §5 (baris 79).
- Bukti kode: `resources/js/components/booking/walk-in-patient-field.tsx:245–253,325–333,578–586`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: pencarian pasien dan pemilih akun keluarga sama-sama memakai tombol bertuliskan “Cari”. Pemilih akun memberi tombol nama aksesibel “Cari akun”. Tabel kata baku hanya menyebut tombol pada pencarian pasien.
- Opsi: (a) Catat kedua konteks tombol walk-in sesuai kode. (b) Ajukan perubahan label tampak tombol akun menjadi “Cari akun” dan dokumentasikan keputusan.
- Rekomendasi: (a), agar aturan cari otomatis di Data Table dan pencarian manual walk-in dapat diterapkan pada tempatnya masing-masing.
- Dampak bila dibiarkan: tombol pemilih akun dapat dihapus ketika mengikuti pernyataan “satu-satunya tombol” secara literal.
- Asal & tujuan: P2-03 → `design/05-ux-writing.md` dan milik B: `domains/04-booking/ui.md`.
- Status: Menunggu user

### T-C011 — Format bulan kalender kit masih dikerjakan di komponen
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §3 (baris 259–275) dan `project_doc/06-code-style.md` §C6 (baris 465).
- Bukti kode: `resources/js/components/ui/calendar.tsx:35–39,194`, `resources/js/lib/format-date.ts:67–76`, `resources/js/components/appointments/queue-today.ts:17–24` dan `resources/js/components/sessions/session-options.ts:103–116`.
- Jenis: kode-melanggar-dokumen.
- Uraian: format bulan pendek untuk pilihan bulan di komponen kalender dibuat dengan `toLocaleString` langsung. Komponen juga membentuk atribut internal `data-day`, dan kode antrean serta sesi menghitung kunci tanggal internal. Pemisah ribuan pada laporan dan skala odontogram adalah format angka tersendiri (`resources/js/pages/staff/reports/index.tsx:211`, `resources/js/components/reports/report-table.tsx:92`, `resources/js/components/odontogram/line-guide-items.ts:22`).
- Opsi: (a) Pusatkan format bulan tampak di `format-date.ts` dan jelaskan cakupan aturan format tanggal UI. (b) Pusatkan juga pembentukan kunci internal setelah konsumen tiap format diperiksa.
- Rekomendasi: (a), karena menyelesaikan selisih format yang dibaca pengguna dan memperjelas lingkup aturan.
- Dampak bila dibiarkan: format bulan dapat berbeda saat pola bahasa tanggal berubah.
- Asal & tujuan: P2-11 → `design/05-ux-writing.md` dan `05-code-style.md`.
- Status: Menunggu user

### T-C012 — Prinsip brand masih menyebut latar mint dan ukuran huruf umum
- Dokumen lama & bagian: `SOUL.md` §B1 (baris 54–57), `DESIGN.md` aturan 2 dan 6 (baris 18, 22) dan `project_doc/design/02-design-tokens.md` §2 dan §6.2 (baris 32, 118–123).
- Bukti kode: `resources/css/app.css:210–217,290–295` dan `resources/js/components/ui/input.tsx:11`.
- Jenis: dokumen-bertentangan.
- Uraian: SOUL menggambarkan latar mint lembut dan huruf 16px secara umum. Tema D-252 memakai gradasi sage ke krem dan menghapus token mint. Skala desain menetapkan 16px untuk teks isi, serta ukuran khusus untuk kontrol dan tabel. Contohnya input 16px di ponsel dan 14px mulai `md`.
- Opsi: (a) Tulis prinsip keterbacaan dan rujuk token tema serta skala huruf untuk detail. (b) Ajukan perubahan tema dan skala ke aturan lama melalui keputusan desain.
- Rekomendasi: (a), agar SOUL menyampaikan tujuan keterbacaan dan nilai desain punya satu sumber.
- Dampak bila dibiarkan: pekerjaan baru dapat mengembalikan warna yang sudah diganti atau memperlakukan 16px sebagai ukuran wajib semua teks.
- Asal & tujuan: P2-10 → `design/01-principles-brand.md` dan `_root/SOUL.md` (milik A).
- Status: Menunggu user

### T-C013 — Istilah kode verifikasi di layar pasien belum baku
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §1 dan §4 (baris 19, 326) dan `SOUL.md` §B1 (baris 57).
- Bukti kode: `resources/js/pages/auth/verify-otp.tsx:125`, `resources/js/pages/auth/verify-otp.test.tsx:85` dan `resources/js/components/admin/whatsapp-status-card.tsx:257–261`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: panduan memakai “Kode verifikasi” sebagai contoh bahasa sehari-hari. Layar pasien memakai “Kode OTP” dan test mencari label itu. Istilah “pengiriman OTP” juga dipakai untuk statistik admin sebagaimana tertulis di §4.
- Opsi: (a) Tetapkan “Kode verifikasi” untuk pasien dan ubah layar serta test dalam tiket terpisah, dengan “OTP” untuk statistik admin. (b) Bakukan “Kode OTP” untuk pasien dan perbarui panduan. (c) Pertahankan istilah per layar dan catat konteksnya.
- Rekomendasi: (a), karena nama pasien-facing yang berbahasa sehari-hari lebih mudah dipahami dan istilah statistik tetap dapat digunakan.
- Dampak bila dibiarkan: panduan bahasa dan label yang diajarkan test memberi contoh berbeda untuk isian yang sama.
- Asal & tujuan: P2-08 → `design/05-ux-writing.md` dan milik B: `domains/01-auth-account/ui.md`.
- Status: Menunggu user

### T-C014 — Pesan galat kalender lama masih tercantum bersama teks aktif
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2d (baris 194–196, 223–230).
- Bukti kode: `resources/js/components/live/freshness-indicator.tsx:120–125` dan `resources/js/pages/staff/assistant-dashboard.tsx:110–155`.
- Jenis: dokumen-usang.
- Uraian: tabel teks lama masih memuat “Gagal memuat kalender. Periksa koneksi internet.” dan bagian D-319 menyatakan penggantinya. Indikator sebaris aktif memakai “Data belum dapat dimuat” saat belum ada data dan “Belum diperbarui sejak …” untuk data basi.
- Opsi: (a) Tulis teks sebaris D-319 sebagai keadaan saat ini. (b) Pertahankan catatan teks lama di riwayat sebagai rujukan penelusuran.
- Rekomendasi: (a), karena pembaca membutuhkan teks yang tampil saat ini dan riwayat keputusan sudah tersedia di Git.
- Dampak bila dibiarkan: perbaikan kalender berikutnya dapat menyalin pesan yang sudah diganti.
- Asal & tujuan: P2-04 → `domains/08-assistant-calendar/ui.md` dan `design/04-components/05-overlays-feedback.md`.
- Status: Menunggu user

### T-C015 — Nama aksesibel strip tanggal booking belum memiliki aturan sendiri
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2 dan §2b (baris 44, 125–135), `project_doc/10-decision-log.md` §1 D-292 (baris 324).
- Bukti kode: `resources/js/components/booking/date-strip.tsx:161–169`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: “Pilih tanggal” dicantumkan sebagai teks yang dihindari pada pemilih tanggal D-292 untuk filter daftar. Booking memakai frasa yang sama sebagai nama aksesibel grup radio tanggal. Tabel teks belum menjelaskan beda cakupan kedua kontrol.
- Opsi: (a) Jelaskan cakupan filter daftar dan dokumentasikan nama grup strip di alur booking. (b) Bakukan satu penamaan, misalnya “Tanggal pendaftaran”, dengan keputusan teks dan test di tiket terpisah.
- Rekomendasi: (a), karena keputusan D-292 mengatur filter daftar dan strip booking adalah grup pilihan sesi.
- Dampak bila dibiarkan: peninjau dapat menerapkan aturan tombol filter pada nama aksesibel grup radio.
- Asal & tujuan: P2-06 → `design/05-ux-writing.md` dan milik B: `domains/04-booking/ui.md`.
- Status: Menunggu user

### T-C016 — Teks tombol probing belum dicatat bersama kontrol odontogram
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2 dan §2d (baris 47, 210) dan `project_doc/design/04-components.md` §12.3–§12.4 (baris 566–580).
- Bukti kode: `resources/js/components/odontogram/probing-footer.tsx:31–55`, `resources/js/components/odontogram/tooth-recorded-summary.tsx:104–120` dan `resources/js/components/odontogram/tooth-inspector-levels.tsx:117–120`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: “Ubah” dan “Hapus entri” sudah ditulis sebagai aksi draf di §12.3. Footer probing berganti antara “Sebelumnya” dan “Gigi {n}”, tetapi §12.4 belum mencatat pergantian label itu.
- Opsi: (a) Dokumentasikan label dan konteks probing di UI domain. (b) Ajukan label tujuan yang lebih jelas dan uji nama aksesibelnya di tiket terpisah.
- Rekomendasi: (a), agar label aksi khusus odontogram tetap dekat dengan aturan komponennya.
- Dampak bila dibiarkan: aturan teks paginasi D-304 dapat diterapkan pada aksi antar gigi yang berbeda fungsi.
- Asal & tujuan: P2-05 (sebagian) → `domains/07-odontogram/ui.md`.
- Status: Menunggu user

### T-C017 — Label Unduh untuk berkas belum tercakup di daftar kata baku
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2 (baris 48).
- Bukti kode: `resources/js/components/medical-files/medical-file-list.tsx:76–86` dan `resources/js/components/medical-files/patient-medical-file-table.tsx:69–78`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: tabel bahasa membakukan “Ekspor” untuk laporan dan menghindari “Download”. Tautan unduh berkas yang sudah ada berlabel “Unduh” dengan nama aksesibel “Unduh {nama berkas}”. Pasangan ini belum tercatat sebagai pola kata baku.
- Opsi: (a) Catat “Unduh” untuk berkas yang sudah ada dan “Ekspor” untuk hasil yang dibangkitkan. (b) Dokumentasikan “Unduh” hanya di layar lampiran.
- Rekomendasi: (a), karena kedua tindakan menghasilkan pengalaman yang berbeda dan label yang ada sudah menjelaskannya.
- Dampak bila dibiarkan: layar baru dapat memakai “Ekspor” untuk unduhan lampiran biasa.
- Asal & tujuan: P2-12 → `design/05-ux-writing.md` dan milik B: `domains/06-clinical-records/ui.md`.
- Status: Menunggu user

### T-C018 — Judul awal punya cadangan nama berbeda
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §5 (baris 372–373) dan `project_doc/02-trd.md` §5 (baris 330).
- Bukti kode: `resources/views/app.blade.php:24`, `config/app.php:16` dan `resources/js/app.tsx:7–11`.
- Jenis: kode-melanggar-dokumen.
- Uraian: judul awal Blade memiliki cadangan “Laravel” jika kunci konfigurasi nama absen. Konfigurasi normal sudah menyediakan nilai bawaan APP_NAME dan judul Inertia mengikuti prop nama. Cadangan kedua berseberangan dengan aturan satu sumber nama.
- Opsi: (a) Hapus cadangan Blade yang berulang dan gunakan `config('app.name')`. (b) Gunakan satu pembantu konfigurasi untuk semua konsumen judul.
- Rekomendasi: (a), karena konfigurasi sudah memegang nilai bawaan.
- Dampak bila dibiarkan: judul awal dapat memakai nama framework jika kunci konfigurasi absen.
- Asal & tujuan: P2-15 → `design/05-ux-writing.md`.
- Status: Menunggu user

### T-C019 — Metadata glosarium masih mengarah ke PRD v1.5
- Dokumen lama & bagian: `project_doc/11-glossary.md` metadata (baris 3–6), `project_doc/01-prd.md` metadata (baris 3–6) dan `project_doc/README.md` §Urutan baca (baris 9).
- Bukti kode: selisih metadata antardokumen. PRD pada commit acuan berlabel v1.6.
- Jenis: dokumen-usang.
- Uraian: glosarium masih menampilkan v1.5 sebagai versi sumber. Istilah yang diperiksa di temuan ini tidak menunjukkan perubahan makna karena kenaikan versi.
- Opsi: (a) Saat glosarium dilebur, tautkan sumber sesuai topik dan gunakan metadata commit acuan. (b) Pertahankan v1.5 sebagai catatan riwayat.
- Rekomendasi: (a), karena dokumen baru menggantikan glosarium terpusat dan versi lama dapat dirujuk lewat Git.
- Dampak bila dibiarkan: pembaca dapat mengira v1.5 masih PRD aktif.
- Asal & tujuan: P2-14 → `05-code-style.md` dan indeks istilah `README.md` (milik A).
- Status: Menunggu user

## 3. Engineering

### T-C020 — Inventaris paket langsung belum mencakup komponen kit dan pin platform
- Dokumen lama & bagian: `AGENTS.md` §4 (baris 58) dan `project_doc/02-trd.md` §2.1–§2.4 (baris 24–154).
- Bukti kode: `composer.json:27–36`, `package.json:14–73`, `vite.config.ts:1–21` dan `resources/css/app.css:3`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: TRD mencatat sebagian nama paket dan menyebut Radix UI serta React Compiler secara kelompok. Manifest juga mendeklarasikan paket tanpa entri sendiri, antara lain `laravel/sail`, `laravel/pao`, `mockery/mockery`, `pestphp/pest-plugin-laravel`, `@inertiajs/vite`, beberapa paket Radix UI dan perangkat build. Dua paket biner Rollup dipin ke 4.9.5 di `optionalDependencies` tanpa alasan tertulis di TRD. Deklarasi manifest belum membuktikan bahwa sebuah paket bisa dicopot.
- Opsi: (a) Konfirmasi daftar paket langsung dan alasan tiap pin platform, lalu catat yang diperlukan. Ajukan penghapusan paket yang terbukti tidak dipakai melalui tiket terpisah. (b) Biarkan daftar ringkas dan jadikan manifest sebagai indeks paket kit yang sudah ada. (c) Ajukan pencopotan pin Rollup setelah kebutuhan lintas platform terbukti.
- Rekomendasi: (a), agar dependensi yang boleh dipertahankan dan pin yang perlu dievaluasi dapat dibedakan dengan bukti.
- Dampak bila dibiarkan: tim sulit membedakan dependensi sah dari sisa scaffold dan dapat menghapus pin yang dibutuhkan atau mempertahankan pin tanpa alasan.
- Asal & tujuan: P3-03 + P3-04 → `07-environments.md` dan milik B: `02-architecture.md` (ringkasan stack).
- Status: Menunggu user

### T-C021 — Tabel CI kurang tepat soal waktu, urutan job dan cache
- Dokumen lama & bagian: `project_doc/02-trd.md` §4, CI GitHub Actions (baris 253–264).
- Bukti kode: `.github/workflows/tests.yml:29–32,55–57,115–118,172–173,252–255,315–316,406–411`.
- Jenis: dokumen-usang.
- Uraian: tabel menyebut empat job berjalan bersamaan dengan timeout 45 menit di tiap job dan cache untuk kedua lockfile npm. `cek`, `php` dan `browser` memiliki timeout 45 menit. `ci` menunggu tiga job itu dan punya timeout 5 menit. Hanya `cek` memasukkan lockfile WhatsApp ke kunci cache.
- Opsi: (a) Catat timeout, ketergantungan dan cache per job sesuai workflow. (b) Ajukan perubahan workflow jika ada kebutuhan runtime atau cache tambahan yang diukur.
- Rekomendasi: (a), karena workflow menyediakan konfigurasi yang langsung dapat dirujuk.
- Dampak bila dibiarkan: saat menyelidiki CI yang lambat, tim dapat mencari cache di job yang keliru atau mengira job penutup masih berjalan paralel.
- Asal & tujuan: P3-12 → `07-environments.md` dan `06-testing.md`.
- Status: Menunggu user

### T-C022 — Lokasi fixture, harness dan data golden frontend belum diatur
- Dokumen lama & bagian: `project_doc/08-testing.md` §2, §3 dan §3a butir 3 (baris 44–54, 182–202, 236–242) dan `project_doc/06-code-style.md` §C1 (baris 382–389).
- Bukti kode: `resources/js/components/odontogram/odontogram-geometry-golden.test.tsx:154`, `resources/js/components/odontogram/odontogram-fixture.ts`, `resources/js/components/appointments/approval-fixture.ts`, `resources/js/components/assistant-calendar/panels/walk-in-panel.test.tsx:11–19` dan `tsconfig.json:115–118`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: data golden geometri, fixture dan harness khusus test berada di folder sumber `resources/js`. Dokumen menjelaskan test di sebelah komponen dan data golden yang dipakai, tetapi tidak menetapkan lokasi berkas pendukung tersebut. TypeScript mencakup berkas TS/TSX di folder ini. Pencarian impor sampel tidak menemukan pemakai produksi.
- Opsi: (a) Hapus berkas pendukung yang terbukti tidak diperlukan. (b) Pindahkan berkas yang masih dipakai ke folder fixture test yang disepakati dan perbarui rujukan. (c) Biarkan di lokasi saat ini dan catat letaknya.
- Rekomendasi: (b), agar batas berkas pendukung test jelas dan data golden yang masih dipakai tetap dipertahankan.
- Dampak bila dibiarkan: berkas khusus test lebih mudah diimpor tidak sengaja oleh sumber produksi dan lokasi fixture baru menjadi tidak konsisten.
- Asal & tujuan: P3-08 + P4a-06 → `06-testing.md` dan `domains/07-odontogram/tests.md`.
- Status: Menunggu user

### T-C023 — Pencatat kejadian pendaftaran memiliki dua metode publik
- Dokumen lama & bagian: `project_doc/06-code-style.md` §B4 (baris 220–225).
- Bukti kode: `app/Actions/Appointments/RecordAppointmentEvent.php:11–45`, `app/Actions/Fortify/CreateNewUser.php:12,25`, `app/Actions/Patients/AssignsPatientAccount.php:19` dan `app/Actions/Admin/CleanAuditLogs.php:13`.
- Jenis: kode-melanggar-dokumen.
- Uraian: `RecordAppointmentEvent` di folder Action menyediakan `statusChanged()` dan `reordered()`, tanpa `handle()`. `CreateNewUser` menyediakan `create()` untuk kontrak Fortify. Kelas abstrak dan turunan paket memakai bentuk lain yang jangan disamakan dengan kelas aksi bisnis konkret.
- Opsi: (a) Tempatkan pencatat sebagai pembantu yang berfokus merekam dua bentuk kejadian dan uraikan kontrak adapter framework pada dokumen. (b) Pecah pencatatan menjadi Action per operasi dengan satu `handle()` masing-masing, setelah peran keduanya dikonfirmasi. (c) Biarkan bentuk sekarang.
- Rekomendasi: (a), karena pencatat dipakai ulang oleh beberapa aksi dan aturan satu `handle()` tetap jelas bagi aksi bisnis.
- Dampak bila dibiarkan: pengembang dapat menyalin pencatat sebagai pola Action umum atau mengganti nama metode yang diwajibkan framework.
- Asal & tujuan: P3-18 → `05-code-style.md` dan milik B: `domains/04-booking/backend.md` (pencatat kejadian).
- Status: Menunggu user

### T-C024 — FormRequest pengaturan akun memakai otorisasi berbasis pemilik sesi
- Dokumen lama & bagian: `project_doc/06-code-style.md` §B5 (baris 232–256).
- Bukti kode: `app/Http/Requests/Settings/ProfileUpdateRequest.php:9–24`, `app/Http/Requests/Settings/PasswordUpdateRequest.php:9–27`, `routes/settings.php:9–13,26–27`, `app/Http/Controllers/Settings/ProfileController.php:24–26` dan `app/Http/Controllers/Settings/SecurityController.php:28–34`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: kedua request tulis memiliki aturan validasi dan tidak mendefinisikan `authorize()`. Rute memakai `auth` dan controller selalu mengubah pengguna sesi, tanpa mengambil ID pengguna target dari request. §B5 menjelaskan Policy untuk `authorize()` tetapi belum menjelaskan pola tulis diri sendiri. Request daftar Admin yang disebut penelusur mewarisi kontrak validasi melalui `PagedSearchListRequest` (`app/Http/Requests/Admin/PagedSearchListRequest.php:12–23`).
- Opsi: (a) Nyatakan tanggung jawab rute dan controller untuk operasi diri sendiri serta kapan Policy diperlukan. (b) Ajukan Policy eksplisit bagi operasi diri sendiri dan tambahkan test yang sesuai.
- Rekomendasi: (a), agar batas otorisasi terlihat dari cara resource target ditentukan.
- Dampak bila dibiarkan: alur akun sendiri dapat ditiru pada request dengan target pengguna lain tanpa pemeriksaan lingkup yang diperlukan.
- Asal & tujuan: P3-19 (sebagian) → `05-code-style.md` dan milik B: `domains/01-auth-account/backend.md`.
- Status: Menunggu user

### T-C025 — Format commit proyek lebih ketat dan belum mengatur perubahan tidak kompatibel
- Dokumen lama & bagian: `project_doc/06-code-style.md` §F4 (baris 551–553) dan `AGENTS.md` §4, D-22 (baris 62).
- Bukti kode: subjek commit acuan `52c8d6b` memakai `chore(git): …`. Aturan tertulis menentukan format di §F4.
- Jenis: lain (selisih konvensi eksternal, Q-C4).
- Uraian: proyek mewajibkan modul, membatasi tipe ke enam pilihan dan meminta ringkasan bahasa Indonesia berbentuk perintah serta satu perubahan logis per commit. Conventional Commits 1.0 membolehkan scope opsional dan tipe tambahan serta menetapkan tanda `!` atau footer `BREAKING CHANGE` untuk perubahan tidak kompatibel. §F4 belum membahas kedua penanda itu. Larangan atribusi D-22 adalah aturan proyek. [Conventional Commits 1.0 — spesifikasi](https://www.conventionalcommits.org/en/v1.0.0/#specification).
- Opsi: (a) Pertahankan aturan proyek dan minta keputusan tersendiri tentang penanda perubahan tidak kompatibel. (b) Longgarkan modul menjadi opsional dan perluas tipe bila dibutuhkan otomasi. (c) Pertahankan format saat ini dan catat batas penerapan standar eksternal.
- Rekomendasi: (a), karena menyelesaikan celah informasi bagi pembaca riwayat tanpa melepas pola commit yang sudah disepakati.
- Dampak bila dibiarkan: perubahan tidak kompatibel dapat sulit dikenali dari riwayat atau oleh alat yang membaca Conventional Commits.
- Asal & tujuan: U-C2 + Q-C4 → `05-code-style.md`.
- Status: Menunggu user

### T-C026 — Nama branch proyek menambah tipe, ID tiket dan aturan tanda hubung
- Dokumen lama & bagian: `project_doc/06-code-style.md` §F5 (baris 555–562).
- Bukti kode: contoh branch historis `docs/t8.6-seeder-sesi-uji` tercatat di §F5 baris 560. `git check-ref-format --branch` menerima bentuk dengan satu titik maupun bentuk dengan tanda hubung.
- Jenis: lain (selisih konvensi eksternal, Q-C4).
- Uraian: GitHub menyarankan nama branch pendek dan deskriptif. Git menerima titik tunggal di ID, sedangkan proyek menetapkan `<tipe>/<id-tiket>-<ringkasan-kebab-case>`, huruf kecil dan mengganti titik dengan tanda hubung. Nama branch lama yang memakai titik sudah dicatat di §F5. [GitHub flow](https://docs.github.com/en/get-started/using-github/github-flow) · [Git — aturan nama ref](https://git-scm.com/docs/git-check-ref-format).
- Opsi: (a) Pertahankan aturan tambahan proyek untuk branch baru. (b) Izinkan titik dalam ID tiket untuk branch baru. (c) Gunakan nama deskriptif tanpa tipe dan ID wajib.
- Rekomendasi: (a), karena pola yang berlaku memudahkan melacak tiket di riwayat dan tetap sah menurut Git.
- Dampak bila dibiarkan tanpa penjelasan: bentuk yang sah menurut Git dapat disangka otomatis sesuai aturan proyek.
- Asal & tujuan: U-C2 + Q-C4 → `05-code-style.md`.
- Status: Menunggu user

### T-C027 — Dua variabel di contoh env belum tercatat di inventaris
- Dokumen lama & bagian: `project_doc/02-trd.md` §5 (baris 322–360).
- Bukti kode: `.env.example:23,44` dan `.env.staging.example:26,50`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: kedua contoh menyertakan `BCRYPT_ROUNDS` dan `BROADCAST_CONNECTION`. Nama ini belum tercantum di tabel konfigurasi. Repo tidak memiliki `config/hashing.php` atau `config/broadcasting.php` yang diterbitkan. Efek runtime dan status wajibnya belum diverifikasi.
- Opsi: (a) Periksa pemakaian nyata, lalu catat lingkungan dan status wajib tanpa menyalin nilai. (b) Hapus dari contoh melalui tiket terpisah jika sudah terbukti tidak diperlukan. (c) Biarkan contoh sebagai satu-satunya daftar dua variabel itu.
- Rekomendasi: (a), sesuai format inventaris lingkungan yang disetujui pada U-C4.
- Dampak bila dibiarkan: pembaca tidak tahu apakah kedua variabel harus diisi dalam lingkungan baru.
- Asal & tujuan: P3-14 → `07-environments.md`.
- Status: Menunggu user

### T-C028 — Chisel masih tercantum setelah skrip pemasangan kit dihapus
- Dokumen lama & bagian: `project_doc/02-trd.md` §2.4 dan §3 (baris 132, 176–183), `project_doc/06-code-style.md` §F3 (baris 535–538).
- Bukti kode: `composer.json:15`. Pohon berkas pada commit acuan tidak memuat `chisel.php` atau `chisel-paths.php`.
- Jenis: lain (dependensi kit tercatat tanpa pemakai).
- Uraian: TRD sudah menandai Chisel sebagai dependensi dari scaffold yang tidak terpakai setelah skrip fitur auth hilang. Manifest masih memasangnya.
- Opsi: (a) Copot dependensi dan selaraskan lockfile dalam tiket terpisah setelah pemeriksaan pemakaian. (b) Pindahkan rujukan Chisel ke panduan scaffold bila materi itu masih diperlukan. (c) Biarkan dependensi tercantum.
- Rekomendasi: (a), karena fungsi pemasangan yang dijelaskan TRD sudah selesai dan skripnya telah dihapus.
- Dampak bila dibiarkan: paket ikut dipasang dan dipelihara meski alur kerja yang didokumentasikan tidak memakainya.
- Asal & tujuan: P3-02 → `07-environments.md`.
- Status: Menunggu user

### T-C029 — Command contoh inspire masih terdaftar
- Dokumen lama & bagian: `project_doc/06-code-style.md` §A2 dan §F3 (baris 26–35, 535–538) dan `project_doc/02-trd.md` §4 (baris 188–208).
- Bukti kode: `routes/console.php:10–12`.
- Jenis: lain (command scaffold tanpa pemakai repo yang ditemukan).
- Uraian: command contoh `inspire` masih didaftarkan. Pencarian pada skrip, test, scheduler dan panduan proyek tidak menemukan pemakai. Pemanggilan manual di luar repo belum diketahui.
- Opsi: (a) Hapus jika pemilik mengonfirmasi tidak digunakan. (b) Pindahkan ke contoh pengembangan bila ada kebutuhan tutorial. (c) Biarkan tersedia.
- Rekomendasi: (a), untuk merapikan daftar command yang dibutuhkan proyek.
- Dampak bila dibiarkan: command contoh dapat disangka bagian dari operasi aplikasi.
- Asal & tujuan: P3-15 → `07-environments.md` dan `05-code-style.md`.
- Status: Menunggu user

### T-C030 — Komentar PHPStan di CI menyebut migrasi di luar lingkup analisis
- Dokumen lama & bagian: `project_doc/02-trd.md` §4, CI GitHub Actions (baris 263–266) dan `project_doc/06-code-style.md` §A5 (baris 94–99).
- Bukti kode: `.github/workflows/tests.yml:26–27`, `phpstan.neon:5–11` dan `database/migrations/2026_11_12_013014_create_odontogram_entries_table.php:9–12`.
- Jenis: lain (komentar kode bertentangan dengan konfigurasi).
- Uraian: komentar workflow menyebut konfigurasi PHPStan tanpa path migrasi. `phpstan.neon` memasukkan seluruh `database/`, yang berisi folder migrasi.
- Opsi: (a) Betulkan komentar sesuai lingkup saat ini. (b) Ajukan perubahan lingkup analisis bila migrasi memang perlu dikecualikan.
- Rekomendasi: (a), agar komentar dapat dipakai untuk memahami pemeriksaan yang dijalankan.
- Dampak bila dibiarkan: penulis migrasi dapat mengira PHPStan mengabaikan berkasnya.
- Asal & tujuan: P3-01 → `07-environments.md` dan `05-code-style.md`.
- Status: Menunggu user

### T-C031 — Aturan ekspor Git masih merujuk workflow lama
- Dokumen lama & bagian: `project_doc/02-trd.md` §4, CI GitHub Actions (baris 250–264), dan `project_doc/06-code-style.md` §F3 (baris 535–538).
- Bukti kode: `.gitattributes:11` dan `.github/workflows/tests.yml:24–32`. `.github/workflows/browser-tests.yml` absen dari pohon berkas acuan.
- Jenis: lain (konfigurasi ekspor merujuk path usang).
- Uraian: `export-ignore` terpasang pada nama workflow lama. CI aktif dan shard Browser berada di `tests.yml`.
- Opsi: (a) Hapus entri usang. (b) Arahkan entri ke `tests.yml` jika arsip ekspor memang harus mengecualikan workflow aktif. (c) Biarkan entri sebagai cadangan.
- Rekomendasi: (a), karena path tidak berlaku dan penggantian target akan mengubah isi arsip.
- Dampak bila dibiarkan: pembaca dapat mengira workflow aktif sudah dikecualikan saat mengekspor arsip Git.
- Asal & tujuan: P3-05 → `07-environments.md`.
- Status: Menunggu user

### T-C032 — Metadata scaffold masih tersisa di manifest dan lockfile
- Dokumen lama & bagian: `project_doc/README.md` §Urutan baca (baris 3–11) dan `project_doc/02-trd.md` §3 dan §4 (baris 160–175, 188–208).
- Bukti kode: `composer.json:3–5,94–97`, `package-lock.json:1–6` dan `package.json:1–14`.
- Jenis: lain (identitas dan skrip scaffold tersisa).
- Uraian: Composer menyimpan nama dan deskripsi starter kit serta langkah `post-create-project-cmd` yang membuat berkas SQLite. Panduan aplikasi memakai MySQL. Lockfile npm masih bernama `feature-m12a`, sementara `package.json` root tidak menamai paket.
- Opsi: (a) Tetapkan identitas proyek untuk kedua manifest dan tinjau langkah SQLite terhadap cara setup yang berlaku. (b) Bersihkan nama lockfile saja setelah nama paket npm ditentukan. (c) Biarkan metadata scaffold dan nyatakan kapan skrip awal itu berlaku.
- Rekomendasi: (a), agar identitas dan cara setup memiliki rujukan yang konsisten.
- Dampak bila dibiarkan: pengguna dapat mengira SQLite adalah jalur setup proyek dan alat pelaporan paket menampilkan nama berbeda.
- Asal & tujuan: P3-09 + P3-13 → `07-environments.md`.
- Status: Menunggu user

### T-C033 — Statistik authorize di panduan mencatat potret lama
- Dokumen lama & bagian: `project_doc/06-code-style.md` §B5 (baris 253–255).
- Bukti kode: deklarasi `function authorize():` di `app/Http/Requests/` pada commit acuan berjumlah 77 `bool` dan 15 `Response`. Contoh `app/Http/Requests/Admin/IndexBranchRequest.php:10` dan `app/Http/Requests/Staff/SavePeriodontalToothRequest.php:15`.
- Jenis: dokumen-usang.
- Uraian: dokumen menulis hitungan bertanggal 24 November 2026, yaitu 76 `bool` dan 15 `Response`. Hitungan statis pada commit acuan kini 92 deklarasi. Dua tipe yang diizinkan tetap sama.
- Opsi: (a) Tulis aturan tipe pengembalian dan contoh aktual tanpa hitungan seluruh repo. (b) Perbarui hitungan statis dengan commit acuan.
- Rekomendasi: (a), karena aturan tipe tidak bergantung pada jumlah request yang ada.
- Dampak bila dibiarkan: angka dalam panduan dapat keliru dipakai sebagai patokan kelengkapan otorisasi saat ini.
- Asal & tujuan: P3-11 → `05-code-style.md`.
- Status: Menunggu user

### T-C034 — Inventaris test WhatsApp masih memuat hitungan lama
- Dokumen lama & bagian: `project_doc/08-testing.md` §5 (baris 3419, 3432).
- Bukti kode: deklarasi `test(` di `whatsapp-service/test/server.test.ts` berjumlah 36. `signature.test.ts`, `mask-phone.test.ts` dan `whatsapp-connection.test.ts` di folder yang sama masing-masing berjumlah 12, 5 dan 37.
- Jenis: dokumen-usang.
- Uraian: tabel mendokumentasikan 86 deklarasi pada 24 November, termasuk 32 test server, dan menandai hitungan run belum diverifikasi. Pada commit acuan terdapat 90 deklarasi. Hitungan ini berasal dari baca kode.
- Opsi: (a) Tulis cakupan dan path penjaga tanpa jumlah tetap. (b) Catat 90 sebagai jumlah deklarasi pada commit acuan, dengan hasil eksekusi dicatat dari CI saat diperlukan.
- Rekomendasi: (a), karena path dan cakupan lebih stabil daripada jumlah kasus.
- Dampak bila dibiarkan: angka 86 dapat disangka jumlah test yang diharapkan dari CI saat ini.
- Asal & tujuan: P3-16 → `06-testing.md` dan `domains/12-whatsapp-service/tests.md`.
- Status: Menunggu user

### T-C035 — Aturan data periodik belum membedakan jam lokal kalender
- Dokumen lama & bagian: `project_doc/06-code-style.md` §C3 (baris 429–443).
- Bukti kode: `resources/js/components/assistant-calendar/use-now-time.ts:6–20` dan `resources/js/components/assistant-calendar/use-calendar-reload.ts:62–71`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: aturan data periodik mengarahkan pembaca ke `usePolling` dan menjelaskan satu pengecualian untuk reload Inertia kalender. `useNowTime` memakai timer satu menit untuk memperbarui `Date` lokal dan membersihkan timer saat dilepas. Ia tidak mengambil data dari server.
- Opsi: (a) Jelaskan bahwa aturan `usePolling` berlaku untuk pembaruan dari server dan catat jam lokal di UI kalender. (b) Tentukan mekanisme jam lokal terpusat bila muncul kebutuhan pemakaian bersama.
- Rekomendasi: (a), agar pola pengambilan data dan pembaruan waktu lokal dikenali dari perilakunya.
- Dampak bila dibiarkan: pengembang dapat mencoba memakai polling jaringan untuk jam lokal atau membenarkan reload data menggunakan contoh timer jam.
- Asal & tujuan: P3-21 (sebagian) → `05-code-style.md` dan `domains/08-assistant-calendar/ui.md`.
- Status: Menunggu user

## 4. Odontogram

### T-C036 — Hak kelola kondisi gigi menurut role atau izin
- Dokumen lama & bagian: `project_doc/10-decision-log.md` §1 D-215, D-242 butir 4 dan D-244 P4 (baris 247, 274, 276), `project_doc/03-system-design.md` §2.2 dan §4 (baris 960–962, 1593) serta `project_doc/07-security.md` §7 (baris 213).
- Bukti kode: `app/Policies/ToothConditionPolicy.php:10–23`, `app/Http/Controllers/Admin/ToothConditionController.php:22`, `database/seeders/RoleAndPermissionSeeder.php:36` dan `tests/Feature/Admin/ToothConditionManagementTest.php:249–290`.
- Jenis: dokumen-bertentangan.
- Uraian: D-242 menyebut kelola kondisi gigi khusus Superadmin, dan ringkasan sistem mensyaratkan role itu. D-215, kontrak kondisi gigi dan Policy memeriksa `settings.manage`. D-244 P4 mempertahankan izin langsung untuk pemegang non-Admin secara umum. Test saat ini mengharapkan izin langsung pada akun non-Admin berlaku, Admin bawaan dilarang, dan Superadmin tanpa izin juga dilarang. Catatan keamanan lama menyebut Admin dengan izin eksplisit boleh, sedangkan test terkait sekarang menggunakan akun non-Admin.
- Opsi: (a) User menegaskan khusus role Superadmin sesuai D-242, dengan `settings.manage` tetap diwajibkan, lalu sesuaikan Policy, test dan dokumen dalam tiket khusus. (b) User menegaskan aturan izin D-215 dengan cakupan non-Admin D-244 P4, lalu selaraskan dokumen.
- Rekomendasi: (a), karena keputusan user D-242 menyebut kondisi gigi secara khusus dan opsi ini juga mempertahankan pemeriksaan izin. Konfirmasi cakupan P4 sebelum memperbarui test.
- Dampak bila dibiarkan: dokumentasi hak akses dan test penjaga dapat menghasilkan aturan berbeda untuk akun yang mendapat izin langsung.
- Asal & tujuan: P4a-01 → `domains/07-odontogram/spec.md`, `domains/07-odontogram/backend.md`, milik B: `domains/02-access-organization/spec.md` dan `04-security-privacy.md`.
- Status: Menunggu user

### T-C037 — ODONTO-04 masih memerlukan keputusan tentang perbandingan antarkunjungan
- Dokumen lama & bagian: `project_doc/01-prd.md` §6.6A (baris 507), `project_doc/03-system-design.md` §2.2 (baris 284–286), `project_doc/05-backend-schema.md` §4.8.7 (baris 475–482) dan `project_doc/design/04-components.md` §12.5 (baris 581–588).
- Bukti kode: `app/Http/Resources/StaffOdontogramResource.php:29–48`, `app/Support/LatestOdontogram.php:25–41` dan `routes/staff.php:42–44`.
- Jenis: kode-melanggar-dokumen.
- Uraian: PRD meminta riwayat perubahan gigi yang dapat dibandingkan antarkunjungan. Tampilan menyediakan entri kunjungan dan satu kondisi terakhir per pasangan gigi dan permukaan. Dokumen teknis dan desain menyebut perbandingan riwayat penuh sebagai sisa D-180. Entri lama disimpan, tetapi props odontogram tidak menyediakan rangkaian riwayat per gigi.
- Opsi: (a) Buat tiket perbandingan riwayat sesuai kriteria PRD setelah bentuk perilaku disetujui. (b) User menetapkan kriteria cukup dengan tampilan per kunjungan dan kondisi terakhir. (c) Tandai sebagai kebutuhan tertunda dengan keputusan ruang lingkup yang eksplisit.
- Rekomendasi: (a), karena memenuhi kriteria yang masih tertulis. Pakai (c) bila user ingin menjadwalkannya kemudian.
- Dampak bila dibiarkan: tim dapat menutup ODONTO-04 sementara kemampuan membandingkan riwayat per gigi masih belum disepakati.
- Asal & tujuan: P4a-02 → `domains/07-odontogram/spec.md` dan `domains/07-odontogram/backend.md`.
- Status: Menunggu user

### T-C038 — ODONTO-05 belum mendefinisikan kaitan isian gigi dengan tindakan
- Dokumen lama & bagian: `project_doc/01-prd.md` §6.6A (baris 508) dan `project_doc/05-backend-schema.md` §4.8.7 (baris 460–473).
- Bukti kode: `database/migrations/2026_11_12_013014_create_odontogram_entries_table.php:13–19`, `database/migrations/2026_11_12_013010_create_medical_records_table.php:13–17`, `app/Support/OdontogramEntries.php:29–37` dan `tests/Feature/Odontogram/SaveOdontogramTest.php:47–68`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: isian gigi menyimpan catatan dan merujuk kunjungan. Catatan medis menyimpan teks `treatment` untuk kunjungan yang sama. Tidak ada hubungan per entri gigi ke tindakan tertentu. PRD menyebut kaitan tindakan, sedangkan kriteria penerimaannya menyebut penyimpanan bersama kunjungan.
- Opsi: (a) User menegaskan kaitannya melalui kunjungan dan memperjelas kriteria. (b) User menetapkan kaitan per gigi dan menentukan model tindakan sebelum tiket terpisah dibuat. (c) Tunda penetapan bentuk kaitan dan catat kebutuhan terbuka.
- Rekomendasi: (a) jika user mengonfirmasi maksud “tersimpan bersama kunjungan” sudah mencukupi, karena kriteria itu dapat ditelusuri ke model dan test saat ini.
- Dampak bila dibiarkan: tim bisa mengira hubungan per tindakan sudah ada atau menambahkannya tanpa definisi kebutuhan klinik.
- Asal & tujuan: P4a-03 → `domains/07-odontogram/spec.md`, `domains/07-odontogram/data.md` dan milik B: `domains/06-clinical-records/data.md` (referensi `treatment`).
- Status: Menunggu user

### T-C039 — Keunikan label kondisi bergantung pada collation kolom
- Dokumen lama & bagian: `project_doc/05-backend-schema.md` §4.8.6 (baris 447–455) dan `project_doc/03-system-design.md` §2.2 (baris 962).
- Bukti kode: `app/Http/Requests/Admin/StoreToothConditionRequest.php:20`, `app/Http/Requests/Admin/UpdateToothConditionRequest.php:24`, `database/migrations/2026_11_12_013013_create_tooth_conditions_table.php:13–14`, `config/database.php:57,77` dan `tests/Feature/Admin/ToothConditionManagementTest.php:218–229`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: aplikasi menjalankan `Rule::unique` untuk label, dan database menentukan cara membandingkan huruf. Kolom `label` tidak mendeklarasikan collation atau indeks unik sendiri. Konfigurasi MySQL memiliki collation bawaan tanpa membedakan huruf besar/kecil dan dapat diberi pengaturan lain. Mekanisme validasi aplikasi di dokumen benar, tetapi ketergantungannya pada collation kolom belum dinyatakan.
- Opsi: (a) Dokumentasikan collation yang diperlukan dan verifikasi schema lingkungan. (b) Tetapkan collation pada kolom agar aturan tidak bergantung pada default lingkungan, lewat migrasi yang disetujui. (c) Buat perbandingan eksplisit di aplikasi dengan aturan yang disepakati.
- Rekomendasi: (a), karena kontrak dapat dijelaskan sambil menjaga skema saat ini. Pertimbangkan (b) jika lingkungan harus mendukung collation yang berbeda.
- Dampak bila dibiarkan: skema baru dengan collation peka huruf dapat menerima pasangan label yang ditolak pada skema bawaan.
- Asal & tujuan: P4a-04 → `domains/07-odontogram/data.md` dan `domains/07-odontogram/backend.md`.
- Status: Menunggu user

### T-C040 — Aksi hapus foreign key dan entitas kondisi gigi belum dicatat lengkap
- Dokumen lama & bagian: `project_doc/05-backend-schema.md` §4.8.7 (baris 460–475) dan `project_doc/04-erd.md` diagram klinis (baris 204–211, 234–241).
- Bukti kode: `database/migrations/2026_11_12_013014_create_odontogram_entries_table.php:11–24`, `database/migrations/2026_11_12_013013_create_tooth_conditions_table.php:11–20` dan `tests/Feature/Database/OdontogramEntriesSchemaTest.php:33–38`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: empat FK odontogram memakai `restrictOnDelete` di migrasi dan rincian tabel lama tidak menyebut aksi hapusnya. Diagram lama merujuk `TOOTH_CONDITIONS` tanpa blok entitas dan meringkas kolom pada `ODONTOGRAM_ENTRIES`.
- Opsi: (a) Catat kolom dan aksi FK lengkap di data domain, dengan ERD lintas domain mengikuti format U-B2. (b) Tautkan migrasi sebagai satu-satunya rincian kolom dan aksi hapus.
- Rekomendasi: (a), karena tiap FK penting untuk menjaga baris klinis dan U-B2 sudah menetapkan lokasi definisi lengkap.
- Dampak bila dibiarkan: migrasi berikutnya dapat menyalin FK dengan aksi hapus yang berbeda.
- Asal & tujuan: P4a-08 → `domains/07-odontogram/data.md` dan milik B: `03-data-model.md`.
- Status: Menunggu user

### T-C041 — Simpan jenis gigi yang sama tetap mencatat audit
- Dokumen lama & bagian: `project_doc/03-system-design.md` §2.2 (baris 288–297) dan `project_doc/05-backend-schema.md` §4.8.7a–§4.8.7b (baris 507–524).
- Bukti kode: `app/Actions/Periodontal/SetPatientDentition.php:29–35` dan `app/Actions/Periodontal/SavePeriodontalTooth.php:28–30`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: Action jenis gigi menjalankan simpan preferensi dan menulis audit walaupun nilai lama dan baru sama. Simpan periodontal punya pemeriksaan kesamaan sebelum tulis dan audit. Dokumen dentition mencatat adanya audit, tanpa menjelaskan simpan ulang nilai yang sama atau efeknya pada `set_by_user_id`.
- Opsi: (a) Tegaskan bahwa setiap simpan preferensi diaudit dan pihak penyetel terakhir dicatat. (b) Lewati simpan dan audit jika keadaan bisnis identik. Tentukan lebih dulu arti perubahan aktor dan pembuatan preferensi kosong pertama kali.
- Rekomendasi: (a) sampai user menetapkan bahwa audit hanya bermakna saat nilai jenis gigi berubah, karena aksi saat ini juga merekam aktor penyetel.
- Dampak bila dibiarkan: pembaca audit dapat menafsirkan tiap peristiwa sebagai perubahan jenis gigi.
- Asal & tujuan: P4a-07 → `domains/07-odontogram/backend.md` dan `domains/07-odontogram/data.md`.
- Status: Menunggu user

### T-C042 — Bayangan dan jarak grafik odonto belum memakai utilitas desain yang tercatat
- Dokumen lama & bagian: `project_doc/06-code-style.md` §C6 (baris 458–462), `project_doc/design/02-design-tokens.md` §8 dan §13 (baris 242–259, 330–336).
- Bukti kode: `resources/js/components/odontogram/arch-flags.tsx:55`, `resources/js/components/odontogram/arch-tooth.tsx:167` dan `resources/js/components/odontogram/tooth-inspector-style.ts:5–6`.
- Jenis: kode-melanggar-dokumen.
- Uraian: `arch-flags` menyusun bayangan inset sendiri dengan 1px. Jarak `arch-tooth` memakai kelas arbitrer yang menghitung jarak dari dua token yang sudah ada. Ambang 17,5rem inspector sudah berstatus terbuka pada §13 dan tetap menjadi keputusan tersendiri.
- Opsi: (a) Pakai ring atau outline token untuk batas inset dan pindahkan rumus jarak ke utilitas odontogram bernama. (b) Ajukan token bayangan khusus bila bentuk batas saat ini perlu dipertahankan. (c) Biarkan sampai aturan ambang inspector diputuskan.
- Rekomendasi: (a), karena batas inset dan penamaan jarak dapat dirapikan tanpa ikut memilih ambang inspector.
- Dampak bila dibiarkan: pola bayangan mentah dapat disalin dan rumus jarak dapat dibuat ulang di komponen lain.
- Asal & tujuan: P1-04 + P4a-05 (sebagian) → `domains/07-odontogram/ui.md`, `design/02-design-tokens.md` dan `05-code-style.md`.
- Status: Menunggu user

### T-C043 — Variabel CSS animasi garis dan skala cadangan belum dicatat
- Dokumen lama & bagian: `project_doc/design/02-design-tokens.md` §13 (baris 318–336).
- Bukti kode: `resources/css/odontogram.css:74–76,111–115,730–740,1391–1399`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: `--odo-mm` memiliki cadangan 5px di `.odo-arch-inner`. `--odo-line-delay` diatur 480ms pada garis tulang, 420ms pada garis gusi detail dan 600ms pada garis tulang/pita detail. `--odo-line-dash` adalah hasil hitung dari skala garis. §13 belum mencatat nilai cadangan dan cakupan lokal variabel tersebut, serta menggambarkan semua nilai berada di `:root`.
- Opsi: (a) Catat nilai cadangan, konteks jeda dan rumus turunan sesuai CSS saat ini. (b) Ajukan token durasi bersama jika peninjauan visual menunjukkan ketiga jeda dapat disatukan.
- Rekomendasi: (a), karena pembaca perlu tahu konteks setiap nilai sebelum menyatukan animasi.
- Dampak bila dibiarkan: perubahan durasi atau skala dapat melewatkan pemakaian yang ditetapkan pada selector lokal.
- Asal & tujuan: P4a-09 → `design/02-design-tokens.md` dan `domains/07-odontogram/ui.md`.
- Status: Menunggu user
