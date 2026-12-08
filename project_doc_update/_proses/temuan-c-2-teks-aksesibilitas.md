# Temuan C — 2. Teks & aksesibilitas

| Kunci | Isi |
|---|---|
| Tujuan | Daftar temuan selisih kode vs dokumen untuk teks UI, istilah baku, dan aksesibilitas, untuk diputuskan user |
| Sumber kebenaran | `resources/js/`, `lang/id/`, `resources/views/app.blade.php` (path per temuan) |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [Indeks temuan C](temuan-c.md) |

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
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (c): tetap WCAG 2.1 AA; empat kriteria WCAG 2.2 (2.4.11, 2.5.7, 2.5.8, 3.3.8) menjadi usulan di 09-open-items; D-467)

### T-C009 — Ambang tata letak menu bagian pasien berbeda di glosarium
- Dokumen lama & bagian: `project_doc/11-glossary.md` §11 (baris 407–414), `project_doc/design/03-layout-navigation.md` §7a (baris 304–308) dan `project_doc/design/04-components.md` §3.1 (baris 90–94).
- Bukti kode: `resources/js/components/patients/patient-tabs.tsx:78,92–96,114`.
- Jenis: dokumen-bertentangan.
- Uraian: glosarium menyebut pita gulir di bawah 1024px. Desain dan kode memakai pita gulir sampai 1279px dan daftar tegak mulai 1280px (`xl`), sesuai D-343.
- Opsi: (a) Tulis ambang 1280px di rujukan komponen dan tautkan dari uraian layar. (b) Ajukan perubahan breakpoint, beserta cek ulang ruang tabel setelah panel profil berdampingan.
- Rekomendasi: (a), mengikuti breakpoint yang disetujui untuk panel dan tabel.
- Dampak bila dibiarkan: implementasi baru dapat membuat tabel terlalu sempit pada rentang 1024–1279px.
- Asal & tujuan: P2-13 → `design/03-layout-navigation.md` (pola menu panel).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): 1280 px ditulis di rujukan komponen dan ditautkan dari uraian layar; D-468)

### T-C010 — Walk-in mempunyai dua tombol Cari dengan konteks berbeda
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2 (baris 39) dan `project_doc/design/06-screens.md` §5 (baris 79).
- Bukti kode: `resources/js/components/booking/walk-in-patient-field.tsx:245–253,325–333,578–586`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: pencarian pasien dan pemilih akun keluarga sama-sama memakai tombol bertuliskan “Cari”. Pemilih akun memberi tombol nama aksesibel “Cari akun”. Tabel kata baku hanya menyebut tombol pada pencarian pasien.
- Opsi: (a) Catat kedua konteks tombol walk-in sesuai kode. (b) Ajukan perubahan label tampak tombol akun menjadi “Cari akun” dan dokumentasikan keputusan.
- Rekomendasi: (a), agar aturan cari otomatis di Data Table dan pencarian manual walk-in dapat diterapkan pada tempatnya masing-masing.
- Dampak bila dibiarkan: tombol pemilih akun dapat dihapus ketika mengikuti pernyataan “satu-satunya tombol” secara literal.
- Asal & tujuan: P2-03 → `design/05-ux-writing.md` dan milik B: `domains/04-booking/ui.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) kedua tombol "Cari" di form walk-in dicatat sesuai kode, aturan cari otomatis tabel dan cari manual walk-in berlaku di tempat masing-masing; tanpa pekerjaan kode; D-437)

### T-C011 — Format bulan kalender kit masih dikerjakan di komponen
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §3 (baris 259–275) dan `project_doc/06-code-style.md` §C6 (baris 465).
- Bukti kode: `resources/js/components/ui/calendar.tsx:35–39,194`, `resources/js/lib/format-date.ts:67–76`, `resources/js/components/appointments/queue-today.ts:17–24` dan `resources/js/components/sessions/session-options.ts:103–116`.
- Jenis: kode-melanggar-dokumen.
- Uraian: format bulan pendek untuk pilihan bulan di komponen kalender dibuat dengan `toLocaleString` langsung. Komponen juga membentuk atribut internal `data-day`, dan kode antrean serta sesi menghitung kunci tanggal internal. Pemisah ribuan pada laporan dan skala odontogram adalah format angka tersendiri (`resources/js/pages/staff/reports/index.tsx:211`, `resources/js/components/reports/report-table.tsx:92`, `resources/js/components/odontogram/line-guide-items.ts:22`).
- Opsi: (a) Pusatkan format bulan tampak di `format-date.ts` dan jelaskan cakupan aturan format tanggal UI. (b) Pusatkan juga pembentukan kunci internal setelah konsumen tiap format diperiksa.
- Rekomendasi: (a), karena menyelesaikan selisih format yang dibaca pengguna dan memperjelas lingkup aturan.
- Dampak bila dibiarkan: format bulan dapat berbeda saat pola bahasa tanggal berubah.
- Asal & tujuan: P2-11 → `design/05-ux-writing.md` dan `05-code-style.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): format bulan pendek dipindah ke format-date.ts di pekerjaan kode terpisah, tampilan tetap; cakupan aturan format tanggal dijelaskan; D-468)

