# Design 01 — Prinsip desain, merek dan acuan visual

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: apa tujuan dan prinsip tampilan aplikasi, apa yang diambil dan dibuang dari dua gambar acuan, dan bagaimana merek klinik dan warna aksen dipakai. |
| Sumber kebenaran | `resources/css/app.css` (tema), `resources/js/components/app-logo.tsx`, `resources/js/components/app-top-bar.tsx`, `resources/js/layouts/public-layout.tsx`; penjaga `resources/js/lib/design-tokens.test.tsx`, `tests/Browser/DesignTokenTest.php`. Dua gambar acuan: `reference/main_dashboard_ui_reference.png` dan `reference/book_appointment_ui_reference.mp4` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [README.md](README.md) · [02-design-tokens.md](02-design-tokens.md) (semua nilai) · [03-layout-navigation.md](03-layout-navigation.md) · [04-components/README.md](04-components/README.md) · [05-ux-writing.md](05-ux-writing.md) · [06-accessibility.md](06-accessibility.md) · [../_root/DESIGN.md](../_root/DESIGN.md) · [../_root/SOUL.md](../_root/SOUL.md) · [../domains/04-booking/ui.md](../domains/04-booking/ui.md) |

Berkas ini menyatakan **tujuan**, bukan angka. Warna, ukuran huruf, radius dan bayangan hanya ada di [02-design-tokens.md](02-design-tokens.md); berkas ini menautkan ke sana. Karakter produk secara umum (sifat tenang, ramah dan seterusnya) ditulis di [../_root/SOUL.md](../_root/SOUL.md); bagian "Sifat produk pada tampilan" di bawah hanya menurunkannya menjadi akibat pada layar dan menautkan token.

## Acuan desain

- **Patokan kerangka dan tampilan:** `reference/main_dashboard_ui_reference.png`. Isinya: kerangka dengan sidebar, top bar, lembar konten putih bersudut lebar, header halaman, tab pil gelap, kartu info, kartu angka dan daftar baris.
- **Patokan alur pendaftaran:** `reference/book_appointment_ui_reference.mp4`. Isinya: dua panel, strip tanggal, masalah ditampilkan di tempat dengan jalan keluar, dan konfirmasi di sheet samping.
- Acuan menunjukkan **gaya dan pola**, bukan isi. Teks, data, nama produk, logo dan fitur di acuan tidak disalin. Fitur yang tidak ada di PRD dibuang.
- Bila acuan bertentangan dengan keterbacaan, **keterbacaan menang**. Tema yang berlaku adalah hasil eksperimen tampilan yang disetujui user; nilainya ada di `resources/css/app.css` dan dicatat di [02-design-tokens.md](02-design-tokens.md). Bila acuan dan tema itu berbeda, tema yang berlaku.
- Hanya dua berkas acuan di atas yang sudah dianalisis. Berkas lain di folder `reference/` tidak dibaca tanpa izin user.
- Kaidah umum layar aplikasi (bukan sumber nilai) berasal dari skill tasteskill, bagian layar aplikasi; label `[TASTE]` di dokumen desain merujuk ke sana.

## Prinsip desain

Daftar aturan emas ringkas ada di [../_root/DESIGN.md](../_root/DESIGN.md) dan tidak diulang di sini. Tabel ini hanya memberi **tujuan** tiap prinsip dan menautkan ke berkas pemilik aturan dan nilainya.

| No | Prinsip | Tujuan | Aturan dan nilai |
|---|---|---|---|
| 1 | Keterbacaan menang atas acuan | Pengguna termasuk lansia dan orang yang sedang cemas; layar harus terbaca dan tidak membingungkan | [06-accessibility.md](06-accessibility.md); skala huruf di [02-design-tokens.md](02-design-tokens.md) §6 |
| 2 | Hanya mode terang | Satu tampilan yang dijaga; tanpa varian gelap | [02-design-tokens.md](02-design-tokens.md) §1 |
| 3 | Latar gradien, lembar dan kartu putih | Permukaan tenang dan jelas, tanpa hiasan yang tidak punya arti | [02-design-tokens.md](02-design-tokens.md) §2, §8 |
| 4 | `--primary` untuk aksi, pink hanya aksen | Warna aksi selalu berarti aksi; aksen tidak mengurangi keterbacaan | [02-design-tokens.md](02-design-tokens.md) §2 (pasangan warna dan kontras); [06-accessibility.md](06-accessibility.md) §Kontras |
| 5 | Satu tombol utama per layar atau panel | Pengguna tahu langkah berikutnya | [04-components/01-buttons-forms.md](04-components/01-buttons-forms.md) |
| 6 | Status = teks + warna | Informasi tetap sampai tanpa persepsi warna | [06-accessibility.md](06-accessibility.md) §Kontras dan penanda status; [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md); [05-ux-writing.md](05-ux-writing.md) §Label status |
| 7 | Satu keluarga huruf, angka sejajar | Terbaca untuk segala usia; kolom angka rapi | [02-design-tokens.md](02-design-tokens.md) §6 |
| 8 | Bayangan hanya dari token | Kedalaman konsisten | [02-design-tokens.md](02-design-tokens.md) §8 |
| 9 | Masalah ditampilkan di tempatnya beserta jalan keluar | Pengguna tidak perlu menebak cara memperbaiki | [04-components/05-overlays-feedback.md](04-components/05-overlays-feedback.md) |
| 10 | Data ter-poll jujur | Angka kuota dan antrean dapat dipercaya | [../02-architecture.md](../02-architecture.md) §Polling; [04-components/README.md](04-components/README.md) (indikator kesegaran) |
| 11 | Ponsel adalah komposisi sendiri | Pasien umumnya memakai ponsel | [03-layout-navigation.md](03-layout-navigation.md) §3, §6; [06-accessibility.md](06-accessibility.md) §Target sentuh |
| 12 | Komponen memakai token dan komponen kit | Satu sumber nilai; tidak ada nilai yang berbeda diam-diam | [02-design-tokens.md](02-design-tokens.md); [../05-code-style.md](../05-code-style.md) |

Mode terang, warna aksi dan status adalah bagian dari prinsip 2 sampai 6; aturan pemilik per topik dan cara menangani dokumen yang bertentangan ada di [README.md](README.md) §Aturan desain.

## Sifat produk pada tampilan

Karakter produk (tenang, ramah, terpercaya, jelas untuk segala usia, efisien untuk petugas) didefinisikan di [../_root/SOUL.md](../_root/SOUL.md) dan uraiannya tidak diulang di sini. Tabel ini hanya menunjuk prinsip dan berkas yang menerapkannya pada tampilan.

| Sifat | Prinsip dan berkas penerap |
|---|---|
| Tenang | Prinsip 3, 5; [02-design-tokens.md](02-design-tokens.md) §2, §8 |
| Ramah | [05-ux-writing.md](05-ux-writing.md); [02-design-tokens.md](02-design-tokens.md) §2 (aksen pink) |
| Terpercaya | Prinsip 6, 10; [../04-security-privacy.md](../04-security-privacy.md) §Privasi |
| Jelas untuk segala usia | Prinsip 1, 7, 11; [02-design-tokens.md](02-design-tokens.md) §6, [02-design-tokens-ukuran.md](02-design-tokens-ukuran.md) §7.2; [06-accessibility.md](06-accessibility.md) |
| Efisien untuk petugas | [03-layout-navigation.md](03-layout-navigation.md) §5; [04-components/03-tables-lists.md](04-components/03-tables-lists.md) |

Keterbacaan untuk segala usia ditulis sebagai tujuan, bukan satu ukuran huruf untuk semua teks: ukuran mengikuti skala di [02-design-tokens.md](02-design-tokens.md) §6, dan kontrol serta tabel punya ukuran sendiri ([02-design-tokens-ukuran.md](02-design-tokens-ukuran.md) §7.2).

## Prinsip dan adopsi referensi

Isi tabel adalah **batas acuan**: apa yang dipakai, disesuaikan, atau dibuang. Aturan rinci dan nilainya ada di berkas pemilik.

### Dari gambar kerangka dan dashboard