### T-C012 — Prinsip brand masih menyebut latar mint dan ukuran huruf umum
- Dokumen lama & bagian: `SOUL.md` §B1 (baris 54–57), `DESIGN.md` aturan 2 dan 6 (baris 18, 22) dan `project_doc/design/02-design-tokens.md` §2 dan §6.2 (baris 32, 118–123).
- Bukti kode: `resources/css/app.css:210–217,290–295` dan `resources/js/components/ui/input.tsx:11`.
- Jenis: dokumen-bertentangan.
- Uraian: SOUL menggambarkan latar mint lembut dan huruf 16px secara umum. Tema D-252 memakai gradasi sage ke krem dan menghapus token mint. Skala desain menetapkan 16px untuk teks isi, serta ukuran khusus untuk kontrol dan tabel. Contohnya input 16px di ponsel dan 14px mulai `md`.
- Opsi: (a) Tulis prinsip keterbacaan dan rujuk token tema serta skala huruf untuk detail. (b) Ajukan perubahan tema dan skala ke aturan lama melalui keputusan desain.
- Rekomendasi: (a), agar SOUL menyampaikan tujuan keterbacaan dan nilai desain punya satu sumber.
- Dampak bila dibiarkan: pekerjaan baru dapat mengembalikan warna yang sudah diganti atau memperlakukan 16px sebagai ukuran wajib semua teks.
- Asal & tujuan: P2-10 → `design/01-principles-brand.md` dan `_root/SOUL.md` (milik A).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): tulis tujuan keterbacaan dan rujuk token tema serta skala huruf; D-468)

### T-C013 — Istilah kode verifikasi di layar pasien belum baku
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §1 dan §4 (baris 19, 326) dan `SOUL.md` §B1 (baris 57).
- Bukti kode: `resources/js/pages/auth/verify-otp.tsx:125`, `resources/js/pages/auth/verify-otp.test.tsx:85` dan `resources/js/components/admin/whatsapp-status-card.tsx:257–261`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: panduan memakai “Kode verifikasi” sebagai contoh bahasa sehari-hari. Layar pasien memakai “Kode OTP” dan test mencari label itu. Istilah “pengiriman OTP” juga dipakai untuk statistik admin sebagaimana tertulis di §4.
- Opsi: (a) Tetapkan “Kode verifikasi” untuk pasien dan ubah layar serta test dalam tiket terpisah, dengan “OTP” untuk statistik admin. (b) Bakukan “Kode OTP” untuk pasien dan perbarui panduan. (c) Pertahankan istilah per layar dan catat konteksnya.
- Rekomendasi: (a), karena nama pasien-facing yang berbahasa sehari-hari lebih mudah dipahami dan istilah statistik tetap dapat digunakan.
- Dampak bila dibiarkan: panduan bahasa dan label yang diajarkan test memberi contoh berbeda untuk isian yang sama.
- Asal & tujuan: P2-08 → `design/05-ux-writing.md` dan milik B: `domains/01-auth-account/ui.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (b) "Kode OTP" dibakukan untuk pasien, panduan bahasa diubah, layar dan test tetap; catatan user: "Selalu gunakan Kode OTP (kuncinya ada di kata OTP) karena itu sudah menjadi bahasa yang dipahami oleh user"; D-431)

### T-C014 — Pesan galat kalender lama masih tercantum bersama teks aktif
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2d (baris 194–196, 223–230).
- Bukti kode: `resources/js/components/live/freshness-indicator.tsx:120–125` dan `resources/js/pages/staff/assistant-dashboard.tsx:110–155`.
- Jenis: dokumen-usang.
- Uraian: tabel teks lama masih memuat “Gagal memuat kalender. Periksa koneksi internet.” dan bagian D-319 menyatakan penggantinya. Indikator sebaris aktif memakai “Data belum dapat dimuat” saat belum ada data dan “Belum diperbarui sejak …” untuk data basi.
- Opsi: (a) Tulis teks sebaris D-319 sebagai keadaan saat ini. (b) Pertahankan catatan teks lama di riwayat sebagai rujukan penelusuran.
- Rekomendasi: (a), karena pembaca membutuhkan teks yang tampil saat ini dan riwayat keputusan sudah tersedia di Git.
- Dampak bila dibiarkan: perbaikan kalender berikutnya dapat menyalin pesan yang sudah diganti.
- Asal & tujuan: P2-04 → `domains/08-assistant-calendar/ui.md` dan `design/04-components/05-overlays-feedback.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) bersama T-C049: teks galat sebaris yang tampil sekarang ditulis, teks lama "Gagal memuat kalender. Periksa koneksi internet." dan "Muat ulang" dihapus; D-458)