| Pola di acuan | Keputusan | Dipakai di aplikasi sebagai | Pemilik |
|---|---|---|---|
| Nama produk dengan logo di kiri atas | Adaptasi | Nama klinik berupa teks saja (dari konfigurasi `APP_NAME`), tanpa logo gambar atau kotak ikon | [03-layout-navigation.md](03-layout-navigation.md) §2.2; §Merek di bawah |
| Rail navigasi hanya ikon | Adaptasi | Sidebar ikon dan tulisan yang dapat diciutkan jadi ikon; halaman petugas banyak sehingga ikon saja sulit dihafal | [03-layout-navigation-sidebar.md](03-layout-navigation-sidebar.md) §2.1 |
| Tombol ikon bulat dan pil pengguna di kanan atas | Adaptasi | Lonceng notifikasi bertitik dan pil pengguna; tombol "pesan" dibuang karena tidak ada fitur chat | [03-layout-navigation.md](03-layout-navigation.md) §2.2; [../domains/09-notifications/ui.md](../domains/09-notifications/ui.md) §3 |
| Latar gradasi sangat lembut | Adaptasi | Gradien latar aplikasi lewat token | [02-design-tokens.md](02-design-tokens.md) §8 |
| Satu lembar putih besar bersudut lebar | Adopsi | Lembar konten (`--card`, radius lembar, bayangan lembut); di ponsel berjarak dari tepi layar | [03-layout-navigation.md](03-layout-navigation.md) §2.3; [02-design-tokens-ukuran.md](02-design-tokens-ukuran.md) §7.3 |
| Breadcrumb abu kecil | Adopsi | Breadcrumb di halaman detail (kedalaman dua atau lebih) | [03-layout-navigation.md](03-layout-navigation.md) §5 |
| Header objek: kotak ikon netral, judul, badge abu, baris meta | Adopsi | Header pasien (No. RM sebagai badge), sesi dan pendaftaran | [03-layout-navigation.md](03-layout-navigation.md) §5; [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md) |
| Angka penting dan satu tombol utama berwarna di kanan header | Adaptasi | Angka penting (mis. sisa kuota, nomor antrean) dan satu tombol utama berwarna aksi (`--primary-gradient`) | [03-layout-navigation.md](03-layout-navigation.md) §5; [04-components/01-buttons-forms.md](04-components/01-buttons-forms.md) |
| Tab pil gelap berikon | Adopsi | Tab pil untuk halaman bertab | [03-layout-navigation-tab.md](03-layout-navigation-tab.md) §7 |
| Judul seksi semibold tanpa garis bawah | Adopsi | Judul seksi dan judul kartu | [02-design-tokens.md](02-design-tokens.md) §6.2 |
| Kartu info dua kolom | Adopsi | Kartu info (ringkasan identitas pasien, info sesi, info cabang) | [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md) |
| Kartu angka tiga kolom | Adopsi | Kartu angka dashboard petugas dan laporan: label dalam cip putih, angka besar tebal, tanpa chip warna-warni | [04-components/02-cards-alerts-badges.md](04-components/02-cards-alerts-badges.md); gaya angka KPI `[TERBUKA]` [OQ-126](../09-open-items.md#oq-126) |
| Daftar dokumen berbaris dengan kotak ikon netral | Adopsi | Daftar baris (lampiran, tindak lanjut, notifikasi, riwayat kunjungan) | [04-components/03-tables-lists.md](04-components/03-tables-lists.md) |
| Border sangat lembut, hampir tanpa bayangan, satu font sans | Adopsi | Border lembut, `Card` tanpa bayangan, lembar konten berbayang lembut, satu keluarga huruf | [02-design-tokens.md](02-design-tokens.md) §6, §8 |

### Dari video alur pendaftaran

Pola alur diterapkan ke domain Poli Gigi untuk **pasien (online) dan petugas (walk-in)**; versi pasien tidak menampilkan identitas pasien lain. Susunan layar, teks dan keadaan ada di [../domains/04-booking/ui.md](../domains/04-booking/ui.md) §2, §3, §4, §5; aturan bisnis dan status di [../domains/04-booking/spec.md](../domains/04-booking/spec.md) §4, §5; privasi di [../04-security-privacy.md](../04-security-privacy.md) §Privasi.

| Pola di acuan | Keputusan | Dipakai di aplikasi sebagai |
|---|---|---|
| Satu halaman dua panel (kiri memilih waktu, kanan detail dan konfirmasi) | Adopsi | Satu halaman dua panel di desktop; tidak ada wizard berpindah halaman |
| Linimasa slot per jam | Adaptasi | Daftar kartu sesi per hari (jam sesi, cabang, sisa kuota, status Penuh atau Ditutup), karena booking berbasis sesi dan kuota (`BOOK-01`). Kalender per jam hanya untuk dashboard asisten: [../domains/08-assistant-calendar/ui.md](../domains/08-assistant-calendar/ui.md) |
| Strip tanggal dengan titik ketersediaan | Adopsi, titik diganti tulisan sisa kuota ("8 sisa", "Penuh", "Tidak ada sesi") | Strip tanggal; hari tanpa sesi tidak dapat dipilih |
| Chip dokter dengan ringkasan ketersediaan | Adopsi | Chip dokter: nama, cabang dan sisa kuota pada tanggal terpilih. Chip "dokter mana saja" dibuang (tidak diminta PRD) |
| Masalah ditampilkan di tempat dan disertai jalan keluar | Adopsi (prinsip 9) | Kuota penuh, pasien sudah terdaftar di sesi, sesi ditutup atau selesai, di luar rentang pendaftaran: alert di panel kanan dan kartu sesi terkait bertepi merah; sesi alternatif sebagai tombol yang langsung memilih sesi (`BOOK-18`) |
| Tombol utama nonaktif selama ada masalah, dengan alasan yang terlihat | Adopsi | Tombol "Daftar" nonaktif dengan alasan terlihat di alert |
| Checklist "sebelum mendaftar" | Adaptasi | "Sebelum mendaftar": nama pasien yang didaftarkan, aturan pembatalan, dan bahwa pendaftaran online perlu persetujuan petugas |
| Konfirmasi sukses di sheet samping dengan dua aksi | Adopsi | Sheet konfirmasi dengan "Daftar lagi" dan "Selesai"; isi berbeda untuk pasien dan petugas |
| Item yang baru dibuat disorot di daftar | Adopsi | Item yang baru dibuat disorot di daftar; pasien tidak melihat daftar orang lain |

Fitur di acuan yang **dibuang** (tidak ada di PRD atau melanggar privasi): daftar tunggu, jenis kunjungan, durasi, ruangan, tombol "Ask AI", avatar foto (diganti inisial dalam lingkaran), panel "Sent to …" di sheet konfirmasi, dan daftar jadwal dokter yang berisi nama pasien lain (portal pasien tidak menampilkan identitas pasien lain).

## Merek dan porsi aksen

- **Merek** berupa teks nama klinik saja, dari konfigurasi `APP_NAME` lewat shared prop `name`, tanpa kotak atau ikon logo di kerangka mana pun (aplikasi, publik, auth). Pink tidak dipakai untuk merek. Letak merek: [03-layout-navigation.md](03-layout-navigation.md) §Kerangka auth, §Kerangka publik, §2.2; area sentuh tautan merek: [06-accessibility.md](06-accessibility.md) §Keterbacaan, reflow, dan target sentuh.
- **Warna merek:** aksi utama `--primary`, aksen kecil `--brand-pink`. Nilai, pasangan teks-latar dan kontras: [02-design-tokens.md](02-design-tokens.md) §2 dan §3. Hover dan ditekan tombol utama: [04-components/01-buttons-forms.md](04-components/01-buttons-forms.md).
- **Porsi aksen:** latar aplikasi mendominasi, putih (lembar dan kartu) kedua, aksi dan aksen paling sedikit. Layar yang tampak "penuh oranye" atau "penuh pink" salah. Persentase acuan dan pengukurannya ada di [02-design-tokens.md](02-design-tokens.md) §2 (`[TERBUKA OQ-141]`, belum diukur ulang pada tema ini; [OQ-141](../09-open-items.md#oq-141)).
- Judul tab browser dan teks UI lain yang memuat nama klinik: [05-ux-writing.md](05-ux-writing.md).

## Hal terbuka

| Hal | Rujukan |
|---|---|
| Kontras teks di atas titik gradien tombol utama dan gaya angka KPI | [OQ-126](../09-open-items.md#oq-126); [02-design-tokens.md](02-design-tokens.md) §3, §6.2 |
| Kontras teks `--primary` di atas `--background`, `--primary-soft` dan `--secondary` | [OQ-147](../09-open-items.md#oq-147); [02-design-tokens.md](02-design-tokens.md) §2, §3 |
| Porsi aksen belum diukur ulang pada tema | [OQ-141](../09-open-items.md#oq-141); [02-design-tokens.md](02-design-tokens.md) §2 |

## Keputusan & alasan

Keputusan yang sudah berlaku; ditulis agar tidak "diperbaiki balik". Rujukan nomor D-xx hanya di bagian ini.

- D-15 — pola alur video booking dipakai untuk pasien (online) dan petugas (walk-in), dan versi pasien tidak menampilkan identitas pasien lain; alasan: satu pola alur untuk dua pengguna dengan batas privasi.
- D-16 — bila acuan bertentangan dengan keterbacaan, keterbacaan menang; alasan: pengguna termasuk lansia, dan sepuluh lebih halaman petugas sulit dihafal bila navigasi hanya ikon.
- D-17 — hanya mode terang, tanpa varian gelap dan tanpa halaman pengaturan tampilan; alasan tidak tertulis.
- D-46 — merek berupa teks nama klinik tanpa ikon starter kit; alasan: ikon bawaan starter kit adalah merek Laravel, bukan merek klinik.
- D-252 — tema hasil eksperimen yang disetujui user adalah acuan tampilan; aturan keterbacaan tetap berlaku; alasan: user memeriksa tampilan sendiri.
- D-281 — merek kerangka publik memakai teks nama klinik tanpa ikon; alasan: ikon bawaan starter kit adalah merek Laravel, bukan merek klinik.
- DL-47 — warna lewat token dengan status dibedakan dari aksi dan kontras dijaga; aksen pink tetap, sedangkan palet tema mengikuti D-252; alasan: warna harus membedakan informasi dari aksi utama dan mematuhi kontras.
- DL-48 — masalah ditampilkan di tempatnya (alert inline) dan toast hanya untuk hasil aksi; alasan: permintaan user agar toast lebih mantap tanpa menambah paket.
- DL-50 — booking memakai daftar sesi dan kuota, bukan linimasa jam; waitlist, jenis kunjungan, durasi, ruangan, notifikasi SMS dan "Ask AI" tidak dibuat; alasan: domain berbasis sesi dan kuota, dan fitur di luar PRD tidak dibuat.
- DL-52 — keterbacaan untuk segala usia dan target sentuh ponsel dijaga; angkanya di [02-design-tokens.md](02-design-tokens.md) dan [06-accessibility.md](06-accessibility.md); alasan: pengguna termasuk lansia.
- D-36 — titik pink kecil dikecualikan dari batas kontras karena artinya selalu disertai penanda non-warna.
- D-468 — prinsip brand ditulis sebagai tujuan keterbacaan dan rujukan ke token tema dan skala huruf, bukan "latar mint" atau satu ukuran huruf untuk semua teks; alasan: tema memakai gradien, bukan mint, dan kontrol serta tabel punya ukuran huruf sendiri, sehingga angka mandiri di sini akan menjadi sumber kedua.
- D-473 — kontras teks tombol utama, porsi aksen dan gaya angka KPI dicatat sebagai hal terbuka; alasan: belum diputuskan atau belum diukur.
- D-474 — satu pemilik per topik: nilai di berkas token, kerangka di berkas tata letak, komponen di berkas komponen; bila dokumen bertentangan, berhenti dan lapor, tidak ada urutan menang otomatis; alasan: user menilai dokumen yang tidak sinkron sebagai masalah serius.