### T-C015 — Nama aksesibel strip tanggal booking belum memiliki aturan sendiri
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2 dan §2b (baris 44, 125–135), `project_doc/10-decision-log.md` §1 D-292 (baris 324).
- Bukti kode: `resources/js/components/booking/date-strip.tsx:161–169`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: “Pilih tanggal” dicantumkan sebagai teks yang dihindari pada pemilih tanggal D-292 untuk filter daftar. Booking memakai frasa yang sama sebagai nama aksesibel grup radio tanggal. Tabel teks belum menjelaskan beda cakupan kedua kontrol.
- Opsi: (a) Jelaskan cakupan filter daftar dan dokumentasikan nama grup strip di alur booking. (b) Bakukan satu penamaan, misalnya “Tanggal pendaftaran”, dengan keputusan teks dan test di tiket terpisah.
- Rekomendasi: (a), karena keputusan D-292 mengatur filter daftar dan strip booking adalah grup pilihan sesi.
- Dampak bila dibiarkan: peninjau dapat menerapkan aturan tombol filter pada nama aksesibel grup radio.
- Asal & tujuan: P2-06 → `design/05-ux-writing.md` dan milik B: `domains/04-booking/ui.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) larangan "Pilih tanggal" hanya untuk tombol filter tanggal di halaman daftar, label tersembunyi deretan tanggal pendaftaran dicatat di bagian pendaftaran (milik B: domains/04-booking/ui.md); tanpa pekerjaan kode; D-438)

### T-C016 — Teks tombol probing belum dicatat bersama kontrol odontogram
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2 dan §2d (baris 47, 210) dan `project_doc/design/04-components.md` §12.3–§12.4 (baris 566–580).
- Bukti kode: `resources/js/components/odontogram/probing-footer.tsx:31–55`, `resources/js/components/odontogram/tooth-recorded-summary.tsx:104–120` dan `resources/js/components/odontogram/tooth-inspector-levels.tsx:117–120`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: “Ubah” dan “Hapus entri” sudah ditulis sebagai aksi draf di §12.3. Footer probing berganti antara “Sebelumnya” dan “Gigi {n}”, tetapi §12.4 belum mencatat pergantian label itu.
- Opsi: (a) Dokumentasikan label dan konteks probing di UI domain. (b) Ajukan label tujuan yang lebih jelas dan uji nama aksesibelnya di tiket terpisah.
- Rekomendasi: (a), agar label aksi khusus odontogram tetap dekat dengan aturan komponennya.
- Dampak bila dibiarkan: aturan teks paginasi D-304 dapat diterapkan pada aksi antar gigi yang berbeda fungsi.
- Asal & tujuan: P2-05 (sebagian) → `domains/07-odontogram/ui.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) label tombol panel probing dan konteksnya dicatat di dokumen odontogram; D-448)

### T-C017 — Label Unduh untuk berkas belum tercakup di daftar kata baku
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §2 (baris 48).
- Bukti kode: `resources/js/components/medical-files/medical-file-list.tsx:76–86` dan `resources/js/components/medical-files/patient-medical-file-table.tsx:69–78`.
- Jenis: dokumen-tidak-lengkap.
- Uraian: tabel bahasa membakukan “Ekspor” untuk laporan dan menghindari “Download”. Tautan unduh berkas yang sudah ada berlabel “Unduh” dengan nama aksesibel “Unduh {nama berkas}”. Pasangan ini belum tercatat sebagai pola kata baku.
- Opsi: (a) Catat “Unduh” untuk berkas yang sudah ada dan “Ekspor” untuk hasil yang dibangkitkan. (b) Dokumentasikan “Unduh” hanya di layar lampiran.
- Rekomendasi: (a), karena kedua tindakan menghasilkan pengalaman yang berbeda dan label yang ada sudah menjelaskannya.
- Dampak bila dibiarkan: layar baru dapat memakai “Ekspor” untuk unduhan lampiran biasa.
- Asal & tujuan: P2-12 → `design/05-ux-writing.md` dan milik B: `domains/06-clinical-records/ui.md`.
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): Unduh untuk berkas yang sudah ada, Ekspor untuk hasil yang dibuat sistem; D-468)

### T-C018 — Judul awal punya cadangan nama berbeda
- Dokumen lama & bagian: `project_doc/design/07-ux-writing-accessibility.md` §5 (baris 372–373) dan `project_doc/02-trd.md` §5 (baris 330).
- Bukti kode: `resources/views/app.blade.php:24`, `config/app.php:16` dan `resources/js/app.tsx:7–11`.
- Jenis: kode-melanggar-dokumen.
- Uraian: judul awal Blade memiliki cadangan “Laravel” jika kunci konfigurasi nama absen. Konfigurasi normal sudah menyediakan nilai bawaan APP_NAME dan judul Inertia mengikuti prop nama. Cadangan kedua berseberangan dengan aturan satu sumber nama.
- Opsi: (a) Hapus cadangan Blade yang berulang dan gunakan `config('app.name')`. (b) Gunakan satu pembantu konfigurasi untuk semua konsumen judul.
- Rekomendasi: (a), karena konfigurasi sudah memegang nilai bawaan.
- Dampak bila dibiarkan: judul awal dapat memakai nama framework jika kunci konfigurasi absen.
- Asal & tujuan: P2-15 → `design/05-ux-writing.md`.
- Status: Terjawab (6 Des 2026, jawaban user: (a) hapus cadangan "Laravel" yang ganda di pekerjaan kode terpisah; judul tab mengikuti APP_NAME, catatan lama DL-57 di dokumen testing dikoreksi dan kelemahan test judul tab dicatat; D-433)

### T-C019 — Metadata glosarium masih mengarah ke PRD v1.5
- Dokumen lama & bagian: `project_doc/11-glossary.md` metadata (baris 3–6), `project_doc/01-prd.md` metadata (baris 3–6) dan `project_doc/README.md` §Urutan baca (baris 9).
- Bukti kode: selisih metadata antardokumen. PRD pada commit acuan berlabel v1.6.
- Jenis: dokumen-usang.
- Uraian: glosarium masih menampilkan v1.5 sebagai versi sumber. Istilah yang diperiksa di temuan ini tidak menunjukkan perubahan makna karena kenaikan versi.
- Opsi: (a) Saat glosarium dilebur, tautkan sumber sesuai topik dan gunakan metadata commit acuan. (b) Pertahankan v1.5 sebagai catatan riwayat.
- Rekomendasi: (a), karena dokumen baru menggantikan glosarium terpusat dan versi lama dapat dirujuk lewat Git.
- Dampak bila dibiarkan: pembaca dapat mengira v1.5 masih PRD aktif.
- Asal & tujuan: P2-14 → `05-code-style.md` dan indeks istilah `README.md` (milik A).
- Status: Terjawab (6 Des 2026, jawaban user: pilihan (a): saat dilebur, sumber ditautkan per topik dengan titik acuan terbaru; D-468)
